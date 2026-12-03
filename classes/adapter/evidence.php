<?php
namespace local_moodle_lrs_plugin\adapter;

defined('MOODLE_INTERNAL') || die();

/** A reference to a verified provider record and its reporting details. */
final class evidence {
    public function __construct(
        public readonly string $eventtype,
        public readonly int $courseid,
        public readonly int $userid,
        public readonly int $timestamp,
        public readonly string $reference,
        public readonly array $details,
    ) {
    }
}
