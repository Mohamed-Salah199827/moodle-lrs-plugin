<?php
namespace local_moodle_lrs_plugin\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\plugin\provider as request_provider;
use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\outbox;

defined('MOODLE_INTERNAL') || die();

/** Exports or erases plugin-held learner and instructor data by course context. */
final class provider implements core_userlist_provider, metadata_provider, request_provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_nelc_course', [
            'instructorid' => 'privacy:instructor',
        ], 'privacy:course');
        $collection->add_database_table('local_nelc_life', [
            'userid' => 'privacy:learner', 'timecreated' => 'privacy:time',
        ], 'privacy:life');
        $collection->add_database_table('local_nelc_outbox', [
            'userid' => 'privacy:learner', 'instructorid' => 'privacy:instructor',
            'payload' => 'privacy:payload', 'timecreated' => 'privacy:time',
        ], 'privacy:outbox');
        $collection->add_database_table('local_nelc_video', [
            'userid' => 'privacy:learner', 'intervals' => 'privacy:intervals',
        ], 'privacy:video');
        $collection->add_external_location_link('futurex', [
            'actor' => 'privacy:learner', 'instructor' => 'privacy:instructor',
            'statement' => 'privacy:payload',
        ], 'privacy:futurex');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $contexts = new contextlist();
        foreach (self::users() as [$table, $field]) {
            $contexts->add_from_sql("SELECT DISTINCT c.id
                FROM {context} c JOIN {{$table}} t ON c.instanceid = t.courseid
                WHERE c.contextlevel = :level AND t.$field = :userid", ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        }
        return $contexts;
    }

    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        foreach (self::users() as [$table, $field]) {
            $userlist->add_from_sql(
                $field,
                "SELECT DISTINCT $field FROM {{$table}} WHERE courseid = :course AND $field > 0",
                ['course' => $context->instanceid]
            );
        }
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $courseid = $context->instanceid;
            $output = writer::with_context($context);
            $path = [get_string('pluginname', config::COMPONENT)];
            $assignment = $DB->record_exists('local_nelc_course', ['courseid' => $courseid, 'instructorid' => $userid]);
            $output->export_data($path, (object)['instructor' => $assignment]);
            foreach (
                $DB->get_records_select(
                    'local_nelc_outbox',
                    'courseid = ? AND (userid = ? OR instructorid = ?)',
                    [$courseid, $userid, $userid]
                ) as $row
            ) {
                $data = (object)[
                    'eventtype' => $row->eventtype,
                    'status' => $row->status,
                    'environment' => $row->environment,
                    'timecreated' => \core_privacy\local\request\transform::datetime($row->timecreated),
                ];
                if ($row->payload) {
                    $payload = json_decode($row->payload, true);
                    if (isset($payload['actor']) && (int)$row->userid === (int)$userid) {
                        $data->actor = $payload['actor'];
                        $data->result = $payload['result'] ?? null;
                        $data->profile = array_filter(
                            $payload['context']['extensions'] ?? [],
                            static fn(string $key): bool =>
                                str_contains($key, '/learner_') || str_ends_with($key, '/date_of_birth'),
                            ARRAY_FILTER_USE_KEY
                        );
                    }
                    if ((int)$row->instructorid === (int)$userid) {
                        $data->instructor = $payload['context']['instructor'] ?? null;
                    }
                }
                $output->export_data([...$path, 'deliveries', (string)$row->id], $data);
            }
            foreach ($DB->get_records('local_nelc_life', ['courseid' => $courseid, 'userid' => $userid]) as $row) {
                $output->export_data([...$path, 'enrollment', (string)$row->id], (object)[
                    'environment' => $row->environment,
                    'timecreated' => \core_privacy\local\request\transform::datetime($row->timecreated),
                ]);
            }
            foreach ($DB->get_records('local_nelc_video', ['courseid' => $courseid, 'userid' => $userid]) as $row) {
                $output->export_data([...$path, 'videos', (string)$row->id], (object)[
                    'cmid' => $row->cmid, 'duration' => $row->duration, 'intervals' => json_decode($row->intervals, true),
                ]);
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \context_course) {
            self::delete($context->instanceid, null);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                self::delete($context->instanceid, [$contextlist->get_user()->id]);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course && $userlist->get_userids()) {
            self::delete($context->instanceid, $userlist->get_userids());
        }
    }

    private static function users(): array {
        return [
            ['local_nelc_course', 'instructorid'], ['local_nelc_life', 'userid'],
            ['local_nelc_outbox', 'userid'], ['local_nelc_outbox', 'instructorid'], ['local_nelc_video', 'userid'],
        ];
    }

    private static function delete(int $courseid, ?array $userids): void {
        global $DB;
        $locks = [];
        try {
            foreach (['sandbox', 'production'] as $environment) {
                $lock = outbox::lock('worker:' . $environment, 30);
                if (!$lock) {
                    throw new \moodle_exception('updatelocked', config::COMPONENT);
                }
                $locks[] = $lock;
            }
            $transaction = $DB->start_delegated_transaction();
            foreach (self::users() as [$table, $field]) {
                $selection = 'courseid = :courseid';
                $params = ['courseid' => $courseid];
                if ($userids !== null) {
                    [$in, $ids] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'userid');
                    $selection .= " AND $field $in";
                    $params += $ids;
                }
                if ($table === 'local_nelc_course') {
                    foreach (['instructorid', 'sandbox', 'production'] as $name) {
                        $DB->set_field_select($table, $name, 0, $selection, $params);
                    }
                } else {
                    if ($table === 'local_nelc_outbox') {
                        $DB->delete_records_select(
                            'local_nelc_attempt',
                            "outboxid IN (SELECT id FROM {local_nelc_outbox} WHERE $selection)",
                            $params
                        );
                    }
                    $DB->delete_records_select($table, $selection, $params);
                }
            }
            $transaction->allow_commit();
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }
        }
    }
}
