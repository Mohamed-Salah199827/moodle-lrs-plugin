<?php
defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core_enrol\hook\after_user_enrolled::class,
        'callback' => [\local_moodle_lrs_plugin\observer::class, 'after_enrolled'],
    ],
    [
        'hook' => \core\hook\output\before_standard_head_html_generation::class,
        'callback' => [\local_moodle_lrs_plugin\local\video::class, 'load_player'],
    ],
];
