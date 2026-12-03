<?php
namespace local_moodle_lrs_plugin\local;

defined('MOODLE_INTERNAL') || die();

/** Resolves the core activity types currently approved for local testing. */
final class activities {
    private const LESSONS = ['book', 'lesson', 'page', 'resource', 'url'];

    public static function qualifies(\cm_info $cm): bool {
        return in_array($cm->modname, [...self::LESSONS, 'quiz'], true);
    }

    public static function section(\cm_info $cm, \stdClass $settings): ?array {
        $section = $cm->get_modinfo()->get_section_info($cm->sectionnum);
        if (!$section) {
            return null;
        }
        $name = course_get_format($cm->course)->get_section_name($section);
        return statement::activity(
            statement::course_id($settings) . '/module/' . $section->id,
            statement::MODULE,
            $settings->language,
            $name,
            (string)$section->summary
        );
    }

    public static function lesson(\cm_info $cm, \stdClass $settings): ?array {
        global $DB;
        if (!in_array($cm->modname, self::LESSONS, true) || self::video_file($cm)) {
            return null;
        }
        $record = $DB->get_record($cm->modname, ['id' => $cm->instance], 'id, intro');
        $duration = (int)$DB->get_field('local_nelc_activity', 'duration', ['cmid' => $cm->id]);
        $section = self::section($cm, $settings);
        $base = $section['id'] ?? statement::course_id($settings);
        $description = (string)($record->intro ?? '');
        $details = [
            'activity' => statement::activity(
                $base . '/lesson/' . $cm->id,
                statement::LESSON,
                $settings->language,
                $cm->name,
                $description
            ),
            'parents' => $section ? [$section] : [],
            'result' => ['completion' => true],
        ];
        if ($duration > 0) {
            $details['result']['duration'] = statement::duration($duration * 60);
        }
        return $details;
    }

    public static function video_file(\cm_info $cm): ?\stored_file {
        if ($cm->modname !== 'resource') {
            return null;
        }
        $storage = get_file_storage();
        $files = $storage->get_area_files($cm->context->id, 'mod_resource', 'content', 0, 'sortorder DESC, id ASC', false);
        $main = reset($files);
        return $main && str_starts_with((string)$main->get_mimetype(), 'video/') ? $main : null;
    }
}
