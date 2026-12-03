<?php
require_once('../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_moodle_lrs_plugin\form\course_settings;
use local_moodle_lrs_plugin\event\administrative_action;
use local_moodle_lrs_plugin\local\activities;
use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\outbox;
use local_moodle_lrs_plugin\local\statement;
use local_moodle_lrs_plugin\local\transport;

admin_externalpage_setup('local_nelc_dashboard');
$component = config::COMPONENT;
$context = context_system::instance();
require_capability('local/moodle_lrs_plugin:view', $context);
$canmanage = has_capability('local/moodle_lrs_plugin:manage', $context);
$pageurl = new moodle_url('/local/moodle_lrs_plugin/admin/index.php');
$environment = optional_param('environment', config::environment(), PARAM_ALPHA);
$environment = $environment === 'production' ? 'production' : 'sandbox';
$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$notice = '';

if ($action !== '') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new moodle_exception('invalidrequest');
    }
    require_sesskey();
    require_capability('local/moodle_lrs_plugin:manage', $context);
    if ($action === 'connection') {
        if (config::destination($environment)) {
            [$status, $reason] = transport::request(config::server($environment));
            $notice = $status === 'sent' ? get_string('connectionok', $component) : $reason;
        } else {
            $notice = get_string('invalidtransport', $component);
        }
    } else {
        $lock = outbox::lock('worker:' . $environment);
        if (!$lock) {
            throw new moodle_exception('updatelocked', $component);
        }
        try {
            if ($action === 'resume') {
                unset_config($environment . '_paused', $component);
            } else if (in_array($action, ['retry', 'cancel', 'revalidate'], true)) {
                $row = $DB->get_record('local_nelc_outbox', ['id' => $id, 'environment' => $environment], '*', MUST_EXIST);
                if ($action === 'revalidate') {
                    outbox::revalidate($row);
                } else if (
                    $action === 'retry' && $row->payload && config::destination($environment) === $row->destination &&
                        in_array($row->status, ['retry', 'dead', 'failed', 'blocked'], true)
                ) {
                    $row->status = 'retry';
                    $row->attempts = 0;
                    $row->nextattempt = time();
                    $row->reason = 'manual_retry';
                } else if ($action === 'cancel' && !in_array($row->status, ['sent', 'cancelled'], true)) {
                    $row->status = 'cancelled';
                    $row->payload = null;
                    $row->intent = null;
                    $row->reason = 'manual_cancel';
                } else {
                    throw new moodle_exception('invalidrequest');
                }
                $row->timemodified = time();
                $DB->update_record('local_nelc_outbox', $row);
            } else {
                throw new moodle_exception('invalidrequest');
            }
        } finally {
            $lock->release();
        }
        administrative_action::create(['context' => $context, 'other' => [
            'action' => $action, 'environment' => $environment, 'target' => $id,
        ]])->trigger();
        redirect(new moodle_url($pageurl, ['environment' => $environment]));
    }
}

$courseid = optional_param('courseid', 0, PARAM_INT);
$form = null;
if ($courseid && $canmanage) {
    $course = get_course($courseid);
    if ($course->id == SITEID) {
        throw new moodle_exception('invalidcourseid');
    }
    $form = new course_settings(new moodle_url($pageurl, ['courseid' => $courseid, 'environment' => $environment]), $course);
    if ($data = $form->get_data()) {
        $lock = outbox::lock('course-configuration');
        if (!$lock) {
            throw new moodle_exception('updatelocked', $component);
        }
        try {
            $errors = $form->validation((array)$data, []);
            if ($errors) {
                throw new moodle_exception('coursenotready', $component);
            }
            $transaction = $DB->start_delegated_transaction();
            $row = $DB->get_record('local_nelc_course', ['courseid' => $courseid]) ?: (object)['courseid' => $courseid];
            foreach (['sandbox', 'production', 'duration', 'language', 'externalid', 'programurl', 'instructorid'] as $field) {
                $row->$field = $field === 'instructorid' ? (int)$data->$field : $data->$field;
            }
            if (empty($row->id)) {
                $DB->insert_record('local_nelc_course', $row);
            } else {
                $DB->update_record('local_nelc_course', $row);
            }
            foreach (get_fast_modinfo($course)->get_instances_of('resource') as $cm) {
                $field = 'video_' . $cm->id;
                if (isset($data->$field) && activities::video_file($cm)) {
                    $activity = $DB->get_record('local_nelc_activity', ['cmid' => $cm->id]);
                    if ($activity) {
                        $DB->set_field('local_nelc_activity', 'videoduration', (int)$data->$field, ['id' => $activity->id]);
                    } else {
                        $DB->insert_record(
                            'local_nelc_activity',
                            ['cmid' => $cm->id, 'courseid' => $courseid, 'videoduration' => (int)$data->$field]
                        );
                    }
                }
            }
            $transaction->allow_commit();
            administrative_action::create(['context' => context_course::instance($courseid), 'other' => [
                'action' => 'course_settings', 'environment' => 'sandbox/production', 'target' => $courseid,
            ]])->trigger();
        } finally {
            $lock->release();
        }
        redirect(new moodle_url($pageurl, ['courseid' => $courseid, 'environment' => $environment]));
    }
    $values = (array)$DB->get_record('local_nelc_course', ['courseid' => $courseid]);
    foreach ($DB->get_records('local_nelc_activity', ['courseid' => $courseid]) as $row) {
        $values['video_' . $row->cmid] = $row->videoduration;
    }
    $form->set_data($values + ['courseid' => $courseid]);
}

