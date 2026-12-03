# Testing and acceptance

Use the Moodle tag `v4.5.1` and Composer's lock file, PHP 8.3 with required Moodle extensions, and a dedicated MySQL 8.0 database. Keep the real endpoint and credentials out of the test environment. Local PHPUnit uses an injected transport double, so lifecycle tests cannot contact the LRS.

Copy the plugin directory to `local/moodle_lrs_plugin`. Set Moodle's PHPUnit prefix and data directory using `config-dist.php`, then run the following from Moodle's root.

```sh
composer install --no-interaction --prefer-dist
/usr/bin/php8.3 admin/tool/phpunit/cli/init.php --disable-composer
/usr/bin/php8.3 vendor/bin/phpunit --testsuite local_moodle_lrs_plugin_testsuite --fail-on-skipped --fail-on-incomplete
```

Moodle 4.5.1's PHPUnit initializer checks that PHP can select `en_AU.UTF-8` for `LC_TIME` on Linux. The GitHub runner generates the locale and verifies it with PHP before initialization.

For frontend checks, run `node tools/build-amd.mjs --check` and `node --input-type=module --check < amd/src/video.js`. Browser acceptance should cover pause, seek, end, 89% and 90% unique playback, two devices, successive players, duration mismatches, CSRF and cross-course access. Exercise English and Arabic themes.

## GitHub Actions evidence

- On commit `29012deb`, the `moodle` job installed Moodle 4.5.1 build 20241209 and ran the plugin suite with PHP 8.3.37 and MySQL 8.0.43 on Linux. PHPUnit passed 12 tests and 83 assertions. The suite includes default-off behavior, viewer and manager capabilities, privacy deletion, payload retention and stopping queued delivery when disabled. [Moodle job](https://github.com/Mohamed-Salah199827/moodle-lrs-plugin/actions/runs/47138721786/job/144367965635)
- The `quality` job passed PHP syntax, Moodle PHPCS, JavaScript validation, AMD build verification, ZIP validation and Gitleaks. Gitleaks scanned the PR's commit range and reported no leaks. Both jobs and their steps completed successfully. [Quality job](https://github.com/Mohamed-Salah199827/moodle-lrs-plugin/actions/runs/47138721786/job/144367966785)
- Composer reported 18 advisories in nine locked development packages. CI emits the complete report and warns on the exact known development findings. New, ignored, abandoned or runtime findings and audit errors fail the gate. The audit covers the pinned Composer lock. Moodle's bundled runtime components require their own review.

## Executed locally

- Moodle 4.5.1 build 20241209, PHP 8.3.30 and MySQL 8.4.3 on Windows. PHPUnit 9.6.18 passed 9 tests and 71 assertions, covering event ordering, stable retries, environment isolation, identity correction, quiz rescaling, course completion, privacy deletion and video persistence.
- Fresh site installation passed. Migration smoke checks seeded legacy course, Lesson and Resource metadata and ran the migration twice. They verified migrated values, preserved core columns, deduplication and default-off activation. These checks use representative legacy columns in an isolated database.
- An authenticated HTTP smoke test on localhost opened the dashboard, found the synthetic course and confirmed the default-off status. The video endpoint rejected GET with HTTP 405.
- PHP syntax checks, the repository's Moodle PHPCS ruleset, pinned ESLint, AMD build verification and ZIP structure verification passed. The PHPCS ruleset excludes boilerplate and PHPDoc enforcement while checking the Moodle code style rules.
- Composer reported 18 advisories across nine packages in Moodle 4.5.1's development lockfile. The lockfile has no production Composer packages. This audit covers the lockfile and leaves Moodle's bundled runtime components outside its scope.

A synthetic Moodle database backup was restored into a separate local database. The restored course and activity metadata matched the source, with global and course delivery still off. A complete application, database and Moodle data restore from a representative staging backup remains open.

Apache, real browser playback and RTL, a local HTTPS LRS server, peak-volume benchmarks and the full operational rollback rehearsal need separate staging evidence.
