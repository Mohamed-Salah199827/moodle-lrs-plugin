# Rollback

For a delivery issue, disable the global switch and let the current worker finish. Capture its sanitized outcome and verify the queue stops advancing. Keep the LRS receipt records so the acceptance owner can reconcile stable UUIDs.

For a database or application rollback, schedule maintenance and restore the compatible application tree, Moodle database and Moodle data from the same recovery point. Removing the plugin directory alone leaves the database schema and may leave previously sent statements in the LRS. Restore the application and data into a clone first. Verify plugin build, course metadata, enrollment and completion workflows, then review database consistency and cache state before resuming. Keep the legacy synchronous worker path under operational control during rollback.

Restoration rehearsals require a separate staging backup and are pending. LRS statements require the NELC-authorized correction or retention procedure independently of Moodle restore.
