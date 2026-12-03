<?php
namespace local_moodle_lrs_plugin\local;

defined('MOODLE_INTERNAL') || die();

/** Stores merged playback ranges in milliseconds. */
final class video {
    public static function load_player(\core\hook\output\before_standard_head_html_generation $hook): void {
        global $PAGE, $USER, $DB;
        if (
            $PAGE->pagetype !== 'mod-resource-view' || !config::enabled() ||
                !config::integer('videoenabled', 0, 0, 1) || !isloggedin()
        ) {
            return;
        }
        $cm = $PAGE->cm;
        if (
            !$cm || !config::course($cm->course, config::environment()) ||
                !outbox::eligible($cm->course, $USER->id) ||
                !$DB->get_field('local_nelc_activity', 'videoduration', ['cmid' => $cm->id])
        ) {
            return;
        }
        $file = activities::video_file($cm);
        if (!$file) {
            return;
        }
        $revision = (int)$DB->get_field('resource', 'revision', ['id' => $cm->instance], MUST_EXIST);
        $url = \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $revision,
            $file->get_filepath(),
            $file->get_filename()
        );
        $key = hash('sha256', $file->get_pathnamehash() . ':' . $file->get_contenthash());
        $endpoint = new \moodle_url('/local/moodle_lrs_plugin/ajax/video_watched.php');
        $PAGE->requires->js_call_amd('local_moodle_lrs_plugin/video', 'init', [
            $cm->id, $url->out(false), $key, $endpoint->out(false), sesskey(),
        ]);
    }

    public static function merge(array $ranges): array {
        usort($ranges, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($ranges as [$start, $end]) {
            $index = count($merged) - 1;
            if ($index >= 0 && $start <= $merged[$index][1]) {
                $merged[$index][1] = max($end, $merged[$index][1]);
            } else {
                $merged[] = [$start, $end];
            }
        }
        return $merged;
    }

    public static function covered(array $merged): int {
        return array_sum(array_map(static fn(array $range): int => $range[1] - $range[0], $merged));
    }

    public static function qualifies(array $merged, int $duration, bool $ended): bool {
        return $ended && $duration > 0 && self::covered($merged) * 10 >= $duration * 9;
    }

    public static function report(\cm_info $cm, \stdClass $settings, int $userid, array $input): bool {
        global $DB;
        $file = activities::video_file($cm);
        $length = 1000 * (int)$DB->get_field('local_nelc_activity', 'videoduration', ['cmid' => $cm->id]);
        $environment = config::environment();
        $openkey = outbox::lifecycle_key($cm->course, $userid, $environment);
        $life = $DB->get_record('local_nelc_life', ['openkey' => $openkey]);
        if (
            !$file || !$length || !$life || !is_int($input['duration'] ?? null) ||
                abs($length - $input['duration']) > 1000 || !is_bool($input['ended'] ?? null) ||
                !is_array($input['ranges'] ?? null) || count($input['ranges']) > 32
        ) {
            throw new \DomainException('invalid_video_report');
        }
        $source = hash('sha256', $file->get_pathnamehash() . ':' . $file->get_contenthash());
        if (($input['source'] ?? '') !== $source) {
            throw new \DomainException('invalid_video_report');
        }
        $ranges = [];
        $reported = 0;
        foreach ($input['ranges'] as $range) {
            if (
                !is_array($range) || !array_is_list($range) || count($range) !== 2 ||
                    !is_int($range[0]) || !is_int($range[1]) || $range[0] < 0 || $range[1] <= $range[0] ||
                    $range[1] > $length + 1000 || $range[1] - $range[0] > 5000
            ) {
                throw new \DomainException('invalid_video_report');
            }
            [$start, $end] = $range;
            $reported += $end - $start;
            if ($start < $length) {
                $ranges[] = [$start, min($length, $end)];
            }
        }
        if (!$ranges) {
            throw new \DomainException('invalid_video_report');
        }

        $lock = outbox::lock('video:' . $life->id . ':' . $cm->id);
        if (!$lock) {
            throw new \OverflowException('video_throttled');
        }
        try {
            $keys = ['lifeid' => $life->id, 'cmid' => $cm->id, 'sourcekey' => $source];
            $row = $DB->get_record('local_nelc_video', $keys);
            $now = time();
            $elapsed = $row ? $now - (int)$row->timemodified : 8;
            if ($elapsed < 2) {
                throw new \OverflowException('video_throttled');
            }
            if ($reported > min(60000, ($elapsed + 2) * 2500)) {
                throw new \DomainException('invalid_video_report');
            }
            if ($row && $row->duration != $length) {
                throw new \DomainException('invalid_video_report');
            }
            if ($row && $row->credited) {
                return true;
            }
            $current = $row ? json_decode($row->intervals, true, 512, JSON_THROW_ON_ERROR) : [];
            $merged = self::merge(array_merge($current, $ranges));
            if (count($merged) > 4096) {
                throw new \DomainException('invalid_video_report');
            }
            $reachedend = max(array_column($ranges, 1)) >= $length - 1000;
            $ended = ($row && $row->ended) || ($input['ended'] && $reachedend);
            $row = $row ?: (object)($keys + ['courseid' => $cm->course, 'userid' => $userid, 'duration' => $length]);
            $row->intervals = json_encode($merged, JSON_THROW_ON_ERROR);
            $row->ended = (int)$ended;
            $row->timemodified = $now;
            $row->credited = 0;
            if (!empty($row->id)) {
                $DB->update_record('local_nelc_video', $row);
            } else {
                $row->id = $DB->insert_record('local_nelc_video', $row);
            }
            if (self::qualifies($merged, $length, $ended)) {
                $section = activities::section($cm, $settings);
                $base = $section['id'] ?? statement::course_id($settings);
                $intro = (string)$DB->get_field('resource', 'intro', ['id' => $cm->instance]);
                $row->credited = (int)outbox::capture($cm->course, $userid, 'watched', $now, $cm->id . ':' . $source, [
                    'activity' => statement::activity(
                        $base . '/video/' . $cm->id . '/' . $source,
                        statement::VIDEO,
                        $settings->language,
                        $cm->name,
                        $intro
                    ),
                    'parents' => $section ? [$section] : [],
                    'result' => ['duration' => statement::duration(intdiv($length, 1000)), 'completion' => true],
                    'learnerevidence' => true,
                ]);
                if ($row->credited) {
                    $DB->set_field('local_nelc_video', 'credited', 1, ['id' => $row->id]);
                }
            }
            return (bool)$row->credited;
        } finally {
            $lock->release();
        }
    }
}
