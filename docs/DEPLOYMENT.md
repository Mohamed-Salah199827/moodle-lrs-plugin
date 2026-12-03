# Controlled deployment runbook

1. Inventory installed Moodle local plugins and activity providers in staging and on the production discovery checklist. Record versions and course completion settings.
2. Verify PHP 8.3 explicitly for the web handler and CLI. Confirm MySQL version, the environment check and outbound TLS reachability from staging to the approved sandbox endpoint.
3. Capture a consistent database backup, application files including configuration, and a Moodle data backup or approved snapshot. Document restoration order and rehearse it on a separate clone.
4. Check free space for the package, backups, temporary files, logs and database growth. Schedule the approved maintenance window.
5. Verify the package digest and the target directory. Resolve license provenance before distribution. This plugin has no new runtime Composer dependency beyond Moodle.
6. Deploy the plugin files and run the Moodle upgrade and cache purge using PHP 8.3.

   ```sh
   /usr/bin/php8.3 admin/cli/maintenance.php --enable
   /usr/bin/php8.3 admin/cli/upgrade.php --non-interactive
   /usr/bin/php8.3 admin/cli/purge_caches.php
   /usr/bin/php8.3 admin/cli/maintenance.php --disable
   ```

7. Configure the approved sandbox endpoint and metadata. Select one test course. Start with synthetic learners and verify lifecycle, course completion and one qualifying video.
8. Observe scheduled task runs and queue states. Check timeout recovery, authorization pause and sanitized delivery history in staging.
9. Obtain TS Academy privacy and operations approval and NELC acceptance of the actual statements, authentication and idempotency behavior.
10. Enable production for explicitly approved courses in batches. Monitor queue age, delivery success, validation issues, worker runtime and disk growth. Follow the rollback runbook if acceptance checks fail.

Recommend a separately approved change to invoke `/usr/bin/php8.3` for the existing Moodle cron. Keep that change outside the plugin rollout.

```mermaid
flowchart LR
    Staging --> Sandbox
    Sandbox --> NELC_Acceptance
    NELC_Acceptance --> TS_Academy_Approval
    TS_Academy_Approval --> Single_Production_Course
    Single_Production_Course --> Gradual_Rollout
```
