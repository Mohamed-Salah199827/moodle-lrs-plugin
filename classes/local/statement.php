<?php
namespace local_moodle_lrs_plugin\local;

defined('MOODLE_INTERNAL') || die();

/** Builds the supported NELC profile statements and validates required Moodle metadata. */
final class statement {
    public const COURSE = 'https://w3id.org/xapi/cmi5/activitytype/course';
    public const LESSON = 'http://adlnet.gov/expapi/activities/lesson';
    public const MODULE = 'http://adlnet.gov/expapi/activities/module';
    public const QUIZ = 'http://id.tincanapi.com/activitytype/unit-test';
    public const VIDEO = 'https://w3id.org/xapi/video/activity-type/video';
    public const CLASSROOM = 'https://w3id.org/xapi/virtual-classroom/activity-types/virtual-classroom';
    public const CERTIFICATE = 'https://www.opigno.org/en/tincan_registry/activity_type/certificate';
    public const CERTIFICATE_LOCATION = 'http://id.tincanapi.com/extension/jws-certificate-location';
    public const EXT = 'https://nelc.gov.sa/extensions/';

    public static function valid_identity(string $identity): bool {
        return preg_match('/\A[124][0-9]{9}\z/', $identity) === 1;
    }

    public static function plain(string $html): string {
        $html = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', $html);
        $html = preg_replace('~</(?:p|div|li|h[1-6])\s*>|<br\b[^>]*>~i', ' ', $html);
        $decoded = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/[\p{Z}\s]+/u', ' ', $decoded));
    }

