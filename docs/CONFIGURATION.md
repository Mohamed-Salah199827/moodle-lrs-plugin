# Configuration

Set `$CFG->local_nelc_lrs` in server-side Moodle configuration with environment-specific entries. For each, supply an approved exact HTTPS statements endpoint under `endpoint`, the integration-owned `registration_owner` as `moodle` only once confirmed, the agreed `method` as `POST` or `PUT`, and `auth` as `basic` or `bearer`. Use environment-specific credentials supplied at runtime for `secret` and, for Basic, `username`. Keep these values out of the repository. The transport uses IPv4, direct TLS and public addresses. Verify that the approved endpoints and infrastructure support those assumptions.

In Moodle's NELC settings, enter the assigned provider code and licensed names for each environment. Set identity to `idnumber` or `profile:<shortname>`. Set mobile, nationality and DOB mappings only after confirming which are required and authorized. Map DOB as a Moodle datetime timestamp or approved ISO/date string. Only Arabic and English labels included with the plugin are maintained here. Course activity language maps use the content language selected for that course.

In the dashboard, search for the candidate course and enter duration in minutes, course language, external ID, program URL and eligible instructor user ID. Treat the external ID as immutable once statements are sent. Activate only the chosen sandbox course. Enable the global switch and choose sandbox before creating a new synthetic test enrollment. Existing enrollments are outside the capture window.

For native Resource videos, configure the file duration in seconds and enable browser tracking. The page must render the configured video in a native video element. A revised file receives a new source identity. One resource serves one tracked main file.
