<?php
define('AJAX_SCRIPT', true);

require_once('../../../config.php');

use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\outbox;
use local_moodle_lrs_plugin\local\video;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo '{}';
    exit;
}
$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'resource');
require_login($course, false, $cm);
require_sesskey();
require_capability('mod/resource:view', $cm->context);
$settings = config::course($course->id, config::environment());
if (
    !$settings || !config::integer('videoenabled', 0, 0, 1) || !$cm->uservisible ||
        !outbox::eligible($course->id, $USER->id)
) {
    http_response_code(403);
    echo '{}';
    exit;
}

try {
    $data = required_param('progress', PARAM_RAW);
    if (strlen($data) > 4096) {
        throw new DomainException('invalid_video_report');
    }
    $input = json_decode($data, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($input)) {
        throw new DomainException('invalid_video_report');
    }
    $userid = (int)$USER->id;
    \core\session\manager::write_close();
    echo json_encode(['credited' => video::report($cm, $settings, $userid, $input)], JSON_THROW_ON_ERROR);
} catch (OverflowException $exception) {
    http_response_code(429);
    echo '{}';
} catch (DomainException | JsonException $exception) {
    http_response_code(422);
    echo '{}';
}
