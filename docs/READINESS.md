# Release readiness

**Development alpha.** Use the package only for approved isolated testing. Verify the actual supported event and transport contracts before authorizing personal data delivery.

## Scope completed

- Baseline audit and reference review, architecture, data model, security, configuration, privacy and operational runbooks.
- Plugin-owned schema and migration, default-off environment and course controls, lifecycle capture, validation, outbox, retries and sanitized administration.
- Moodle completion and quiz integrations, native Resource video interval tracking and an adapter contract for provider-specific evidence.
- Automated tests, CI configuration and an installable ZIP with the original Moodle component name.

## Verification evidence

The isolated site installed under Moodle 4.5.1 with PHP 8.3.30 and MySQL 8.4.3. The local PHPUnit run passed 9 tests and 71 assertions. The seeded legacy course and activity migrations passed twice. The Moodle 4.5.1 Composer development dependency audit reported advisories. See [testing and acceptance](TESTING.md).

## Acceptance gaps

- Confirm Academy's producer for Registered and the eligible role and enrollment configuration.
- Obtain official sandbox and production endpoints, authentication and consumer acknowledgment semantics, approved platform metadata and profile mappings.
- Inventory and implement the actual attendance, course evaluation and certificate provider adapters.
- Verify standalone video and multi-video player behavior in browsers. The current connector tracks one main media source per native Resource activity.
- Run the MySQL 8.0/Linux/Apache compatibility lane, browser/RTL checks, concurrency and performance tests, and a backup and restore rehearsal.
- Obtain TS Academy privacy approval and evidence of the upstream MIT grant, then follow the NELC acceptance process.
