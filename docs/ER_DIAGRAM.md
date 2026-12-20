# NexCall AI — Entity Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ ROLE_USER : has
    ROLES ||--o{ ROLE_USER : assigned_to
    ROLES ||--o{ PERMISSION_ROLE : grants
    PERMISSIONS ||--o{ PERMISSION_ROLE : granted_by

    STUDENTS ||--o{ STUDENT_GROUP_MEMBERS : belongs_to
    STUDENT_GROUPS ||--o{ STUDENT_GROUP_MEMBERS : contains
    STUDENTS ||--o{ STUDENT_CONSENTS : records
    STUDENTS ||--o| SUPPRESSION_LIST : may_have

    VOICE_TEMPLATES ||--o{ CAMPAIGNS : templates
    USERS ||--o{ CAMPAIGNS : creates
    CAMPAIGNS ||--o{ CAMPAIGN_RECIPIENTS : snapshots
    STUDENTS ||--o{ CAMPAIGN_RECIPIENTS : participates_in

    CAMPAIGN_RECIPIENTS ||--o{ CALL_ATTEMPTS : generates
    CAMPAIGNS ||--o{ CALL_ATTEMPTS : owns
    CALL_ATTEMPTS ||--o{ WEBHOOK_EVENTS : receives

    CAMPAIGNS ||--o{ FOLLOW_UP_TASKS : produces
    CAMPAIGN_RECIPIENTS ||--o| FOLLOW_UP_TASKS : converts_to
    STUDENTS ||--o{ FOLLOW_UP_TASKS : tracked_in
    USERS ||--o{ FOLLOW_UP_TASKS : assigned_to
    FOLLOW_UP_TASKS ||--o{ FOLLOW_UP_NOTES : documents

    USERS ||--o{ IMPORT_BATCHES : initiates
    USERS ||--o{ ACTIVITY_LOGS : performs
    USERS ||--o{ INTEGRATION_SETTINGS : updates
    USERS ||--o{ SYSTEM_SETTINGS : updates
```
