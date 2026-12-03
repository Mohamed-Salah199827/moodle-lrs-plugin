<?php
namespace local_moodle_lrs_plugin;

use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\activities;
use local_moodle_lrs_plugin\local\outbox;
use local_moodle_lrs_plugin\local\video;
use local_moodle_lrs_plugin\privacy\provider;
use local_moodle_lrs_plugin\task\purge_data;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests Moodle event capture with an injected delivery double.
 *
 * @covers \local_moodle_lrs_plugin\observer
 * @covers \local_moodle_lrs_plugin\local\outbox
 * @covers \local_moodle_lrs_plugin\task\purge_data
 */
final class lifecycle_test extends \advanced_testcase {
    private function setup_course(bool $active = true): \stdClass {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->local_nelc_lrs = [
            'sandbox' => ['endpoint' => 'https://sandbox.example.com/xapi/statements', 'registration_owner' => 'moodle'],
            'production' => ['endpoint' => 'https://production.example.com/xapi/statements', 'registration_owner' => 'moodle'],
        ];
        set_config('enabled', 1, config::COMPONENT);
        set_config('sandbox_platform', 'TEST-001', config::COMPONENT);
        set_config('sandbox_namear', 'منصة الاختبار', config::COMPONENT);
        set_config('sandbox_nameen', 'Test platform', config::COMPONENT);
        set_config('sandbox_identity', 'idnumber', config::COMPONENT);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '<p>Course description</p>']);
        $instructor = $generator->create_user();
        $generator->enrol_user($instructor->id, $course->id, 'editingteacher');
        $DB->insert_record('local_nelc_course', [
            'courseid' => $course->id, 'sandbox' => $active, 'duration' => 15, 'language' => 'en-US',
            'externalid' => 'course-one', 'programurl' => 'https://example.com/program', 'instructorid' => $instructor->id,
        ]);
        return $course;
    }

    private function view(\stdClass $course, \stdClass $learner): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->setUser($learner);
        for ($i = 0; $i < 2; $i++) {
            \mod_page\event\course_module_viewed::create([
                'context' => \context_module::instance($page->cmid), 'objectid' => $page->id,
            ])->trigger();
        }
    }

    public function test_actual_moodle_events_and_ordered_stable_delivery(): void {
        global $DB;
        $course = $this->setup_course();
        $learner = $this->getDataGenerator()->create_user(['idnumber' => '1000000009']);
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        self::assertSame(1, $DB->count_records('local_nelc_outbox', ['eventtype' => 'registered']));
        self::assertSame(0, $DB->count_records('local_nelc_outbox', ['eventtype' => 'initialized']));
        $this->view($course, $learner);
        self::assertSame(1, $DB->count_records('local_nelc_outbox', ['eventtype' => 'initialized']));
        self::assertTrue(outbox::capture($course->id, $learner->id, 'registered', time()));
        self::assertSame(2, $DB->count_records('local_nelc_outbox'));

        $sent = [];
        outbox::deliver(static function ($server, $id, $payload) use (&$sent) {
            $sent[] = [$id, $payload];
            return ['retry', 'connection', 0];
        });
        self::assertCount(1, $sent);
        $first = $sent[0];
        self::assertSame('1000000009', json_decode($first[1], true)['actor']['name']);
        self::assertSame('retry', $DB->get_field('local_nelc_outbox', 'status', ['eventtype' => 'registered']));
        $DB->set_field('local_nelc_outbox', 'nextattempt', time() - 1, ['eventtype' => 'registered']);
        set_config('environment', 'production', config::COMPONENT);
        $send = static function ($server, $id, $payload) use (&$sent) {
            $sent[] = [$id, $payload];
            return ['sent', '', 0];
        };
        outbox::deliver($send);
        self::assertCount(1, $sent);
        set_config('environment', 'sandbox', config::COMPONENT);
        outbox::deliver($send);
        self::assertSame($first, $sent[1]);
        self::assertCount(2, $sent);
        outbox::deliver($send);
        self::assertCount(3, $sent);
        self::assertSame(2, $DB->count_records_select('local_nelc_outbox', 'status = ? AND payload IS NULL', ['sent']));
        self::assertSame(3, $DB->count_records('local_nelc_attempt'));
    }

    public function test_invalid_identity_is_blocked_and_revalidated(): void {
        global $DB;
        $course = $this->setup_course();
        $learner = $this->getDataGenerator()->create_user(['idnumber' => 'invalid']);
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        $row = $DB->get_record('local_nelc_outbox', ['userid' => $learner->id, 'status' => 'blocked'], '*', MUST_EXIST);
        self::assertSame('invalid_identity', $row->reason);
        self::assertNull($row->payload);
        $DB->set_field('user', 'idnumber', '2000000009', ['id' => $learner->id]);
        outbox::revalidate($row);
        self::assertSame('pending', $row->status);
        self::assertSame('2000000009', json_decode($row->payload, true)['actor']['name']);
    }

    public function test_disabled_course_and_teachers_do_not_capture(): void {
        global $DB;
        $course = $this->setup_course(false);
        $learner = $this->getDataGenerator()->create_user(['idnumber' => '1000000009']);
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        self::assertSame(0, $DB->count_records('local_nelc_outbox'));
        $DB->set_field('local_nelc_course', 'sandbox', 1, ['courseid' => $course->id]);
        $this->view($course, $learner);
        self::assertSame(0, $DB->count_records('local_nelc_outbox'));
        $this->setAdminUser();
        $teacher = $this->getDataGenerator()->create_user(['idnumber' => '1000000008']);
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        self::assertSame(0, $DB->count_records('local_nelc_outbox'));
    }

    public function test_install_and_new_course_default_to_disabled(): void {
        global $DB;
        $this->resetAfterTest();
        self::assertFalse(config::enabled());
        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('local_nelc_course', [
            'courseid' => $course->id, 'language' => '', 'externalid' => '', 'programurl' => '',
        ]);
        foreach (['sandbox', 'production'] as $environment) {
            set_config('environment', $environment, config::COMPONENT);
            set_config('enabled', 1, config::COMPONENT);
            self::assertNull(config::course($course->id, $environment));
        }
    }

    public function test_dashboard_capabilities_distinguish_viewer_and_manager(): void {
        $this->resetAfterTest();
        $context = \context_system::instance();
        $viewer = $this->getDataGenerator()->create_user();
        $roleid = create_role('NELC viewer', 'nelcviewer', '');
        self::assertFalse(has_capability('local/moodle_lrs_plugin:view', $context, $viewer->id));
        assign_capability('local/moodle_lrs_plugin:view', CAP_ALLOW, $roleid, $context->id);
        role_assign($roleid, $viewer->id, $context->id);
        self::assertTrue(has_capability('local/moodle_lrs_plugin:view', $context, $viewer->id));
        self::assertFalse(has_capability('local/moodle_lrs_plugin:manage', $context, $viewer->id));
    }

    public function test_retention_purges_expired_payload_before_delivery(): void {
        global $DB;
        $course = $this->setup_course();
        $learner = $this->getDataGenerator()->create_user(['idnumber' => '1000000009']);
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        $row = $DB->get_record('local_nelc_outbox', ['userid' => $learner->id], '*', MUST_EXIST);
        self::assertNotEmpty($row->payload);

        set_config('enabled', 0, config::COMPONENT);
        outbox::deliver(static function () {
            self::fail('A disabled integration must leave queued statements unsent.');
        });
        self::assertSame('pending', $DB->get_field('local_nelc_outbox', 'status', ['id' => $row->id]));
        set_config('enabled', 1, config::COMPONENT);

        set_config('retention', 1, config::COMPONENT);
        $DB->set_field('local_nelc_outbox', 'timemodified', time() - 2 * DAYSECS, ['id' => $row->id]);
        (new purge_data())->execute();

        $expired = $DB->get_record('local_nelc_outbox', ['id' => $row->id], '*', MUST_EXIST);
        self::assertNull($expired->payload);
        self::assertSame('failed', $expired->status);
        self::assertSame('retention_expired', $expired->reason);
        self::assertSame($row->statementid, $expired->statementid);
        outbox::deliver(static function () {
            self::fail('An expired statement must not reach the transport.');
        });
    }

    public function test_authoritative_completion_and_privacy_deletion(): void {
        global $DB;
        $course = $this->setup_course();
        $learner = $this->getDataGenerator()->create_user(['idnumber' => '4000000007']);
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        $this->view($course, $learner);
        $this->setAdminUser();
        $context = \context_course::instance($course->id);
        $id = $DB->insert_record('course_completions', [
            'course' => $course->id, 'userid' => $learner->id, 'timeenrolled' => time(), 'timecompleted' => time(),
        ]);
        $completion = $DB->get_record('course_completions', ['id' => $id], '*', MUST_EXIST);
        for ($i = 0; $i < 2; $i++) {
            \core\event\course_completed::create_from_completion($completion)->trigger();
        }
        $rows = $DB->get_records('local_nelc_outbox', ['eventtype' => 'completed']);
        self::assertCount(1, $rows);
        $row = reset($rows);
        self::assertSame((int)$learner->id, (int)$row->userid);
        self::assertSame('4000000007', json_decode($row->payload, true)['actor']['name']);
        $contexts = provider::get_contexts_for_userid($learner->id)->get_contextids();
        self::assertContains((int)$context->id, array_map('intval', $contexts));
        $approved = new \core_privacy\local\request\approved_contextlist($learner, config::COMPONENT, [$context->id]);
        provider::delete_data_for_user($approved);
        self::assertSame(0, $DB->count_records('local_nelc_outbox', ['userid' => $learner->id]));
        self::assertSame(0, $DB->count_records('local_nelc_life', ['userid' => $learner->id]));
    }

    public function test_video_persists_unique_intervals_and_credits_once(): void {
        global $DB;
        $course = $this->setup_course();
        $learner = $this->getDataGenerator()->create_user(['idnumber' => '1000000008']);
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        $resource = $this->getDataGenerator()->create_module('resource', [
            'course' => $course->id, 'defaultfilename' => 'fixture.mp4',
        ]);
        $cm = get_fast_modinfo($course, $learner->id)->get_cm($resource->cmid);
        $file = activities::video_file($cm);
        self::assertNotNull($file);
        $settings = config::course($course->id, 'sandbox');
        $DB->insert_record('local_nelc_activity', ['cmid' => $cm->id, 'courseid' => $course->id, 'videoduration' => 10]);
        $input = [
            'source' => hash('sha256', $file->get_pathnamehash() . ':' . $file->get_contenthash()),
            'duration' => 10000,
        ];
        self::assertFalse(video::report($cm, $settings, $learner->id, $input + [
            'ranges' => [[0, 4000], [5000, 10000]], 'ended' => false,
        ]));
        $DB->set_field('local_nelc_video', 'timemodified', time() - 10, ['userid' => $learner->id]);
        self::assertTrue(video::report($cm, $settings, $learner->id, $input + [
            'ranges' => [[9000, 10000]], 'ended' => true,
        ]));
        $DB->set_field('local_nelc_video', 'timemodified', time() - 10, ['userid' => $learner->id]);
        self::assertTrue(video::report($cm, $settings, $learner->id, $input + [
            'ranges' => [[9000, 10000]], 'ended' => true,
        ]));
        self::assertSame(1, $DB->count_records('local_nelc_outbox', ['eventtype' => 'watched']));
    }

    public function test_finished_quiz_waits_for_grading_and_rescales_marks(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $course = $this->setup_course();
        $learner = $this->getDataGenerator()->create_user(['idnumber' => '2000000007']);
        $this->getDataGenerator()->enrol_user($learner->id, $course->id, 'student');
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'grade' => 100]);
        $context = \context_module::instance($quiz->cmid);
        $usage = \question_engine::make_questions_usage_by_activity('mod_quiz', $context);
        $usage->set_preferred_behaviour('deferredfeedback');
        \question_engine::save_questions_usage_by_activity($usage);
        $DB->set_field('quiz', 'sumgrades', 20, ['id' => $quiz->id]);
        $attemptid = $DB->insert_record('quiz_attempts', [
            'quiz' => $quiz->id,
            'userid' => $learner->id,
            'uniqueid' => $usage->get_id(),
            'attempt' => 1,
            'layout' => '',
            'state' => 'finished',
            'preview' => 0,
            'timestart' => time() - 60,
            'timefinish' => time(),
        ]);
        \mod_quiz\event\attempt_submitted::create([
            'context' => $context,
            'objectid' => $attemptid,
            'relateduserid' => $learner->id,
            'other' => ['submitterid' => $learner->id, 'quizid' => $quiz->id, 'studentisonline' => false],
        ])->trigger();
        self::assertSame(0, $DB->count_records('local_nelc_outbox', ['eventtype' => 'attempted']));
        $DB->set_field('quiz_attempts', 'sumgrades', 12, ['id' => $attemptid]);
        for ($i = 0; $i < 2; $i++) {
            \mod_quiz\event\question_manually_graded::create([
                'context' => $context,
                'objectid' => 1,
                'other' => ['attemptid' => $attemptid, 'quizid' => $quiz->id, 'slot' => 1],
            ])->trigger();
        }
        $row = $DB->get_record('local_nelc_outbox', ['eventtype' => 'attempted'], '*', MUST_EXIST);
        $payload = json_decode($row->payload, true);
        self::assertSame(60, $payload['result']['score']['raw']);
        self::assertSame(0.6, $payload['result']['score']['scaled']);
        self::assertArrayNotHasKey('success', $payload['result']);
        self::assertStringEndsWith('/quiz/' . $quiz->cmid, $payload['object']['id']);
        self::assertSame(1, $DB->count_records('local_nelc_outbox', ['eventtype' => 'attempted']));
    }
}
