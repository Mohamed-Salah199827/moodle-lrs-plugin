<?php
/**
 * @package local_moodle_lrs_plugin
 * @copyright 2025 Mohammed Hassan <betalamoud@gmail.com>
 * @license MIT (declared upstream)
 */

defined('MOODLE_INTERNAL') || die();

$observers = [];
foreach (
    [
    '\core\event\user_enrolment_created' => 'enrolled',
    '\local_moodle_lrs_plugin\event\learner_enrolled' => 'register',
    '\core\event\user_enrolment_deleted' => 'unenrolled',
    '\core\event\course_module_viewed' => 'viewed',
    '\core\event\course_module_completion_updated' => 'activity_completed',
    '\core\event\course_completed' => 'completed',
    '\mod_quiz\event\attempt_submitted' => 'submitted',
    '\mod_quiz\event\question_manually_graded' => 'graded',
    ] as $event => $method
) {
    $observers[] = [
        'eventname' => $event,
        'callback' => '\local_moodle_lrs_plugin\observer::' . $method,
        'internal' => $method === 'enrolled',
    ];
}
