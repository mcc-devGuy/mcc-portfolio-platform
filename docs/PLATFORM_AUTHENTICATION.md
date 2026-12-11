# Platform authentication — initial implementation

This increment adds first-party account registration and session authentication for the shared platform identity.

## Endpoints

- `GET/POST /register`: creates a pending account and sends a one-time email verification link.
- `GET /verify-email?token=…`: displays a confirmation form; `POST /verify-email` consumes the single-use token.
- `GET/POST /login`: verifies the password for an active, verified account and regenerates the session ID.
- `POST /logout`: destroys the current session.
- `GET/POST /forgot-password`: sends a generic response and, for an active account, a single-use reset link.
- `GET/POST /reset-password`: consumes a reset token, updates the password hash, and destroys the current session.

All state-changing routes use the CodeIgniter CSRF filter. Passwords are stored with PHP's `PASSWORD_DEFAULT`; reset and verification tokens are generated from cryptographically secure random bytes and only SHA-256 token hashes are persisted. Login attempts are counted by normalised email and a one-way IP digest, with a temporary lock after eight failures in a 15-minute window. HTTP responses avoid revealing whether an email address is registered.

## MFA configuration

Before a user can enrol an authenticator, configure a dedicated 32-byte random key as base64 in the server environment variable `MCC_MFA_ENCRYPTION_KEY`. Generate it on a trusted machine with `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`; transfer it through the hosting provider's secure secret mechanism, never through Git or chat. Keep a protected backup. Losing or rotating this key without re-encrypting stored MFA secrets will prevent affected users from signing in with TOTP. PHP's sodium extension is required. CI uses a disposable test-only key and does not expose a production secret.

## Required deployment configuration

Before enabling these endpoints on a public host:

1. Serve the application exclusively over HTTPS. The repository now supplies a dedicated `Config\\Cookie`, `Config\\Session` and `Config\\Security` configuration: Secure cookies, host-only scope (empty cookie domain), HttpOnly, SameSite=Lax, a dedicated `__Host-mcc_session` cookie name, and session-based CSRF. Verify the actual `Set-Cookie` header and CSRF rejection behaviour on the HTTPS staging host; do not broaden cookie scope to `.mc-carney.com`.
2. Configure a verified sender address and authenticated SMTP transport through environment-backed CodeIgniter email settings. Never commit SMTP credentials.
3. Set a strong, private `encryption.key` and keep application secrets outside the repository.
4. Configure the correct canonical `app.baseURL`; verification and reset links are built from it.
5. Test CSRF enforcement, session cookie flags, email delivery, rate-limit behaviour and reverse-proxy IP handling in staging.
6. Establish operational monitoring and retention/deletion jobs for expired tokens and login-attempt records.

## Deliberate boundaries and follow-up work

- The service creates a platform account only. It does not silently create an organisation or grant memberships; workspace provisioning remains a separate authenticated action.
- Google and Microsoft OIDC sign-in and authenticated account linking are implemented for identities already linked to an active McCarney account. The platform does not yet issue OIDC tokens for other McCarney applications, including the Academy.
- TOTP authenticator MFA is available as an opt-in account control. Once enabled, both password and linked Google/Microsoft sign-ins require a TOTP or one-time recovery code before a platform session is issued. TOTP secrets are encrypted with libsodium secretbox; recovery codes are stored only as SHA-256 hashes and consumed once. TOTP time steps are replay-protected and challenge failures are temporarily locked.
- The session registry now records `mfa_verified` per session. Only a completed TOTP/recovery challenge sets it. Partner-to-client authorisation fails closed unless the exact current session token resolves to an active, unrevoked, unexpired MFA-verified session. Platform administration/support routes and privileged role assignment do not yet exist; they must add their own MFA session gate and enrolment policy before those privileges are introduced.
- Personal and business workspace onboarding and organisation invitation issuance/acceptance are implemented in the workspace lifecycle layer. Invitations are bound to a normalised email address, expire after seven days, are single-use, and cannot grant the organisation-owner role.
- Rate limiting is a database-backed baseline, not a distributed edge/WAF defence. Production should add upstream throttling and review lockout policy to avoid denial-of-service against a targeted account.
- Password reset revokes all registered sessions and increments the account session version. The active-session page also supports individual, other-device and global revocation.
- Registered platform sessions have a 30-day absolute expiry; the CodeIgniter session handler has a separate two-hour inactivity expiry. Review both values against product risk and user experience.
- Email delivery failures are not exposed to the visitor; production needs a monitored mail queue/retry path and a resend-verification flow.
- The auth smoke test uses only disposable CI MySQL data. It does not touch production.

This implementation is a reviewable security foundation, not a claim of production readiness. Production remains blocked until the complete [Security release gate](SECURITY_RELEASE_GATE.md), including real-host cookie/CSRF checks, provider callback tests, tenant-isolation review, operational controls and a staging restore exercise, has been passed.