$states = ['pending', 'retry', 'sent', 'failed', 'dead', 'blocked', 'cancelled'];
$status = optional_param('status', '', PARAM_ALPHA);
$eventtype = optional_param('eventtype', '', PARAM_ALPHA);
$search = optional_param('coursename', '', PARAM_TEXT);
$since = optional_param('since', '', PARAM_TEXT);
$download = optional_param('download', false, PARAM_BOOL);
$conditions = ['environment' => $environment];
if (in_array($status, $states, true)) {
    $conditions['status'] = $status;
}
if ($eventtype !== '') {
    $conditions['eventtype'] = $eventtype;
}
if ($courseid) {
    $conditions['courseid'] = $courseid;
}
if ($id) {
    $conditions['id'] = $id;
}
$where = [];
foreach ($conditions as $column => $value) {
    $where[] = "$column = :$column";
}
if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $since)) {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $since, new DateTimeZone('UTC'));
    if ($date && $date->format('Y-m-d') === $since) {
        $conditions['since'] = $date->getTimestamp();
        $where[] = 'timecreated >= :since';
    }
}
$fields = 'id, courseid, environment, eventtype, statementid, status, reason, attempts, timecreated, timesent';
$rows = $DB->get_records_select('local_nelc_outbox', implode(' AND ', $where), $conditions, 'id DESC', $fields, 0, 100);
if ($download) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new moodle_exception('invalidrequest');
    }
    require_sesskey();
    require_capability('local/moodle_lrs_plugin:manage', $context);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="nelc-delivery.csv"');
    $stream = fopen('php://output', 'w');
    fputcsv($stream, explode(', ', $fields), ',', '"', '');
    foreach ($rows as $row) {
        fputcsv($stream, (array)$row, ',', '"', '');
    }
    fclose($stream);
    exit;
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboard', $component));
if ($notice !== '') {
    echo $OUTPUT->notification(s($notice));
}
foreach (['sandbox', 'production'] as $name) {
    echo html_writer::link(
        new moodle_url($pageurl, ['environment' => $name]),
        get_string($name, $component),
        ['class' => $name === $environment ? 'btn btn-primary' : 'btn btn-outline-primary']
    );
}
echo html_writer::tag('p', get_string(config::enabled() ? 'integrationon' : 'integrationoff', $component));
if ($canmanage) {
    foreach (['connection', 'resume'] as $name) {
        if ($name === 'connection' || config::value('paused', $environment)) {
            echo $OUTPUT->single_button(
                new moodle_url($pageurl, ['environment' => $environment, 'action' => $name]),
                get_string($name, $component),
                'post'
            );
        }
    }
}
$metrics = new html_table();
$metrics->head = [get_string('metric', $component), get_string('value', $component)];
$counts = [];
foreach ($states as $state) {
    $counts[$state] = $DB->count_records('local_nelc_outbox', ['environment' => $environment, 'status' => $state]);
    $metrics->data[] = [get_string('status_' . $state, $component), $counts[$state]];
}
$times = $DB->get_record_sql("SELECT MAX(timesent) AS lastsent, AVG(timesent - timecreated) AS avgdelay
    FROM {local_nelc_outbox} WHERE environment = ? AND status = 'sent'", [$environment]);
$oldest = $DB->get_field_sql("SELECT MIN(timecreated) FROM {local_nelc_outbox}
    WHERE environment = ? AND status IN ('pending', 'retry')", [$environment]);
$completed = $counts['sent'] + $counts['failed'] + $counts['dead'];
foreach (
    [
    'queuedepth' => $counts['pending'] + $counts['retry'],
    'oldest' => $oldest ? userdate($oldest) : '—',
    'lastsent' => $times->lastsent ? userdate($times->lastsent) : '—',
    'avgdelay' => $times->avgdelay !== null ? round($times->avgdelay) : '—',
    'successrate' => $completed ? round(100 * $counts['sent'] / $completed, 1) . '%' : '—',
    'lastworker' => config::value('lastworker', $environment) ? userdate((int)config::value('lastworker', $environment)) : '—',
    ] as $key => $value
) {
    $metrics->data[] = [get_string($key, $component), $value];
}
echo html_writer::table($metrics);
if ($form) {
    echo $OUTPUT->heading(get_string('courseconfiguration', $component), 3);
    $form->display();
}

echo $OUTPUT->heading(get_string('courses', $component), 3);
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $pageurl->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'environment', 'value' => $environment]);
echo html_writer::tag('label', get_string('searchcourses', $component), ['for' => 'nelc-courses']);
echo html_writer::empty_tag('input', ['id' => 'nelc-courses', 'name' => 'coursename', 'value' => $search]);
echo html_writer::tag('button', get_string('search'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if ($search !== '') {
    $courses = $DB->get_records_select(
        'course',
        'id <> :siteid AND ' . $DB->sql_like('fullname', ':search', false),
        ['siteid' => SITEID, 'search' => '%' . $DB->sql_like_escape($search) . '%'],
        'fullname',
        'id, fullname, summary',
        0,
        40
    );
    $table = new html_table();
    $table->head = [get_string('course'), get_string('sandbox', $component), get_string('production', $component),
        get_string('readiness', $component)];
    foreach ($courses as $course) {
        $settings = $DB->get_record('local_nelc_course', ['courseid' => $course->id]);
        $label = format_string($course->fullname, true, ['context' => context_course::instance($course->id)]);
        $link = $canmanage ? html_writer::link(new moodle_url($pageurl, ['courseid' => $course->id,
            'environment' => $environment]), $label) : $label;
        $ready = $settings && statement::course_ready($course, $settings) && statement::instructor($settings);
        $table->data[] = [$link, get_string(empty($settings->sandbox) ? 'no' : 'yes'),
            get_string(empty($settings->production) ? 'no' : 'yes'),
            get_string($ready ? 'courseready' : 'coursenotready', $component)];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->heading(get_string('deliveries', $component), 3);
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $pageurl->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'environment', 'value' => $environment]);
$filters = ['courseid' => $courseid, 'id' => $id, 'status' => $status, 'eventtype' => $eventtype, 'since' => $since];
foreach ($filters as $key => $val) {
    echo html_writer::tag('label', get_string('filter_' . $key, $component), ['for' => 'nelc-' . $key, 'class' => 'ms-2']);
    echo html_writer::empty_tag('input', ['id' => 'nelc-' . $key, 'name' => $key, 'value' => $val ?: '',
        'type' => $key === 'since' ? 'date' : 'text']);
}
echo html_writer::tag('button', get_string('search'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if ($canmanage) {
    $exporturl = new moodle_url($pageurl, $filters + ['environment' => $environment, 'download' => 1]);
    echo $OUTPUT->single_button($exporturl, get_string('export', $component), 'post');
}
$table = new html_table();
$table->head = ['ID', get_string('course'), get_string('filter_eventtype', $component), get_string('filter_status', $component),
    get_string('reason', $component), get_string('attempts', $component), get_string('time'), get_string('actions', $component)];
foreach ($rows as $row) {
    $actions = '';
    if ($canmanage && !in_array($row->status, ['sent', 'cancelled'], true)) {
        $actions = $OUTPUT->single_button(new moodle_url(
            $pageurl,
            ['environment' => $environment, 'id' => $row->id, 'action' => 'cancel']
        ), get_string('cancel'), 'post');
        if (in_array($row->status, ['retry', 'dead', 'failed', 'blocked'], true) && $row->attempts > 0) {
            $actions .= $OUTPUT->single_button(new moodle_url(
                $pageurl,
                ['environment' => $environment, 'id' => $row->id, 'action' => 'retry']
            ), get_string('retry', $component), 'post');
        }
        if ($row->status === 'blocked' && !$row->attempts) {
            $actions .= $OUTPUT->single_button(
                new moodle_url(
                    $pageurl,
                    ['environment' => $environment, 'id' => $row->id, 'action' => 'revalidate']
                ),
                get_string('revalidate', $component),
                'post'
            );
        }
    }
    $table->data[] = [html_writer::link(
        new moodle_url($pageurl, ['id' => $row->id, 'environment' => $environment]),
        (string)$row->id
    ), (int)$row->courseid, s($row->eventtype),
        get_string('status_' . $row->status, $component), s($row->reason ?? ''), (int)$row->attempts,
        userdate($row->timecreated), $actions];
}
echo html_writer::table($table);
if ($id && isset($rows[$id])) {
    echo $OUTPUT->heading(get_string('history', $component), 3);
    $table = new html_table();
    $table->head = [get_string('time'), get_string('filter_status', $component), get_string('reason', $component)];
    foreach ($DB->get_records('local_nelc_attempt', ['outboxid' => $id], 'id DESC', '*', 0, 100) as $attempt) {
        $table->data[] = [userdate($attempt->timecreated), get_string('status_' . $attempt->status, $component),
            s($attempt->reason ?? '')];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
