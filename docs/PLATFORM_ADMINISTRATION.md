# Platform administration backend foundation

## Scope

This increment provides a protected browser administration console at `/platform-admin/console`, backed by the protected JSON API. It is not a public page: central authentication, exact-session MFA assurance and the `platform.users.manage` permission are required before the console is rendered.

All endpoints are under `/platform-admin/*` and traverse the central authentication filter, exact-session MFA assurance filter, and resource-specific platform permission filter. State-changing endpoints additionally use CodeIgniter CSRF protection. The existing privileged role service repeats the actor's exact MFA-session and active platform-administrator checks inside the transaction.

## Console

The console provides bilingual English/German navigation for account and organisation directories, platform role history and assignment/revocation, and read-only audit events. It uses same-origin requests, the session CSRF token for role mutations, safe text rendering, pagination and server-side permission checks on every API request. A successful role mutation reloads the page to obtain the newly rotated CSRF token.

The console does not expose assessment answers, evidence content, tenant documents, payment data, raw audit metadata or IP hashes. Users without the relevant resource permission see a denied state for that section; support-agent permissions do not grant platform administration access. The console page itself requires `platform.users.manage`; its tabs call APIs with their own independent permissions.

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

- No public administrator bootstrap or support-agent console.
- No account suspension/deletion, organisation suspension, billing changes, product activation or support case actions.
- No arbitrary cross-tenant record inspection or customer-content browsing.
- No production migration, deployment, administrator assignment or customer-data changes.

These actions need separate lifecycle rules, approval requirements, audit semantics and tenant privacy review before implementation.
