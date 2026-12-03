# TS Academy Moodle NELC / FutureX integration

Development build for Moodle 4.5 and PHP 8.3. It retains the upstream local plugin component, `local_moodle_lrs_plugin`. Global capture, sandbox course activation, production course activation and browser video tracking each require explicit configuration.

The build captures supported Moodle learning events, validates reporting metadata and delivers stable xAPI 1.0.3 statements from Moodle's scheduled task. It has an English and Arabic operations dashboard. Native video support targets explicitly configured Moodle Resource files with embedded playback. Attendance, ratings and certificates require verified provider contracts.

- [Install and upgrade](docs/INSTALLATION.md)
- [Configure and opt in](docs/CONFIGURATION.md)
- [Compliance evidence and gaps](docs/NELC_COMPLIANCE_MATRIX.md)
- [Testing](docs/TESTING.md) and [release readiness](docs/READINESS.md)
- [Deployment and rollback](docs/DEPLOYMENT.md)

Original plugin by Mohammed Hassan, copyright 2025. The upstream README and source headers declare MIT. The referenced license file is missing from the reviewed checkout and linked upstream. See [license provenance](docs/LICENSE_PROVENANCE.md).