    public static function duration(int $seconds): string {
        return sprintf('PT%dH%02dM%02dS', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    public static function timestamp(int $seconds): string {
        return gmdate('Y-m-d\TH:i:s.000\Z', $seconds);
    }

    public static function uuid(): string {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function activity(string $id, string $type, string $language, string $name, string $description): array {
        $name = self::plain($name);
        if ($name === '' || !self::valid_activity_id($id)) {
            throw new \DomainException('missing_activity_metadata');
        }
        $definition = ['name' => [$language => $name], 'type' => $type];
        if (self::plain($description) !== '') {
            $definition['description'] = [$language => self::plain($description)];
        }
        return ['id' => $id, 'objectType' => 'Activity', 'definition' => $definition];
    }

    public static function course_id(\stdClass $courseconfig): string {
        global $CFG;
        return rtrim($CFG->wwwroot, '/') . '/course/' . rawurlencode($courseconfig->externalid);
    }

    public static function course_ready(\stdClass $course, \stdClass $courseconfig): bool {
        return $courseconfig->duration > 0 &&
            preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/', $courseconfig->externalid) === 1 &&
            preg_match('/\A[a-z]{2}(?:-[A-Z]{2})?\z/', $courseconfig->language) === 1 &&
            filter_var($courseconfig->programurl, FILTER_VALIDATE_URL) !== false &&
            parse_url($courseconfig->programurl, PHP_URL_SCHEME) === 'https' &&
            self::plain($course->fullname) !== '' && self::plain($course->summary) !== '';
    }

    public static function instructor(\stdClass $courseconfig): ?\stdClass {
        global $DB;
        $userid = (int)$courseconfig->instructorid;
        if (!$userid) {
            return null;
        }
        $context = \context_course::instance($courseconfig->courseid);
        // Use the configured teacher and verify that Moodle recognizes the teaching capability in this course.
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
        return $user && !is_siteadmin($userid) && is_enrolled($context, $user, 'moodle/course:manageactivities', true) &&
            validate_email($user->email) ? $user : null;
    }

    public static function build(
        string $id,
        string $event,
        \stdClass $user,
        \stdClass $course,
        \stdClass $courseconfig,
        string $environment,
        int $time,
        array $details
    ): array {
        global $CFG;
        $identity = self::profile($user, config::value('identity', $environment));
        if ($identity === '' || !self::valid_identity($identity) || !validate_email($user->email)) {
            throw new \DomainException($identity === '' ? 'missing_identity' : 'invalid_identity');
        }
        if (!self::course_ready($course, $courseconfig)) {
            throw new \DomainException('missing_course_metadata');
        }
        $instructor = self::instructor($courseconfig);
        if (!$instructor) {
            throw new \DomainException('missing_instructor');
        }
        $platform = config::value('platform', $environment);
        $names = ['ar-SA' => config::value('namear', $environment), 'en-US' => config::value('nameen', $environment)];
        if (!preg_match('/\A[A-Z0-9]+-[0-9]+\z/', $platform) || in_array('', $names, true)) {
            throw new \DomainException('invalid_platform');
        }
        $extensions = [self::EXT . 'platform' => ['name' => $names]];
        if ($event === 'registered') {
            $extensions += [
                self::EXT . 'duration' => self::duration((int)$courseconfig->duration * 60),
                self::EXT . 'lms_url' => $CFG->wwwroot,
                self::EXT . 'program_url' => $courseconfig->programurl,
                self::EXT . 'learner_full_name' => fullname($user),
            ];
            $fields = ['mobile' => 'learner_mobile_no', 'nationality' => 'learner_nationality', 'dob' => 'date_of_birth'];
            foreach ($fields as $setting => $name) {
                $mapping = config::value($setting, $environment);
                if ($mapping === '') {
                    continue;
                }
                $value = self::profile($user, $mapping);
                if ($setting === 'dob') {
                    $value = self::birth_date($value);
                }
                if ($value === '' || ($setting === 'mobile' && !preg_match('/\A\+?[0-9]{7,15}\z/', $value))) {
                    throw new \DomainException('invalid_learner_metadata');
                }
                $extensions[self::EXT . $name] = $value;
            }
        }

        $courseobject = self::activity(
            self::course_id($courseconfig),
            self::COURSE,
            $courseconfig->language,
            $course->fullname,
            $course->summary
        );
        $verb = match ($event) {
            'lesson', 'module', 'completed' => 'completed',
            default => $event,
        };
        $verbid = match ($verb) {
            'watched' => 'https://w3id.org/xapi/acrossx/verbs/watched',
            'earned', 'rated' => 'http://id.tincanapi.com/verb/' . $verb,
            default => 'http://adlnet.gov/expapi/verbs/' . $verb,
        };
        $context = [
            'instructor' => ['objectType' => 'Agent', 'name' => fullname($instructor), 'mbox' => 'mailto:' . $instructor->email],
            'platform' => $platform,
            'language' => $courseconfig->language,
            'extensions' => $extensions + ($details['extensions'] ?? []),
        ];
        if (isset($details['activity'])) {
            $context['contextActivities'] = ['parent' => array_merge($details['parents'] ?? [], [$courseobject])];
        }
        $statement = [
            'id' => $id,
            'actor' => ['objectType' => 'Agent', 'name' => $identity, 'mbox' => 'mailto:' . $user->email],
            'verb' => ['id' => $verbid, 'display' => ['en-US' => $verb]],
            'object' => $details['activity'] ?? $courseobject,
            'context' => $context,
            'timestamp' => self::timestamp($time),
        ];
        if (!empty($details['result'])) {
            $statement['result'] = $details['result'];
        }
        self::validate($statement);
        return $statement;
    }

    private static function valid_activity_id(string $url): bool {
        return filter_var($url, FILTER_VALIDATE_URL) !== false &&
            in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) &&
            parse_url($url, PHP_URL_USER) === null && parse_url($url, PHP_URL_PASS) === null;
    }

    private static function validate(array $statement): void {
        $object = $statement['object'];
        if (
            !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $statement['id']) ||
            !self::valid_activity_id($object['id'] ?? '') ||
            !self::valid_activity_id($object['definition']['type'] ?? '')
        ) {
            throw new \DomainException('invalid_statement');
        }
        foreach ($statement['context']['contextActivities']['parent'] ?? [] as $parent) {
            if (!self::valid_activity_id($parent['id'] ?? '')) {
                throw new \DomainException('invalid_statement');
            }
        }
        $result = $statement['result'] ?? [];
        foreach (['success', 'completion'] as $boolean) {
            if (array_key_exists($boolean, $result) && !is_bool($result[$boolean])) {
                throw new \DomainException('invalid_statement');
            }
        }
        if (isset($result['score'])) {
            $score = $result['score'];
            foreach ($score as $value) {
                if ((!is_float($value) && !is_int($value)) || !is_finite($value)) {
                    throw new \DomainException('invalid_statement');
                }
            }
            if (
                (isset($score['scaled']) && ($score['scaled'] < -1 || $score['scaled'] > 1)) ||
                (isset($score['min'], $score['max']) && $score['min'] >= $score['max']) ||
                (isset($score['raw'], $score['min']) && $score['raw'] < $score['min']) ||
                (isset($score['raw'], $score['max']) && $score['raw'] > $score['max'])
            ) {
                throw new \DomainException('invalid_statement');
            }
        }
    }

    private static function profile(\stdClass $user, string $mapping): string {
        global $CFG;
        if ($mapping === 'idnumber') {
            return trim((string)$user->idnumber);
        }
        if (!preg_match('/\Aprofile:([a-zA-Z0-9_]+)\z/', $mapping, $matches)) {
            return '';
        }
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $profile = profile_user_record($user->id, false);
        return trim((string)($profile->{$matches[1]} ?? ''));
    }

    private static function birth_date(string $value): string {
        if (preg_match('/\A[1-9][0-9]{7,10}\z/', $value)) {
            return gmdate('d/m/Y', (int)$value);
        }
        $format = str_contains($value, '/') ? 'd/m/Y' : 'Y-m-d';
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone('UTC'));
        return $date && $date->format($format) === $value ? $date->format('d/m/Y') : '';
    }
}
