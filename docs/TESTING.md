# Testing and acceptance

Use the Moodle tag `v4.5.1` and Composer's lock file, PHP 8.3 with required Moodle extensions, and a dedicated MySQL 8.0 database. Keep the real endpoint and credentials out of the test environment. Local PHPUnit uses an injected transport double, so lifecycle tests cannot contact the LRS.

Copy the plugin directory to `local/moodle_lrs_plugin`. Set Moodle's PHPUnit prefix and data directory using `config-dist.php`, then run the following from Moodle's root.

```sh
composer install --no-interaction --prefer-dist
/usr/bin/php8.3 admin/tool/phpunit/cli/init.php --disable-composer
/usr/bin/php8.3 vendor/bin/phpunit --testsuite local_moodle_lrs_plugin_testsuite
```

For frontend checks, run `node tools/build-amd.mjs --check` and `node --input-type=module --check < amd/src/video.js`. Browser acceptance should cover pause, seek, end, 89% and 90% unique playback, two devices, successive players, duration mismatches, CSRF and cross-course access. Exercise English and Arabic themes.

## Executed locally

- Moodle 4.5.1 build 20241209, PHP 8.3.30 and MySQL 8.4.3 on Windows. PHPUnit 9.6.18 passed 9 tests and 71 assertions, covering event ordering, stable retries, environment isolation, identity correction, quiz rescaling, course completion, privacy deletion and video persistence.
- Fresh site installation passed. Migration smoke checks seeded legacy course, Lesson and Resource metadata and ran the migration twice. They verified migrated values, preserved core columns, deduplication and default-off activation. These checks use representative legacy columns in an isolated database.
- An authenticated HTTP smoke test on localhost opened the dashboard, found the synthetic course and confirmed the default-off status. The video endpoint rejected GET with HTTP 405.
- PHP syntax checks, the repository's Moodle PHPCS ruleset, pinned ESLint, AMD build verification and ZIP structure verification passed. The PHPCS ruleset excludes boilerplate and PHPDoc enforcement while checking the Moodle code style rules.
- Composer reported 18 advisories across nine packages in Moodle 4.5.1's development lockfile. The lockfile has no production Composer packages. This audit covers the lockfile and leaves Moodle's bundled runtime components outside its scope.

MySQL 8.0 on Linux, Apache, real browser playback and RTL, a local HTTPS LRS server, peak-volume benchmarks and operational rollback rehearsal need separate evidence before production acceptance.
