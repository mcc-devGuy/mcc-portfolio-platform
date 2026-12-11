# Production security release gate

**Policy:** No application code, database migration, authentication provider, or customer-facing product is released to production until the applicable gates below have passed in a controlled staging environment and the release has been explicitly approved.

A successful CI build is necessary but is not sufficient. CI uses disposable services; it does not prove that cPanel, DNS, TLS, cookies, mail, backups or production permissions are correctly configured.

## 1. Application and browser security

- [ ] HTTPS works on every active hostname with a valid certificate and HTTP redirects to HTTPS.
- [ ] `apps.mc-carney.com` uses a dedicated, host-only session cookie. Cookie domain is empty; it is never `.mc-carney.com`.
- [ ] Session cookie is Secure, HttpOnly and SameSite=Lax. Verify the actual response header in staging.
- [ ] Platform uses its dedicated `__Host-mcc_session` cookie name. Do not assume a `__Host-` prefix is supported by the framework's session-cookie name validation.
- [ ] Session-based CSRF protection is active. Verify a missing, invalid and stale token is rejected on every state-changing route.
- [ ] Cross-origin requests are denied unless an exact, documented origin is required. CORS must not use wildcard origins with credentials.
- [ ] Validate Origin/Referer where appropriate for sensitive browser state changes; SameSite alone is not the CSRF control.
- [ ] Review security headers, including Content-Security-Policy, frame restrictions, X-Content-Type-Options, Referrer-Policy and cache controls for authenticated responses.
- [ ] Verify login session ID regeneration, logout, idle expiry, absolute expiry, password-reset revocation and individual/other/all-session revocation.
- [ ] Verify every authenticated route enforces an active platform session through the central `platformAuth` route filter and the shared authentication service. New protected routes must be added to the protected route inventory; do not rely on UI hiding.
- [ ] Verify the public-route inventory is limited to the home/marketing route, registration, login, email verification, password recovery and the Google/Microsoft external sign-in start/callback endpoints. Account identity-link callbacks remain authenticated.
- [ ] Verify security headers on actual HTTPS staging responses, including the CSP report-only policy, frame restrictions, MIME sniffing protection, referrer policy and authenticated-page no-store cache controls.
- [ ] Review CSP violation reports/browser console on every page and provider flow before promoting the policy from report-only to enforced.
- [ ] Confirm HTTPS redirect and HSTS only after cPanel/reverse-proxy HTTPS detection and every active hostname/certificate have been verified. Do not enable `includeSubDomains` or preload until all subdomains are covered.
- [ ] Test account suspension, deletion and federated-identity unlink against existing sessions.

## 2. Identity and account protection

- [ ] Google and Microsoft OIDC are tested end-to-end using dedicated staging registrations and accounts.
- [ ] Test wrong state, wrong nonce, expired token, invalid signature, cancellation, duplicate identity, inactive account and provider outage.
- [ ] Callback URLs use the verified canonical `https://apps.mc-carney.com` base URL and exact registered paths.
- [ ] Provider secrets, encryption keys and SMTP credentials are held only in protected server-side configuration; never Git, browser code, deployment artefacts or chat.
- [ ] Email verification and password-reset links are HTTPS, single-use and expiring; mail delivery has monitoring, retry and resend procedures.
- [ ] Email verification links require an explicit CSRF-protected POST confirmation; a GET by an email security scanner must not activate an account.
- [ ] Add upstream rate limiting/WAF protection and review the current database login lockout against denial-of-service risks.
- [ ] Verify TOTP enrolment, encrypted secret storage, sign-in challenge enforcement for both password and Google/Microsoft OIDC, time-step replay rejection, failed-attempt lockout and single-use recovery codes.
- [ ] Partner-to-client authorisation requires the exact current session to be recorded as MFA-verified; test password-only denial, MFA challenge success, recovery-code success, session revocation and expiry.
- [ ] Privileged role assignment requires an active platform administrator using the exact MFA-verified session; recipients must have MFA enrolled. Self-grant is denied, and the final administrator cannot be revoked.
- [ ] Platform-admin and support routes must pass central authentication, exact-session MFA assurance and resource-specific platform permission checks. Unknown privileged resources are denied by default.
- [ ] Verify `support_agent` can access only its assigned support permissions and cannot access platform administration, billing or tenant-management privileges.
- [ ] Verify each support mutation requires its management permission, not merely read access. Every future controller/service must call `assertPlatformPermission()` for the exact operation; route filters are an additional enforcement layer, not a substitute.
- [ ] Define passkey requirements and recovery/support procedures before enabling privileged production access.

