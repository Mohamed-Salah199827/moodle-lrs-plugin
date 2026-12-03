<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/moodle_lrs_plugin:view' => ['riskbitmask' => RISK_PERSONAL, 'captype' => 'read', 'contextlevel' => CONTEXT_SYSTEM],
    'local/moodle_lrs_plugin:manage' => ['riskbitmask' => RISK_CONFIG, 'captype' => 'write', 'contextlevel' => CONTEXT_SYSTEM],
];
