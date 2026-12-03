<?php
namespace local_moodle_lrs_plugin\adapter;

defined('MOODLE_INTERNAL') || die();

/** Integration boundary for a confirmed attendance, rating or certificate provider. */
interface provider {
    /**
     * Resolve provider-authoritative evidence. Return null for unrelated, unconfirmed or ineligible events.
     *
     * @param \core\event\base $event Original provider event
     * @return evidence|null Normalized evidence backed by an authoritative record
     */
    public function resolve(\core\event\base $event): ?evidence;
}
