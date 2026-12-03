# Architecture

Preserve the local plugin and replace the unsafe synchronous execution path. Capture statements inside Moodle, freeze successful validation output in a durable outbox, and transmit using a scheduled worker. Capture failures retain a sanitized reason and internal IDs. Require active environment and course configuration on capture and delivery. Snapshot request destination and keep the statement bytes stable across retries. Bind queue ordering to Moodle enrollment lifecycle and prevent cross-environment reuse.

```mermaid
flowchart LR
    Academy --> Moodle
    Moodle --> Observer
    Observer --> Outbox
    Outbox --> Worker
    Worker --> FutureX
    Outbox --> Admin
```

```mermaid
sequenceDiagram
    Moodle->>Observer: Committed learning event
    Observer->>Outbox: Persist validated statement or blocked event
    Worker->>Outbox: Select due item and check predecessor
    Worker->>FutureX: Send stable statement UUID
    Worker->>Outbox: Update delivery status
```

```mermaid
stateDiagram-v2
    [*] --> Pending
    Pending --> Sent
    Pending --> Retry
    Retry --> Pending
    Pending --> Failed
    Retry --> Dead
    Pending --> Blocked
```

Lifecycle keys join the active enrollment, learner, course and environment. The enrollment event and Moodle hook together identify newly created enrollments with a learner role. Most capture observers use post-transaction event delivery. Statement rows and lifecycle rows commit together under a lifecycle lock. Validation blocks retain an event intent for authorized revalidation, while successfully built payloads stay fixed through all attempts. Moodle's environment worker lock is the in-flight ownership signal. If a worker exits before persisting an acknowledgment, the next run sends the same UUID and payload.

Optional integrations implement the provider adapter contract after their authoritative event and record are verified.

```mermaid
flowchart LR
    Native_Player --> Playback_Intervals
    Playback_Intervals --> Server_Validation
    Server_Validation --> Persisted_Union
    Persisted_Union --> Threshold_And_End
    Threshold_And_End --> Watched_Outbox
```
