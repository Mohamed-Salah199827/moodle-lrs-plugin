# Installation and upgrade

Use Moodle 4.5.1 and PHP 8.3. Verify the plugin ZIP contains a single top-level `moodle_lrs_plugin` directory. Install that directory as `local/moodle_lrs_plugin` in Moodle. Use the deployment runbook for an approved rollout.

Run from the Moodle root with the appropriate OS user.

```sh
/usr/bin/php8.3 admin/cli/upgrade.php --non-interactive
/usr/bin/php8.3 admin/cli/purge_caches.php
```

The upgrade from build `2025121020` copies available legacy course and activity metadata. The original fields remain intact. Course activation and the global switch remain off initially. Old endpoint and credential settings are unused by the new version. Review and remove obsolete credentials through the approved secret handling process.