## 3. Tenant, partner and data isolation

- [ ] Review every tenant-owned read/write path for organisation scoping. Composite foreign keys are defence-in-depth, not a substitute for application authorisation.
- [ ] Run cross-tenant negative tests for every product data type, including assessments, evidence, reports, course records, orders and service engagements.
- [ ] Verify partner access requires an active relationship and explicit, unexpired grant, with product scope and access level checked server-side on every request. The authorisation call must include the current session token so the MFA assurance check cannot be bypassed.
- [ ] Verify organisation membership, product roles, invitations, revocation and account suspension cannot be bypassed through direct requests or identifier substitution.
- [ ] Verify role-scope boundaries: platform roles cannot be assigned as tenant-wide authority, product roles require the exact product context, and partner access requires partner-scoped permissions plus the explicit client grant.
- [ ] Confirm database credentials are least-privilege and not shared with the corporate website or Academy.
- [ ] Verify private uploads, generated reports, logs, session files and configuration are outside public document roots and cannot be fetched directly.

## 4. Hosting, deployment and recovery

- [ ] Verify actual cPanel document roots for `mc-carney.com`, `apps.mc-carney.com` and the Academy host before changing DNS or deploying.
- [ ] Keep application source, `.env`, Composer dependencies, writable files and logs outside the public document root wherever the hosting provider permits.
- [ ] Confirm supported PHP runtime and required extensions independently for web requests and CLI jobs.
- [ ] Confirm environment secrets and encryption key are present, private, backed up securely and excluded from Git and public backups.
- [ ] Test database backup and restore, file backup and restore, migration rollback/forward strategy and deployment rollback in staging.
- [ ] Confirm monitoring, alerting, error handling, log access, retention, deletion requests and incident response ownership.
- [ ] Run dependency/security audits and resolve critical/high exploitable findings before release.
- [ ] Do not run production migrations or deploy a production artefact without explicit release approval.

## 5. Privacy and legal readiness

- [ ] Publish accurate provider/controller information, Impressum and privacy information on the public website and link them from the platform and Academy.
- [ ] Provide platform-specific notices for accounts, workspaces, partner access, learning progress, assessments, evidence, billing and support.
- [ ] Confirm processor agreements, international transfers, retention schedules and deletion workflows for each service provider.
- [ ] Verify audit events and consent records are actually generated, access-controlled and retained according to policy.
- [ ] Review product claims so that readiness assessments do not promise or certify legal compliance.

## 6. Academy integration gate

- [ ] Verify the Academy's current canonical URL, application, database, hosting root and operational owner.
- [ ] Preserve the Academy as its current system of record for course content, enrolments and progress until an approved migration decision.
- [ ] Do not share PHP sessions, cookies or production database credentials between Academy and platform.
- [ ] Design and test a standards-based SSO/API integration before linking accounts or synchronising learner records.
- [ ] Define data ownership, stable external identifiers, error handling, reconciliation and privacy roles before any two-way data exchange.
- [ ] Treat `academy.mc-carney.com` as a candidate hostname only until DNS, TLS and hosting are verified.

## 7. FTPS deployment transport

The hosting administrator has confirmed that the FTP service presents the server's own TLS certificate. The FTP host specified for this project is **`mc-carney.com`**.

