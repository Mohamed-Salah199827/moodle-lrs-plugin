# Database schema design

Use XMLDB and Moodle DML. Store activation and reporting metadata in local_nelc_course, migrated activity metadata in local_nelc_activity, learner lifecycle in local_nelc_life, and operational state in local_nelc_outbox. Store watched intervals in local_nelc_video and sanitized delivery outcomes in local_nelc_attempt. Unique keys guard course and activity rows, active lifecycle and logical event identity. The savepoint follows idempotent legacy metadata migration. Original core fields remain available for rollback.

```mermaid
erDiagram
    COURSE ||--o| LOCAL_NELC_COURSE : configures
    COURSE ||--o{ LOCAL_NELC_ACTIVITY : contains
    COURSE ||--o{ LOCAL_NELC_LIFE : scopes
    LOCAL_NELC_LIFE ||--o{ LOCAL_NELC_OUTBOX : orders
    LOCAL_NELC_LIFE ||--o{ LOCAL_NELC_VIDEO : tracks
    LOCAL_NELC_OUTBOX ||--o{ LOCAL_NELC_ATTEMPT : records
```
