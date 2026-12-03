# Release readiness

**Development alpha ready for isolated staging acceptance with synthetic data.** Keep global and course delivery off while setting up staging. Verify the supported event and transport contracts before authorizing personal data delivery.

## Scope completed

- Baseline audit and reference review, architecture, data model, security, configuration, privacy and operational runbooks.
- Plugin-owned schema and migration, default-off environment and course controls, lifecycle capture, validation, outbox, retries and sanitized administration.
- Moodle completion and quiz integrations, native Resource video interval tracking and an adapter contract for provider-specific evidence.
- Automated tests, CI configuration and an installable ZIP with the original Moodle component name.

## Verification evidence

GitHub Actions passed both jobs on commit `29012deb`. The Moodle job ran 12 PHPUnit tests with 83 assertions on Moodle 4.5.1, PHP 8.3.37 and MySQL 8.0.43. The local seeded course and activity migrations passed twice, and a database-only restore preserved the fixture metadata and disabled switches. Composer reported 18 known advisories in Moodle's locked development dependencies. [Actions run](https://github.com/Mohamed-Salah199827/moodle-lrs-plugin/actions/runs/47138721786) · [Testing and acceptance](TESTING.md)

## Acceptance gaps

- Confirm Academy's producer for Registered and the eligible role and enrollment configuration.
- Obtain official sandbox and production endpoints, authentication and consumer acknowledgment semantics, approved platform metadata and profile mappings.
- Inventory and implement the actual attendance, course evaluation and certificate provider adapters.
- Verify standalone video and multi-video player behavior in browsers. The current connector tracks one main media source per native Resource activity.
- Verify Apache and browser/RTL behavior in staging. Run concurrency and performance tests and rehearse a complete application, database and Moodle data restore against a representative legacy installation.
- Obtain TS Academy privacy approval and evidence of the upstream MIT grant, then follow the NELC acceptance process.
