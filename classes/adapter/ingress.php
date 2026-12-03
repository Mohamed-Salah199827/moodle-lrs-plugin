<?php
namespace local_moodle_lrs_plugin\adapter;

use local_moodle_lrs_plugin\local\outbox;
use local_moodle_lrs_plugin\local\statement;

defined('MOODLE_INTERNAL') || die();

/** A provider-specific Moodle observer submits independently verified evidence here. */
final class ingress {
    public static function capture(provider $provider, \core\event\base $event): bool {
        $record = $provider->resolve($event);
        if (!$record || !$record->reference || $record->timestamp <= 0 || $record->courseid !== $event->courseid) {
            return false;
        }
        $type = $record->details['activity']['definition']['type'] ?? '';
        $valid = match ($record->eventtype) {
            'attended' => $type === statement::CLASSROOM,
            'earned' => $type === statement::CERTIFICATE && self::valid_certificate($record->details),
            'rated' => $type === '' && self::valid_rating($record->details),
            default => false,
        };
        if (!$valid) {
            return false;
        }
        return outbox::capture(
            $record->courseid,
            $record->userid,
            $record->eventtype,
            $record->timestamp,
            $event->component . ':' . $record->reference,
            $record->details
        );
    }

    private static function valid_certificate(array $details): bool {
        $url = $details['extensions'][statement::CERTIFICATE_LOCATION] ?? '';
        return is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false &&
            parse_url($url, PHP_URL_SCHEME) === 'https';
    }

    private static function valid_rating(array $details): bool {
        $score = $details['result']['score'] ?? [];
        foreach (['min', 'max', 'raw', 'scaled'] as $name) {
            if (!isset($score[$name]) || (!is_int($score[$name]) && !is_float($score[$name])) || !is_finite($score[$name])) {
                return false;
            }
        }
        return $score['min'] < $score['max'] && $score['min'] <= $score['raw'] && $score['raw'] <= $score['max'] &&
            $score['scaled'] >= 0 && $score['scaled'] <= 1;
    }
}
