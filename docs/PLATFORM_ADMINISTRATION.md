# Platform administration backend foundation

## Scope

This increment provides a protected backend API for the first administration-console phase. It does not expose a public administrator UI.

All endpoints are under `/platform-admin/*` and traverse the central authentication filter, exact-session MFA assurance filter, and resource-specific platform permission filter. State-changing endpoints additionally use CodeIgniter CSRF protection. The existing privileged role service repeats the actor's exact MFA-session and active platform-administrator checks inside the transaction.

## Endpoints

| Method | Endpoint | Required permission | Purpose |
|---|---|---|---|
| GET | `/platform-admin/users` | `platform.users.manage` | Paginated account directory; supports `q`, `status`, `page`, `per_page` |
| GET | `/platform-admin/organisations` | `platform.organisations.view` | Paginated organisation directory; supports `q`, `status`, `page`, `per_page` |
| GET | `/platform-admin/roles` | `platform.roles.manage` | Platform-scoped role catalogue and active assignment counts |
| GET | `/platform-admin/roles/assignments?user_id={id}` | `platform.roles.manage` | Role assignment history for one platform user |
| POST | `/platform-admin/roles/assign` | `platform.roles.manage` | Assign a platform-scoped role |
| POST | `/platform-admin/roles/revoke` | `platform.roles.manage` | Revoke a platform-scoped role |
| GET | `/platform-admin/audit` | `platform.audit.view` | Paginated audit-event search by event prefix and subject type |

The JSON API caps page sizes (100 maximum; audit defaults to 50). Account responses exclude password hashes, reset/verification tokens, session tokens, MFA secrets and recovery codes. Audit responses omit raw metadata and IP hashes. No endpoint returns credential material.

## Mutation controls

- Only an active platform administrator with the exact current MFA-verified session can assign or revoke roles.
- The recipient must be an active account with MFA enrolled.
- Self-grant is denied; only platform-scoped roles are accepted.
- The final active platform administrator cannot be revoked.
- A successful role change increments the recipient's session version and revokes existing sessions.
- Role assignment and revocation append audit events in the same transaction.
- Errors returned to clients are generic; details are logged server-side.

## Audit handling

The administration API exposes audit events read-only. This application increment does not add audit update/delete operations or an audit-edit UI. Existing role governance writes audit events transactionally with role changes.

This is application-level append-only behaviour, not a claim of tamper-proof storage. Production hardening must restrict database credentials and audit-table privileges, and should add protected off-host retention/backup or a separately controlled immutable archive. Do not represent the current MySQL table as cryptographically immutable.

## Deliberate exclusions

- No browser administration console or public administrator bootstrap.
- No account suspension/deletion, organisation suspension, billing changes, product activation or support case actions.
- No arbitrary cross-tenant record inspection or customer-content browsing.
- No production migration, deployment, administrator assignment or customer-data changes.

These actions need separate lifecycle rules, approval requirements, audit semantics and tenant privacy review before implementation.
