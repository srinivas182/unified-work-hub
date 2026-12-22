# Domain model

> Status: **Proposed** (Sprint 1). Names here become table, class and API resource names. Changes after Sprint 2 need an ADR.

## Ubiquitous language

| Term                       | Meaning                                                                                                                                     |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| **Group**                  | The tenant. A subscriber account that owns one or more companies (e.g. Gatsheni Holdings). Billing, group rules and shared lists live here. |
| **Company**                | A business inside a group (e.g. Ekasi iT Solutions, Julocode). Has its own branding, domain, team, workflows, modules and billing settings. |
| **User**                   | A person with one login, who can belong to several companies and groups.                                                                    |
| **Membership**             | A user's role in one company (or at group level). Roles are per membership, never global.                                                   |
| **Party**                  | A client, supplier or other contact. Can be shared across a group.                                                                          |
| **Channel**                | A connected source of conversations: email mailbox, WhatsApp number, web form, client portal.                                               |
| **Conversation / Message** | An inbound or outbound thread on a channel.                                                                                                 |
| **Job**                    | Any unit of work: request, task, ticket, project, work order. Has one owner, a deadline and a status.                                       |
| **Workflow definition**    | A versioned description of the steps a type of job follows. Stored as data.                                                                 |
| **Workflow instance**      | One running execution of a workflow version for a job.                                                                                      |
| **Approval**               | A decision request with one or more ordered steps.                                                                                          |
| **Time target**            | How long a step or job should take, measured in working time. (Sometimes called an SLA.)                                                    |
| **Escalation policy**      | Who is alerted, and when, as a time target is consumed.                                                                                     |
| **Work order**             | A job one company asks another company in the same group to do.                                                                             |
| **Routing rule**           | Decides which company and person receive an inbound request.                                                                                |
| **Industry pack**          | A versioned bundle of workflows, fields, wording and dashboards for one industry.                                                           |
| **Module**                 | A plug-in that adds a business capability (CRM, invoicing, accounting...).                                                                  |

## Tenancy hierarchy

```mermaid
flowchart TB
    G[Group<br/>tenant, subscription, group rules]
    G --> C1[Company A]
    G --> C2[Company B]
    G --> C3[Company C]
    C1 --> T1[Teams / departments]
    C1 --> J1[Jobs, workflows, channels,<br/>modules, settings]
    U[User] -. membership + role .-> C1
    U -. membership + role .-> C2
    P[Party: client or supplier] -. shared in group if enabled .-> G
```

## Core entity relationships

```mermaid
erDiagram
    GROUP ||--o{ COMPANY : owns
    GROUP ||--o{ GROUP_RULE : sets
    GROUP ||--o{ PARTY : "shares (optional)"
    COMPANY ||--o{ TEAM : has
    COMPANY ||--o{ CHANNEL : connects
    COMPANY ||--o{ WORKFLOW_DEFINITION : defines
    COMPANY ||--o{ ROUTING_RULE : "assigns within"
    USER ||--o{ MEMBERSHIP : holds
    MEMBERSHIP }o--|| COMPANY : "in"
    MEMBERSHIP }o--|| ROLE : "has"
    ROLE ||--o{ ROLE_PERMISSION : grants
    CHANNEL ||--o{ CONVERSATION : receives
    CONVERSATION ||--o{ MESSAGE : contains
    CONVERSATION }o--o| JOB : "becomes / linked to"
    PARTY ||--o{ CONVERSATION : starts
    JOB }o--|| COMPANY : "belongs to"
    JOB }o--|| USER : "owned by"
    JOB ||--o{ JOB_LINK : "linked jobs"
    JOB ||--o{ COMMENT : has
    JOB ||--o{ ATTACHMENT : has
    JOB ||--o| WORKFLOW_INSTANCE : runs
    WORKFLOW_DEFINITION ||--o{ WORKFLOW_VERSION : versions
    WORKFLOW_VERSION ||--o{ WORKFLOW_INSTANCE : executes
    JOB ||--o{ APPROVAL : requests
    APPROVAL ||--o{ APPROVAL_STEP : "ordered steps"
    JOB ||--o{ TIME_TARGET : measured_by
    TIME_TARGET }o--|| ESCALATION_POLICY : follows
    JOB ||--o{ CALENDAR_EVENT : schedules
    WORK_ORDER }o--|| JOB : "requesting job"
    WORK_ORDER }o--|| JOB : "fulfilling job"
    COMPANY ||--o{ AUDIT_EVENT : records
```

