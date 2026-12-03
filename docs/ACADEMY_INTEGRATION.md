# Academy integration

The Academy platform owns commercial operations, student profile provisioning and enrollment initiation. Moodle owns learning records. Confirm whether Academy enrolls through Moodle's manual enrollment web service, another enrolled plugin, or an integration-specific path. Compare a synthetic Academy enrollment against the Moodle event and intended learner role. Inventory all systems that can send NELC Registered statements.

Moodle capture requires explicit server configuration of `registration_owner = moodle`. If Academy owns Registered, a separately approved shared-registration acknowledgment design is required to preserve ordering and deduplication before enabling delivery. Verify how actual reenrollment, multiple enrollment methods, scheduled enrollment, suspension and upgrades work for TS Academy.

```mermaid
sequenceDiagram
    Academy->>Moodle: Provision learner and enroll with student role
    Moodle->>Outbox: Capture Registered
    Learner->>Moodle: Open supported learning activity
    Moodle->>Outbox: Capture Initialized with Registered dependency
    Outbox->>FutureX: Deliver in prerequisite order
```

## Read-only production discovery checklist

The infrastructure owner should record the Moodle and web PHP versions, the PHP 8.3 CLI executable, the MySQL version, current cron command, relevant role archetypes and the configured course completion rules. Review **Site administration → Plugins → Plugins overview** for installed video, conference, evaluation and certificate providers. Review registered Academy web-service functions and a redacted enrollment trace. Confirm learner profile shortnames and field types without copying profile values or credentials. Report each provider's version and source link so its event contract can be verified.