- Use **Explicit FTP over TLS (FTPS)** on port 21.
- Use `mc-carney.com` as the FTP client host and the `FTP_SERVER` deployment secret, as specified for this project.
- Keep certificate peer and hostname verification enabled. Before enabling automated uploads, verify that the FTP service certificate is valid for `mc-carney.com`. If it is not, ask the administrator for the certificate-matching server hostname rather than disabling validation or accepting a mismatch.
- Use the restricted deployment account, strong unique credentials and passive mode. Keep credentials in protected GitHub environment secrets or the hosting secret store.
- Upload only to the restricted staging location after explicit approval. FTPS upload is not production deployment.

The current workflow already requests explicit FTPS and leaves certificate verification enabled by default. The staging upload remains opt-in; changing the documented hostname does not itself configure GitHub secrets or trigger an upload.

## Release evidence

For each release, retain:
- successful CI run and commit SHA;
- staging test results and security review;
- migration and backup/restore evidence;
- approval record and deployment/rollback record;
- outstanding risks with an owner and accepted disposition.

A checklist item may be marked complete only with evidence from the relevant environment. An unverified configuration is not a pass.


## Platform privileged-role governance

- Platform-wide roles are stored separately from organisation membership roles in `platform_user_roles`.
- Grant/revoke operations must go through `PlatformPrivilegedAccessService`; direct writes bypass the MFA and audit policy and are prohibited.
- The granting actor must be an active platform administrator using the exact current MFA-verified session. The recipient must be active and have MFA enrolled before a platform role is granted.
- Self-grant is denied. Only platform-scoped roles can be assigned. Revocation of the final active platform administrator is denied.
- Assignment and revocation events are recorded in `audit_events`.
- The first platform administrator requires a controlled out-of-band bootstrap after a reviewed production release. Never add a public bootstrap route or seed a production administrator account.
- Future `platform-admin/*` and `support/*` routes are reserved for central authentication and MFA filters. Each controller must still check its required platform role; an MFA-verified session alone is not authorisation.
- No production migration, administrator bootstrap, deployment or role assignment is part of this PR.


## Platform role-specific authorisation

- Platform roles resolve permissions only through active assignments with `scope_type=platform`; tenant and product roles cannot satisfy platform permission checks.
- The `support_agent` role is separate from `platform_admin` and receives only the support permission catalogue.
- The central privileged route chain enforces authentication, exact-session MFA assurance and resource-specific permission mapping. Unknown resources fail closed with HTTP 403.
- Support case reads require `support.cases.view`; non-read methods require `support.cases.manage`. Account assistance and support audit have separate permission keys.
- Future controllers must invoke `PlatformPrivilegedAccessService::assertPlatformPermission()` for each sensitive action, including background/API entry points that do not traverse browser filters.
- No production deployment, production migration or privileged account bootstrap is part of this increment.


## Platform administration backend release gate

- [ ] Verify every `/platform-admin/*` endpoint passes central authentication, exact-session MFA assurance and its resource-specific platform permission.
- [ ] Verify the support role cannot access platform administration endpoints; organisation and product membership roles cannot satisfy platform permissions.
- [ ] Verify role assignment/revocation requires CSRF, an active platform-admin role, exact MFA-verified actor session and recipient MFA enrolment; self-grant and final-admin removal remain denied.
- [ ] Verify successful role changes revoke the recipient's active sessions and append audit records within the same transaction.
- [ ] Verify directory pagination and search limits, and confirm API payloads never include password hashes, token material, MFA secrets, recovery codes, raw audit metadata or IP hashes.
- [ ] Verify audit search is read-only. Before production, restrict database credentials/table privileges and establish protected off-host retention or immutable archive; the current MySQL table is not tamper-proof.
- [ ] Review account/organisation directory access and audit retention against GDPR purpose limitation, least privilege and retention policy.
- [ ] Keep account suspension/deletion, organisation lifecycle, product activation, billing, support case mutation and customer-content access disabled until their dedicated approval and audit workflows are implemented.
- [ ] Do not deploy or run production migrations until staging validation, backup/restore rehearsal, secrets configuration and explicit release approval are complete.
