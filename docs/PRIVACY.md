# Privacy and retention

FutureX receives the approved learner identifier and email, course and activity events, timestamps and outcomes, plus the selected instructor's name and email. Registered includes learner full name and only explicitly mapped mobile, nationality or birth date. Browser reports store ranges tied to the Moodle learner, enrollment lifecycle and source. The plugin does not collect browser user-agent information.

The local queue stores pending statements as readable JSON in the Moodle database. Restrict database, backup and log access and verify storage encryption in the staging environment. It clears raw payloads after acknowledgment and expires old payloads, validation intents, attempt history and video intervals using the configurable retention period. Active lifecycle tombstones retain internal IDs, status and timestamp for deduplication. Closed lifecycle tombstones expire when retained delivery state ages out.

The dashboard requires the system-level view capability. Delivery actions and CSV export require the manage capability, POST and a valid Moodle session key. The dashboard and CSV export use operational fields without raw payloads or validation intents. Moodle privacy exports remain the route for authorized copies of personal data.

Moodle privacy requests resolve records by course context for learners and instructors. Exports disclose the requester's profile portion without the other person's identifying fields. Local deletion removes matching outbox, playback and lifecycle data and can disable a course if the configured instructor is erased. LRS copies require a separate approved controller process. Confirm data sharing, consent, access, retention and the applicable Saudi PDPL obligations with TS Academy privacy owners.
