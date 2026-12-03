# Troubleshooting

- For blocked profile or course records, use the sanitized reason to correct the underlying Moodle data, then revalidate from the dashboard. Only records that have not been attempted are revalidated.
- For an authorization pause, verify the approved server-side credentials, run the read-only connection test, resume the environment and explicitly retry its blocked delivery.
- For a destination mismatch, review the intended environment and endpoint. A queued event remains bound to its original endpoint fingerprint.
- For an xAPI conflict or malformed success response, reconcile the statement UUID with the LRS administrator before retrying. A conflict does not establish that the original payload was accepted.
- A downstream event waits for its prerequisite. Begin with the learner's original Registered or Initialized event.
- An HTML video must use the main configured Resource file in a Moodle-rendered player. Confirm the server duration and test from a newly enrolled sandbox learner.
