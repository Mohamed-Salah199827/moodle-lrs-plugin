<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_moodle_lrs_plugin_install(): void {
    set_config('enabled', 0, 'local_moodle_lrs_plugin');
}
