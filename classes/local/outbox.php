<?php
namespace local_moodle_lrs_plugin\local;

defined('MOODLE_INTERNAL') || die();

/** Captures immutable statements and manages enrollment and delivery state. */
final class outbox {
    public static function lock(string $key, int $wait = 5): ?\core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory(config::COMPONENT);
        return $factory->get_lock($key, $wait) ?: null;
    }

    public static function lifecycle_key(int $courseid, int $userid, string $environment): string {
        return hash('sha256', "$environment:$courseid:$userid");
    }

    public static function event_key(int $lifeid, string $event, string $reference = ''): string {
        return hash('sha256', "$lifeid:$event:$reference");
    }

    public static function eligible(int $courseid, int $userid): bool {
        if ($courseid <= SITEID || $userid <= 0 || isguestuser($userid) || is_siteadmin($userid)) {
            return false;
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        return $context && is_enrolled($context, $userid, '', true) &&
            !has_capability('moodle/course:manageactivities', $context, $userid);
    }

    public static function capture(
        int $courseid,
        int $userid,
        string $event,
        int $timestamp,
        string $reference = '',
        array $details = []
    ): bool {
        global $DB;
        $environment = config::environment();
        $courseconfig = config::course($courseid, $environment);
        $destination = config::destination($environment);
        if (!$courseconfig || !$destination || !self::eligible($courseid, $userid)) {
            return false;
        }

        $key = self::lifecycle_key($courseid, $userid, $environment);
        $lock = self::lock($key);
        if (!$lock) {
            return false;
        }
        try {
            $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
            $course = $DB->get_record('course', ['id' => $courseid]);
            if (!$user || !$course || !config::course($courseid, $environment)) {
                return false;
            }
            $life = $DB->get_record('local_nelc_life', ['openkey' => $key]);
            if (!$life && $event !== 'registered') {
                return false;
            }
            $transaction = $DB->start_delegated_transaction();
            if (!$life) {
                $life = (object)[
                    'courseid' => $courseid,
                    'userid' => $userid,
                    'environment' => $environment,
                    'openkey' => $key,
                    'timecreated' => $timestamp,
                ];
                $life->id = $DB->insert_record('local_nelc_life', $life);
            }
            $context = [$life, $user, $course, $courseconfig, $destination];
            if ($event !== 'registered' && $event !== 'initialized' && !empty($details['learnerevidence'])) {
                self::insert($context, 'initialized', '', $timestamp, []);
            }
            $recorded = self::insert($context, $event, $reference, $timestamp, $details);
            $transaction->allow_commit();
            return $recorded;
        } finally {
            $lock->release();
        }
    }

    private static function insert(array $context, string $event, string $reference, int $timestamp, array $details): bool {
        global $DB;
        [$life, $user, $course, $courseconfig, $destination] = $context;
        $key = self::event_key($life->id, $event, $reference);
        if ($DB->record_exists('local_nelc_outbox', ['eventkey' => $key])) {
            return true;
        }
        $dependency = match ($event) {
            'registered' => null,
            'initialized' => self::event_key($life->id, 'registered'),
            default => self::event_key($life->id, 'initialized'),
        };
        $id = statement::uuid();
        $status = 'pending';
        $reason = null;
        $payload = null;
        $intent = null;
        try {
            if (!empty($details['issue'])) {
                throw new \DomainException($details['issue']);
            }
            $payload = json_encode(statement::build(
                $id,
                $event,
                $user,
                $course,
                $courseconfig,
                $life->environment,
                $timestamp,
                $details
            ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\DomainException $exception) {
            $status = 'blocked';
            $reason = $exception->getMessage();
            // Keep event facts for explicit revalidation. Learner profile data is resolved only when valid.
            $intent = json_encode($details, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $exception) {
            $status = 'blocked';
            $reason = 'invalid_statement';
        }
        $now = time();
        $DB->insert_record('local_nelc_outbox', (object)[
            'lifeid' => $life->id,
            'courseid' => $course->id,
            'userid' => $user->id,
            'instructorid' => $courseconfig->instructorid,
            'environment' => $life->environment,
            'eventtype' => $event,
            'eventkey' => $key,
            'statementid' => $id,
            'dependency' => $dependency,
            'destination' => $destination,
            'payload' => $payload,
            'intent' => $intent,
            'status' => $status,
            'reason' => $reason,
            'nextattempt' => $now,
            'timecreated' => $timestamp,
            'timemodified' => $now,
        ]);
        return true;
    }

    public static function revalidate(\stdClass $row): void {
        global $DB;
        $settings = config::course($row->courseid, $row->environment);
        if (
            $row->status !== 'blocked' || !$row->intent || $row->attempts || !$settings ||
                config::destination($row->environment) !== $row->destination ||
                !self::eligible($row->courseid, $row->userid)
        ) {
            throw new \moodle_exception('invalidrequest');
        }
        $user = $DB->get_record('user', ['id' => $row->userid, 'deleted' => 0, 'suspended' => 0], '*', MUST_EXIST);
        $course = get_course($row->courseid);
        $details = json_decode($row->intent, true, 32, JSON_THROW_ON_ERROR);
        try {
            $row->payload = json_encode(statement::build(
                $row->statementid,
                $row->eventtype,
                $user,
                $course,
                $settings,
                $row->environment,
                $row->timecreated,
                $details
            ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $row->intent = null;
            $row->instructorid = $settings->instructorid;
            $row->status = 'pending';
            $row->reason = null;
            $row->nextattempt = time();
        } catch (\DomainException $exception) {
            $row->reason = $exception->getMessage();
        }
        $row->timemodified = time();
        $DB->update_record('local_nelc_outbox', $row);
    }

    public static function close(int $courseid, int $userid): void {
        global $DB;
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if ($context && is_enrolled($context, $userid)) {
            return;
        }
        foreach (['sandbox', 'production'] as $environment) {
            $key = self::lifecycle_key($courseid, $userid, $environment);
            $lock = self::lock($key);
            if (!$lock) {
                continue;
            }
            try {
                if (!$context || !is_enrolled($context, $userid)) {
                    $DB->set_field('local_nelc_life', 'openkey', null, ['openkey' => $key]);
                }
            } finally {
                $lock->release();
            }
        }
    }

    public static function retry_delay(int $attempt, int $retryafter, int $ceiling): int {
        $delay = min($ceiling, 30 * (2 ** min(12, max(0, $attempt - 1))));
        return max($retryafter, min($ceiling, $delay + random_int(0, intdiv($delay, 4))));
    }

    public static function deliver(?callable $send = null): void {
        global $DB;
        $environment = config::environment();
        if (!config::enabled()) {
            return;
        }
        $lock = self::lock('worker:' . $environment, 0);
        if (!$lock) {
            return;
        }
        try {
            set_config($environment . '_lastworker', time(), config::COMPONENT);
            $destination = config::destination($environment);
            if (!$destination || config::value('paused', $environment)) {
                return;
            }
            $send ??= [transport::class, 'request'];
            $now = time();
            $rows = $DB->get_records_sql(
                "SELECT o.*
                   FROM {local_nelc_outbox} o
                   JOIN {local_nelc_course} c ON c.courseid = o.courseid
              LEFT JOIN {local_nelc_outbox} p ON p.eventkey = o.dependency
                  WHERE o.environment = :environment AND o.destination = :destination AND c.$environment = 1
                    AND o.status IN ('pending', 'retry') AND o.nextattempt <= :now
                    AND (o.dependency IS NULL OR p.status = 'sent')
               ORDER BY o.nextattempt, o.id",
                ['environment' => $environment, 'destination' => $destination, 'now' => $now],
                0,
                config::integer('batchsize', 25, 1, 100)
            );
            $start = hrtime(true);
            foreach ($rows as $row) {
                if (
                    (hrtime(true) - $start) / 1e9 >= 30 ||
                        !config::course((int)$row->courseid, $environment) ||
                        config::destination($environment) !== $destination
                ) {
                    break;
                }
                // No durable in-flight flag is needed. After a crash this row remains due with the same UUID.
                [$status, $reason, $retryafter] = $send(config::server($environment), $row->statementid, $row->payload);
                $row->attempts++;
                $row->timemodified = time();
                if ($status === 'retry' && $row->attempts >= config::integer('maxattempts', 8, 1, 30)) {
                    $status = 'dead';
                }
                if ($status === 'retry') {
                    $row->nextattempt = $row->timemodified + self::retry_delay(
                        $row->attempts,
                        $retryafter,
                        config::integer('maxdelay', 3600, 30, 86400)
                    );
                }
                if ($status === 'sent') {
                    $row->timesent = $row->timemodified;
                    $row->payload = null;
                }
                $row->status = $status;
                $row->reason = $reason ?: null;
                $transaction = $DB->start_delegated_transaction();
                $DB->update_record('local_nelc_outbox', $row);
                $DB->insert_record('local_nelc_attempt', [
                    'outboxid' => $row->id, 'status' => $row->status, 'reason' => $row->reason,
                    'timecreated' => $row->timemodified,
                ]);
                if ($status === 'blocked') {
                    set_config($environment . '_paused', 1, config::COMPONENT);
                }
                $transaction->allow_commit();
                if ($status === 'blocked') {
                    break;
                }
            }
        } finally {
            $lock->release();
        }
    }
}
