# ADR-0008: Workflows, forms and industry packs as data

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

Business owners must create and change workflows themselves, by drag-and-drop, chat or voice, without developers. New industries must reach all eligible customers without a software release.

## Decision

- Workflow definitions are versioned JSON documents interpreted by a workflow engine in the Workflow module. Published versions are immutable; running instances stay on their version.
- Step types: trigger, task, condition, approval, message, escalation, handover, create_record (extensible by modules).
- Forms and custom fields are definitions stored per company, validated server-side.
- An **industry pack** is a versioned bundle (workflows, fields, wording, dashboards, default modules and roles) published from HQ's template studio via the control plane registry.
- Group rules are injected as locked steps.

## Alternatives considered

- BPMN engine (Camunda/Flowable). Rejected: heavy, not owner-friendly, extra runtime.
- Hard-coded workflows per industry. Rejected: requires releases and developers for every change.
- Temporal for durable execution. Deferred: revisit if engine durability needs exceed queues + persisted state.

## Consequences

- Engine must be deterministic, observable and testable (test-run mode with sample data).
- A JSON schema for workflow documents lives in `packages/workflow-core` and is shared by API, web builder and mobile.
