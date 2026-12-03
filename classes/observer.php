<?php
/**
 * @package local_moodle_lrs_plugin
 * @copyright 2025 Mohammed Hassan <betalamoud@gmail.com>
 * @license MIT (declared upstream)
 */

namespace local_moodle_lrs_plugin;

use local_moodle_lrs_plugin\event\learner_enrolled;
use local_moodle_lrs_plugin\local\activities;
use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\outbox;
use local_moodle_lrs_plugin\local\statement;

defined('MOODLE_INTERNAL') || die();

/** Maps Moodle event contracts to learner statements. */
final class observer {
    /** @var array<int, int> New enrolments reported before Moodle dispatches its enrolment hook. */
    private static array $newenrolments = [];

    public static function enrolled(\core\event\user_enrolment_created $event): void {
        if (config::enabled()) {
            self::$newenrolments[$event->objectid] = $event->timecreated;
        }
    }

    public static function after_enrolled(\core_enrol\hook\after_user_enrolled $hook): void {
        global $DB;
        $enrolment = $hook->userenrolmentinstance;
        $timestamp = self::$newenrolments[$enrolment->id] ?? null;
        unset(self::$newenrolments[$enrolment->id]);
        // The hook supplies the intended role before core assigns it. A null role does not establish learner eligibility.
        if (
            $timestamp && $hook->roleid &&
                $DB->get_field('role', 'archetype', ['id' => $hook->roleid]) === 'student'
        ) {
            learner_enrolled::create([
                'context' => \context_course::instance($hook->enrolinstance->courseid),
                'relateduserid' => $enrolment->userid,
                'other' => ['enrollmenttime' => $timestamp],
            ])->trigger();
        }
    }

    public static function register(learner_enrolled $event): void {
        outbox::capture($event->courseid, $event->relateduserid, 'registered', $event->other['enrollmenttime']);
    }

    public static function unenrolled(\core\event\user_enrolment_deleted $event): void {
        outbox::close($event->courseid, $event->relateduserid);
    }

    public static function viewed(\core\event\course_module_viewed $event): void {
        if (
            !config::course($event->courseid, config::environment()) ||
                ($event->relateduserid && $event->relateduserid !== $event->userid)
        ) {
            return;
        }
        $cm = get_fast_modinfo($event->courseid, $event->userid)->cms[$event->contextinstanceid] ?? null;
        if ($cm && $cm->uservisible && activities::qualifies($cm)) {
            outbox::capture($event->courseid, $event->userid, 'initialized', $event->timecreated);
        }
    }

    public static function completed(\core\event\course_completed $event): void {
        outbox::capture($event->courseid, $event->relateduserid, 'completed', $event->timecreated, '', [
            'result' => ['completion' => true],
        ]);
    }

    public static function activity_completed(\core\event\course_module_completion_updated $event): void {
        global $CFG;
        $settings = config::course($event->courseid, config::environment());
        $userid = (int)$event->relateduserid;
        if (!$settings || !outbox::eligible($event->courseid, $userid)) {
            return;
        }
        require_once($CFG->libdir . '/completionlib.php');
        $cm = get_fast_modinfo($event->courseid, $userid)->cms[$event->contextinstanceid] ?? null;
        if (
            !$cm || !$cm->uservisible || !activities::qualifies($cm) ||
                !in_array(
                    (int)($event->other['completionstate'] ?? 0),
                    [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS, COMPLETION_COMPLETE_FAIL],
                    true
                )
        ) {
            return;
        }

        $details = activities::lesson($cm, $settings);
        if ($details) {
            $details['learnerevidence'] = $event->userid === $userid && empty($event->other['overrideby']);
            outbox::capture($event->courseid, $userid, 'lesson', $event->timecreated, (string)$cm->id, $details);
        }
        $completion = new \completion_info($cm->get_modinfo()->get_course());
        $section = activities::section($cm, $settings);
        $tracked = array_filter($completion->get_activities(), static function ($activity) use ($cm) {
            return (int)$activity->section === (int)$cm->section;
        });
        if ($section && $tracked) {
            foreach ($tracked as $activity) {
                if ((int)$completion->get_data($activity, false, $userid)->completionstate <= COMPLETION_INCOMPLETE) {
                    $section = null;
                    break;
                }
            }
            if ($section) {
                outbox::capture($event->courseid, $userid, 'module', $event->timecreated, (string)$cm->section, [
                    'activity' => $section,
                    'result' => ['completion' => true],
                ]);
            }
        }
        self::progress($cm->get_modinfo()->get_course(), $userid, $event->timecreated);
    }

