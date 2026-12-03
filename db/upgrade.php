<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_moodle_lrs_plugin_upgrade($oldversion): bool {
    global $DB;

    if ($oldversion < 2026120300) {
        $component = 'local_moodle_lrs_plugin';
        set_config('enabled', 0, $component);
        $DB->set_field('external_services', 'enabled', 0, ['shortname' => 'moodle_lrs_plugin_service']);
        $manager = $DB->get_manager();
        $file = new xmldb_file(__DIR__ . '/install.xml');
        if (!$file->loadXMLStructure()) {
            throw new upgrade_exception($component, 2026120300, 'Invalid NELC XMLDB schema');
        }
        foreach ($file->getStructure()->getTables() as $table) {
            if (!$manager->table_exists($table)) {
                $manager->create_table($table);
            }
        }

        $legacycourse = new xmldb_table('course');
        $hasduration = $manager->field_exists($legacycourse, new xmldb_field('course_duration'));
        $haslanguage = $manager->field_exists($legacycourse, new xmldb_field('course_language'));
        if ($hasduration || $haslanguage) {
            $fields = 'id' . ($hasduration ? ', course_duration' : '') . ($haslanguage ? ', course_language' : '');
            $records = $DB->get_recordset('course', null, 'id', $fields);
            try {
                foreach ($records as $course) {
                    if (!$DB->record_exists('local_nelc_course', ['courseid' => $course->id])) {
                        $DB->insert_record('local_nelc_course', (object)[
                            'courseid' => $course->id,
                            'duration' => max(0, (int)($course->course_duration ?? 0)),
                            'language' => (string)($course->course_language ?? ''),
                            'externalid' => '',
                            'programurl' => '',
                        ]);
                    }
                }
            } finally {
                $records->close();
            }
        }
        foreach (['lesson', 'resource'] as $module) {
            $table = new xmldb_table($module);
            if (!$manager->field_exists($table, new xmldb_field('lesson_duration'))) {
                continue;
            }
            $records = $DB->get_recordset_sql(
                "SELECT cm.id, cm.course, a.lesson_duration
                   FROM {course_modules} cm
                   JOIN {modules} m ON m.id = cm.module
                   JOIN {{$module}} a ON a.id = cm.instance
                  WHERE m.name = :module AND a.lesson_duration > 0",
                ['module' => $module]
            );
            try {
                foreach ($records as $activity) {
                    if (!$DB->record_exists('local_nelc_activity', ['cmid' => $activity->id])) {
                        $DB->insert_record('local_nelc_activity', (object)[
                            'cmid' => $activity->id,
                            'courseid' => $activity->course,
                            'duration' => $activity->lesson_duration,
                        ]);
                    }
                }
            } finally {
                $records->close();
            }
        }
        upgrade_plugin_savepoint(true, 2026120300, 'local', 'moodle_lrs_plugin');
    }
    return true;
}
