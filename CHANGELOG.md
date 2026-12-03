# Changelog

## 3.0.0-alpha

- Kept the Moodle component name and replaced core-table writes with plugin-owned XMLDB tables. The upgrade preserves legacy metadata and starts with course switches off.
- Replaced synchronous event delivery with an environment-bound outbox and scheduled processing. Registered precedes Initialized and other learning events.
- Added configurable identity mapping, instructor selection, course metadata, supported learning activity handlers and native video interval tracking.
- Removed the legacy open video web service and statement-sending connection test. Added authenticated progress input, opt-in course management, operational diagnostics and privacy handling.
- Attendance, evaluation and certificate handlers require the installed providers and documented acceptance rules.