    public static function submitted(\mod_quiz\event\attempt_submitted $event): void {
        self::quiz($event->courseid, $event->contextinstanceid, (int)$event->objectid, true);
    }

    public static function graded(\mod_quiz\event\question_manually_graded $event): void {
        self::quiz($event->courseid, $event->contextinstanceid, (int)($event->other['attemptid'] ?? 0), false);
    }

    private static function quiz(int $courseid, int $cmid, int $attemptid, bool $submitted): void {
        global $DB, $CFG;
        $settings = config::course($courseid, config::environment());
        if (!$settings || !$attemptid) {
            return;
        }
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'state' => 'finished', 'preview' => 0]);
        if (!$attempt || !outbox::eligible($courseid, $attempt->userid)) {
            return;
        }
        $cm = get_fast_modinfo($courseid, $attempt->userid)->cms[$cmid] ?? null;
        if (!$cm || $cm->modname !== 'quiz' || $cm->instance != $attempt->quiz) {
            return;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $quiz = $DB->get_record('quiz', ['id' => $attempt->quiz], '*', MUST_EXIST);
        $time = (int)$attempt->timefinish;
        if ($submitted) {
            outbox::capture($courseid, $attempt->userid, 'initialized', $time);
        }
        if ((float)$quiz->grade > 0 && $attempt->sumgrades === null) {
            // Moodle stores null while the question usage still needs grading.
            return;
        }

        $section = activities::section($cm, $settings);
        $base = $section['id'] ?? statement::course_id($settings);
        $result = ['completion' => true, 'duration' => statement::duration(max(0, $time - $attempt->timestart))];
        if ((float)$quiz->grade > 0 && (float)$quiz->sumgrades > 0) {
            $max = (float)$quiz->grade;
            $raw = min($max, max(0.0, (float)quiz_rescale_grade($attempt->sumgrades, $quiz, false)));
            $result['score'] = ['raw' => $raw, 'min' => 0, 'max' => $max, 'scaled' => $raw / $max];
            $item = \grade_item::fetch([
                'courseid' => $courseid, 'itemtype' => 'mod', 'itemmodule' => 'quiz',
                'iteminstance' => $quiz->id, 'itemnumber' => 0,
            ]);
            if ($item && (float)$item->gradepass > (float)$item->grademin) {
                $result['success'] = $raw >= (float)$item->gradepass;
            }
        }
        outbox::capture($courseid, $attempt->userid, 'attempted', $time, (string)$attemptid, [
            'activity' => statement::activity(
                $base . '/quiz/' . $cmid,
                statement::QUIZ,
                $settings->language,
                $quiz->name,
                $quiz->intro
            ),
            'parents' => $section ? [$section] : [],
            'extensions' => ['http://id.tincanapi.com/extension/attempt-id' => (string)$attemptid],
            'result' => $result,
        ]);
        self::progress($cm->get_modinfo()->get_course(), $attempt->userid, $time);
    }

    private static function progress(\stdClass $course, int $userid, int $timestamp): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $progress = \core_completion\progress::get_course_progress_percentage($course, $userid);
        if ($progress !== null && $progress > 0) {
            $percent = (int)floor(min(100, $progress));
            if ($percent > 0) {
                outbox::capture($course->id, $userid, 'progressed', $timestamp, (string)$percent, [
                    'result' => ['score' => ['scaled' => $percent / 100], 'completion' => $percent === 100],
                ]);
            }
        }
    }
}
