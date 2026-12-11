# Central authentication and browser security controls

## Route authentication

The `platformAuth` CodeIgniter filter is the common enforcement point for routes that require an authenticated McCarney platform account. It delegates session validation to `PlatformAuthenticationService::authenticatedUserId()`, which checks the server-side session registry, token hash, absolute expiry, revocation state, account status and session version.

The filter is applied to every `workspace/*` route and every `account/*` route, including account identity-link callbacks. Existing controller-level checks remain as defence-in-depth; they are not removed by this change.

### Public route inventory

The following routes intentionally remain reachable without an existing McCarney session:

- `/` and the single-segment public page fallback.
- `/register`, `/login`, `/verify-email`, `/forgot-password`, `/reset-password`, `/mfa/challenge`.
- `POST /auth/external/{provider}` to initiate provider sign-in.
- `GET /auth/external/{provider}/callback` to complete provider sign-in.

The external sign-in callback must be public because it establishes the session. It still validates the session-bound OIDC state, nonce, PKCE verifier, provider signature/claims and the previously linked provider subject. It does not create an account or match users by email.

Any future protected controller or route must be registered with the `platformAuth` filter. Do not rely on hidden navigation links or controller UI logic as access control. The route inventory is a release-controlled artefact: new admin, product, billing, assessment, learning, service and API routes must be classified as public or authenticated and tenant-scoped before implementation.

## Role scope and tenant authorisation

Role scope is enforced by the authorisation service, not merely by the role assignment screen or foreign keys:

- Membership-wide assignments may grant only `organisation` or `partner` scoped roles.
- Product assignments may grant only `product` scoped roles and require the exact product ID in the permission check.
- `platform` scoped roles do not become platform administrators merely because an erroneous row is inserted into an organisation membership.
- Partner client access additionally requires a `partner` scoped role, an active partner membership/account/organisation, an active client organisation, an active relationship, an unexpired and unrevoked grant, sufficient access level, and an explicit product mapping for product-scoped grants.
- A product grant does not imply organisation-wide client access. A write grant does not imply admin access.

CI's `platform:smoke` test exercises cross-tenant context substitution, misassigned role scopes, valid and expired product roles, product boundaries, partner role requirements, wrong-product denial, access-level limits, grant expiry/revocation, relationship suspension/expiry, and partner/client suspension. These are disposable MySQL integration tests; they do not replace staging tests of every future product data endpoint.

## Multi-factor authentication

Accounts may opt in to RFC 6238 TOTP. Once enabled, password and linked Google/Microsoft sign-ins stop before session creation and require a short-lived second-factor challenge. TOTP secrets are encrypted at rest using a dedicated libsodium secretbox key; recovery codes are persisted only as hashes and are single-use. The service rejects reused TOTP time steps and applies a temporary lock after repeated failures.

Each server-side session now records its own `mfa_verified` assurance flag. It is set only when the TOTP or one-time recovery challenge succeeds; password-only sessions remain false. Partner-to-client authorisation requires the exact session token and verifies that the corresponding session is active, unrevoked, unexpired, current for the user's session version, and MFA-verified. An MFA-enabled account on a different device does not satisfy this check. All partner product endpoints must pass the current session token to `canAccessClientOrganisation()` / `assertClientAccess()`; omitting it fails closed.

Platform-wide roles are stored separately from tenant membership roles in `platform_user_roles`. `PlatformPrivilegedAccessService` is the only supported assignment path: the actor must hold an active `platform_admin` assignment and use an active, unrevoked, unexpired MFA-verified session; the recipient must have an active account and completed MFA enrolment; self-granting is denied. Only roles with `scope_type=platform` can be assigned through this service. Assignments and revocations are written to `audit_events`.

The service prevents revoking the final active `platform_admin`. The first administrator still requires a controlled, out-of-band bootstrap after deployment; do not expose a self-service bootstrap endpoint.

Privileged routes pass three independent checks: central authentication, exact-session MFA assurance, and resource-specific platform permission. `PlatformRoleAuthorizationFilter` maps `/platform-admin/roles`, `/users`, `/products`, `/audit` and `/settings` to distinct `platform.*` permissions. Support routes map `/support/cases`, `/accounts` and `/audit` to separate `support.*` permissions; non-read case requests require `support.cases.manage`. Unknown privileged resources are denied by default. `PlatformPrivilegedAccessService::assertPlatformPermission()` is the reusable server-side check for controller actions and non-browser entry points; it validates the exact MFA-verified session and resolves permission only through active `platform`-scoped role assignments.

The seeded `support_agent` role receives only support permissions. It cannot inherit `platform_admin` or tenant billing privileges. The `platform_admin` role receives the platform permission catalogue. This increment adds the permission policy and route filters but does not expose administration or support controllers/routes yet; each future endpoint must still enforce its resource/action permission in the controller or service layer.

## Response headers

The global `platformSecurityHeaders` after-filter sets:

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- A restrictive `Permissions-Policy` disabling camera, microphone and geolocation.
- `X-Permitted-Cross-Domain-Policies: none`
- A baseline `Content-Security-Policy-Report-Only` policy.

The CSP is intentionally report-only in this increment. This avoids breaking legitimate UI/provider flows before the complete rendered application and all assets have been reviewed in staging. Review browser console/violation telemetry and then tighten and enforce the policy in a later release. The initial policy allows same-origin scripts, same-origin plus inline styles, HTTPS/data images and same-origin connections.

Authentication, recovery, account and workspace pages receive `Cache-Control: private, no-store`, `Pragma: no-cache` and `Expires: 0` headers to prevent shared/proxy caching of sensitive responses.

## HTTPS, HSTS and cross-origin policy

This increment does not force HTTPS or emit HSTS. The actual cPanel TLS termination and reverse-proxy headers have not yet been verified. Enabling global HTTPS redirects before confirming proxy-aware secure-request detection can create redirect loops or break callback URLs. The release gate requires HTTPS verification before enabling the redirect and HSTS, and explicitly prohibits `includeSubDomains`/preload until all active subdomains are verified.

No CORS filter is enabled. Cross-origin API access remains unavailable by default; any future requirement must define exact trusted origins and must not combine wildcard origins with credentials. Session-based CSRF remains required on state-changing browser routes.

## Validation

CI runs `platform:auth-filter-smoke` against disposable MySQL. It verifies that a guest is redirected, a valid active session passes, and a logged-out session is rejected. The normal CI route boot test verifies that the filter alias resolves. Staging must additionally verify actual response headers, all public OIDC callback paths and missing/invalid CSRF tokens before release.

No production deployment, DNS change or production database operation is part of this change.


## Platform administration backend

The initial protected administration API is documented in `docs/PLATFORM_ADMINISTRATION.md`. It provides paginated read-only directories for platform users and organisations, platform-role and role-assignment views, controlled role assignment/revocation, and read-only audit-event search. All endpoints are under `platform-admin/*` and inherit central authentication, exact-session MFA assurance and resource-specific platform permission checks. Mutations additionally require CSRF.

The API deliberately excludes password hashes, verification/reset tokens, session tokens, MFA secrets, recovery codes, raw audit metadata and IP hashes. Account and organisation directories are read-only in this increment; suspension, deletion, product activation, billing and customer-content access are not exposed.

Audit event reads are read-only and existing role changes append audit rows transactionally. This is not yet tamper-proof storage at the database layer. Before production, database credentials and audit-table privileges must be restricted and an independently protected off-host retention/archive process should be established. Do not claim cryptographic immutability for the current MySQL audit table.
