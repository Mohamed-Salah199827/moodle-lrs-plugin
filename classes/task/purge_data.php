<?php
namespace local_moodle_lrs_plugin\task;

use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\outbox;

defined('MOODLE_INTERNAL') || die();

/** Expires personal data while keeping active lifecycle deduplication. */
final class purge_data extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('taskpurge', config::COMPONENT);
    }

    public function execute(): void {
        global $DB;
        $cutoff = time() - DAYSECS * config::integer('retention', 30, 1, 365);
        $locks = [];
        try {
            foreach (['sandbox', 'production'] as $environment) {
                $lock = outbox::lock('worker:' . $environment, 0);
                if (!$lock) {
                    return;
                }
                $locks[] = $lock;
            }
            $DB->set_field_select(
                'local_nelc_outbox',
                'payload',
                null,
                'timemodified < ? AND payload IS NOT NULL',
                [$cutoff]
            );
            $DB->set_field_select(
                'local_nelc_outbox',
                'intent',
                null,
                'timemodified < ? AND intent IS NOT NULL',
                [$cutoff]
            );
            $DB->set_field_select(
                'local_nelc_outbox',
                'status',
                'failed',
                "payload IS NULL AND status IN ('pending', 'retry')"
            );
            $DB->set_field_select(
                'local_nelc_outbox',
                'reason',
                'retention_expired',
                "payload IS NULL AND status = 'failed' AND timemodified < ?",
                [$cutoff]
            );
            $DB->delete_records_select('local_nelc_video', 'timemodified < ?', [$cutoff]);
            $DB->delete_records_select('local_nelc_attempt', 'timecreated < ?', [$cutoff]);
            // Remove expired closed lifecycles and their tombstones.
            $closed = $DB->get_records_select(
                'local_nelc_life',
                'openkey IS NULL AND timecreated < ?',
                [$cutoff],
                'id',
                'id',
                0,
                250
            );
            foreach ($closed as $life) {
                if ($DB->record_exists_select('local_nelc_outbox', 'lifeid = ? AND timemodified >= ?', [$life->id, $cutoff])) {
                    continue;
                }
                $DB->delete_records('local_nelc_outbox', ['lifeid' => $life->id]);
                $DB->delete_records('local_nelc_video', ['lifeid' => $life->id]);
                $DB->delete_records('local_nelc_life', ['id' => $life->id]);
            }
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }
        }
    }
}
