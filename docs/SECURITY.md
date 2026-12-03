# Security design

Use an exact approved HTTPS statements endpoint supplied through server configuration. Verify TLS, prohibit redirects and private/reserved IP destinations, and pin the validated address for each connection. Store authentication server-side. Restrict outbound access by infrastructure policy. Avoid raw payloads, response bodies and secrets in diagnostics. Enforce capability, session and enrollment checks on writes.

Payloads embed personal data and need database access control and retention. Browser media reports are inherently cooperative. Enforce interval, timing, enrollment and source checks and document remaining limits. Approval by TS Academy privacy and compliance owners is required for the chosen metadata and retention policy.
