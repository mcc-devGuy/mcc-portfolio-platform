# Platform administration and support operations

## Platform administration console

The protected browser console is available at `/platform-admin/console`. It requires central authentication, an exact-session MFA assurance record and the `platform.users.manage` permission. Its account, organisation, role and audit APIs each retain their own resource permission checks.

The console does not expose assessment answers, evidence content, tenant documents, payment data, raw audit metadata or IP hashes. Support-agent permissions do not grant platform administration access.

## Support case workflow

The support API operates only on customer-created `service_requests`; it is not a general tenant data browser.

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| GET | `/support/cases` | `support.cases.view` | Paginated queue; optional status and text query |
| GET | `/support/cases/{id}` | `support.cases.view` | One service request and assignment history |
| POST | `/support/cases/{id}/assign` | `support.cases.manage` | Assign to an active, MFA-enrolled support agent |
| POST | `/support/cases/{id}/status` | `support.cases.manage` | Apply an allowed lifecycle transition |

Every API operation independently checks the exact current MFA-verified session and the required support permission. Route filters provide an additional authentication, MFA and resource-permission gate. Mutations require CSRF.

The queue returns only case reference, organisation display name, requester name/email, service type, status and creation time. The detail endpoint returns the service-request description because it is the submitted support request; it does not fetch assessment answers, evidence, assessment results, documents, payment information or unrelated tenant records.

Assignments are retained as history. An assignee must have an active platform `support_agent` role, active account and MFA enrolment. Reassignment closes the prior assignment record before creating a new one. Status changes follow a controlled lifecycle:

- `new → open`
- `open → pending_customer | resolved`
- `pending_customer → open | resolved`
- `resolved → open | closed`
- `closed` is terminal in this increment.

Assignment and status mutations write structured audit events in the same database transaction. Internal notes are stored in a separate append-only `support_case_internal_notes` table and are never included in the ordinary case-detail payload or customer-facing service-request content. Reading notes requires `support.cases.view`; adding notes requires `support.cases.manage`, an exact MFA-verified session and CSRF. Notes are limited to 4,000 characters, are plain text, and cannot be edited or deleted through the support API. The audit event records the note ID and character count, never the note body. Customer messaging, account impersonation, password resets and tenant-content browsing are not included. The separate bilingual browser workspace is available at `/support/console`. It uses the support queue, case detail, eligible-agent directory and case mutation APIs; every API call retains the same server-side MFA and permission checks. The eligible-agent directory is limited to active, MFA-enrolled users with the platform `support_agent` role. A separate `support_viewer` platform role has read-only case and note access; it cannot add notes, assign cases, change status or appear in the assignee directory. The support console hides management controls when the user lacks `support.cases.manage`, while the service layer remains authoritative.

### Internal case notes

| Method | Endpoint | Permission | Purpose |
|---|---|---|---|
| GET | `/support/cases/{id}/notes` | `support.cases.view` | Read internal staff notes for one case |
| POST | `/support/cases/{id}/notes` | `support.cases.manage` | Append a plain-text internal note (maximum 4,000 characters) |

Notes are a support-only record, separate from the customer-submitted request description. They are append-only in this increment; no edit or delete endpoint exists. The service validates the parent case and organisation before insertion, and writes the note and metadata-only audit event in one transaction. Composite foreign keys also enforce at database level that every note and assignment belongs to the same organisation as its referenced service request.

## Audit handling

Audit events are application-level append-only records, not cryptographically immutable storage. Production release still requires restricted database privileges and protected off-host retention/backup.

## Release boundary

This increment adds a database integrity migration and a read-only support role. The bilingual support console and internal-notes UI are already implemented. It does not deploy to production or run a production migration.
