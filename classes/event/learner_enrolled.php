<?php
namespace local_moodle_lrs_plugin\event;

defined('MOODLE_INTERNAL') || die();

/** Carries the course and learner once the enrolment hook confirms a student role. */
final class learner_enrolled extends \core\event\base {
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    public static function get_name(): string {
        return get_string('learnerenrolled', 'local_moodle_lrs_plugin');
    }

    public function get_description(): string {
        return 'A learner enrollment was recognized by the NELC integration.';
    }
}
