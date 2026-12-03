<?php
namespace local_moodle_lrs_plugin\local;

defined('MOODLE_INTERNAL') || die();

/** Environment-scoped capture and delivery configuration. */
final class config {
    public const COMPONENT = 'local_moodle_lrs_plugin';

    public static function environment(): string {
        return get_config(self::COMPONENT, 'environment') === 'production' ? 'production' : 'sandbox';
    }

    public static function enabled(): bool {
        return (bool)get_config(self::COMPONENT, 'enabled');
    }

    public static function course(int $courseid, string $environment): ?\stdClass {
        global $DB;
        if (!self::enabled() || self::environment() !== $environment) {
            return null;
        }
        $row = $DB->get_record('local_nelc_course', ['courseid' => $courseid]);
        return $row && !empty($row->$environment) ? $row : null;
    }

    public static function value(string $name, string $environment): string {
        return trim((string)get_config(self::COMPONENT, $environment . '_' . $name));
    }

    public static function integer(string $name, int $default, int $min, int $max): int {
        $value = get_config(self::COMPONENT, $name);
        return $value === false ? $default : min($max, max($min, (int)$value));
    }

    public static function server(string $environment): array {
        global $CFG;
        // Secrets and the exact destination are intentionally server configuration only.
        return (array)($CFG->local_nelc_lrs[$environment] ?? []);
    }

    public static function destination(string $environment): ?string {
        $server = self::server($environment);
        $endpoint = (string)($server['endpoint'] ?? '');
        $other = $environment === 'sandbox' ? 'production' : 'sandbox';
        $otherendpoint = (string)(self::server($other)['endpoint'] ?? '');
        if (
            !transport::valid_endpoint($endpoint) || $endpoint === $otherendpoint ||
                ($server['registration_owner'] ?? '') !== 'moodle'
        ) {
            return null;
        }
        return hash('sha256', $endpoint);
    }
}
