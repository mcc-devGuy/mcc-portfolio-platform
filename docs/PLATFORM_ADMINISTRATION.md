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

Assignment and status mutations write structured audit events in the same database transaction. No free-text internal notes, customer messaging, account impersonation, password resets or tenant-content browsing are included. The separate bilingual browser workspace is available at `/support/console`. It uses the support queue, case detail, eligible-agent directory and case mutation APIs; every API call retains the same server-side MFA and permission checks. The eligible-agent directory is limited to active, MFA-enrolled users with the platform `support_agent` role. Users with view-only permission can still review cases; assignment controls remain unavailable to them.

## Audit handling

Audit events are application-level append-only records, not cryptographically immutable storage. Production release still requires restricted database privileges and protected off-host retention/backup.

## Release boundary

This change adds one database migration and backend routes only. It does not deploy to production or run a production migration. A separate support-agent browser console can be developed after this backend is reviewed and verified.