## Entity notes

### Group (tenant)

- `id` (UUID v7), `name`, `slug`, `status` (`trial`, `active`, `suspended`, `quarantined`), `cell_id` (mirrored from control plane), `country_code`, `timezone`, `default_locale`.
- Owns group rules: approval limits, escalation chain, compliance steps, routing approval.

### Company

- `group_id`, `name`, `legal_name`, `registration_number` (optional), `vat_number` (optional), `industry_pack_id` + `industry_pack_version`, `branding` (logo, colours, wording overrides), `primary_domain`, `working_hours`, `holiday_calendar` (default `ZA`).

### User and membership

- A **user** has credentials and profile only. No role on the user record.
- A **membership** links user ↔ company (or user ↔ group for group-level roles) with a `role_id`, `status` and optional `expires_at` (for temporary contributors).
- Guests (clients, suppliers) are users with a guest membership limited to specific jobs.

### Role and permission

- System roles (seeded): group owner, group admin, group finance, group coordinator, group executive (read-only); company owner, company admin, supervisor, job lead, staff, finance/approver, HR, auditor; guest (client, supplier, contributor).
- Custom roles are composed from permissions. Permissions are strings of the form `module.resource.action` (e.g. `work.job.update`, `workflow.definition.publish`).
- Field-level visibility rules hide sensitive fields by role (e.g. salary).

### Job

- `company_id`, `type` (from the company's industry pack, e.g. ticket, project, site visit), `title`, `status`, `priority`, `owner_user_id`, `party_id`, `due_at`, `source_conversation_id`, `custom_fields` (JSONB, validated against field definitions).
- Every state change emits a domain event (`JobCreated`, `JobAssigned`, `JobStatusChanged`, `JobClosed`).

### Workflow

- **Definition** → many **versions** (immutable once published) → many **instances**.
- A version is a JSON document of steps: `trigger`, `task`, `condition`, `approval`, `message`, `escalation`, `handover`, `create_record`.
- Running instances always continue on the version they started with.
- Group rules appear as **locked steps** that company admins cannot remove.

### Time target and escalation

- Measured in **working time**, using the company's working hours and holiday calendar.
- Thresholds (default 50% reminder, 75% supervisor warning, 100% escalation) come from the escalation policy.

### Work order (between companies)

- Links a requesting job in company A to a fulfilling job in company B of the same group.
- Carries messages, files and the time target. On close, can trigger an inter-company invoice (finance suite).

### Audit event

- Append-only. `actor`, `action`, `subject`, `before`/`after` (sensitive fields masked), `ip`, `user_agent`, `occurred_at`. Never updated or deleted by the application.

## Identifiers and conventions

- Primary keys: **UUID v7** (time-ordered, safe to expose, merge-friendly across cells).
- Every tenant-owned table has `group_id` (not null) and, where applicable, `company_id`.
- Timestamps in UTC; display in the company's timezone.
- Money: integer minor units + ISO currency code (`ZAR` default).
- Soft deletes only where business-required; personal data deletion follows [POPIA](../security/popia.md).

## Open questions for the Sprint 1 workshops

1. Which job types does each pilot company use today (Ekasi: support, installs, hardware orders; Julocode: enquiries, projects, change requests)?
2. Which clients are shared between Ekasi and Julocode?
3. What are today's approval limits, and who approves?
4. Which statuses do teams actually use on a job?
