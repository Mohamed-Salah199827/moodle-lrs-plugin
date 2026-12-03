<?php
namespace local_moodle_lrs_plugin\task;

use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\outbox;

defined('MOODLE_INTERNAL') || die();

/** Delivers due statements without adding latency to learning actions. */
final class process_outbox extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('taskoutbox', config::COMPONENT);
    }

    public function execute(): void {
        outbox::deliver();
    }
}
