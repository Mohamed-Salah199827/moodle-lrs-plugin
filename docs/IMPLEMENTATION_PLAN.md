# Implementation plan

1. Establish reference evidence and audit.
2. Replace core schema writes with XMLDB, upgrade metadata and add gated settings.
3. Centralize statement creation and freeze validated payloads for deterministic retries.
4. Switch events over to the background delivery path. Retire old public video and fake connectivity paths at the same changeover.
5. Add activity adapters, persisted video intervals and learner lifecycle checks.
6. Add operational visibility, privacy support and verification. Keep unsupported providers gated pending documented event contracts.
7. Validate fresh and upgraded Moodle on isolated PHP 8.3/MySQL, rehearse rollback, then obtain TS Academy/NELC acceptance before production activation.
