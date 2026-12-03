<?php
namespace local_moodle_lrs_plugin\event;

defined('MOODLE_INTERNAL') || die();

/** Records a sanitized administrative action in the Moodle event log. */
final class administrative_action extends \core\event\base {
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    public static function get_name(): string {
        return get_string('administrativeaction', 'local_moodle_lrs_plugin');
    }

    public function get_description(): string {
        return 'NELC administrative operation ' . $this->other['action'] . ' for ' . $this->other['environment']
            . ' (record ' . (int)($this->other['target'] ?? 0) . ').';
    }
}
