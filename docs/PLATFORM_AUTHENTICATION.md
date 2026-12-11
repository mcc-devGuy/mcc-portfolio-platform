# Platform authentication — initial implementation

This increment adds first-party account registration and session authentication for the shared platform identity.

## Endpoints

- `GET/POST /register`: creates a pending account and sends a one-time email verification link.
- `GET /verify-email?token=…`: consumes a single-use verification token.
- `GET/POST /login`: verifies the password for an active, verified account and regenerates the session ID.
- `POST /logout`: destroys the current session.
- `GET/POST /forgot-password`: sends a generic response and, for an active account, a single-use reset link.
- `GET/POST /reset-password`: consumes a reset token, updates the password hash, and destroys the current session.

All state-changing routes use the CodeIgniter CSRF filter. Passwords are stored with PHP's `PASSWORD_DEFAULT`; reset and verification tokens are generated from cryptographically secure random bytes and only SHA-256 token hashes are persisted. Login attempts are counted by normalised email and a one-way IP digest, with a temporary lock after eight failures in a 15-minute window. HTTP responses avoid revealing whether an email address is registered.

## Required deployment configuration

Before enabling these endpoints on a public host:

1. Serve the application exclusively over HTTPS and configure the session cookie as Secure, HttpOnly and SameSite=Lax in the deployed CodeIgniter configuration.
2. Configure a verified sender address and authenticated SMTP transport through environment-backed CodeIgniter email settings. Never commit SMTP credentials.
3. Set a strong, private `encryption.key` and keep application secrets outside the repository.
4. Configure the correct canonical `app.baseURL`; verification and reset links are built from it.
5. Test CSRF enforcement, session cookie flags, email delivery, rate-limit behaviour and reverse-proxy IP handling in staging.
6. Establish operational monitoring and retention/deletion jobs for expired tokens and login-attempt records.

## Deliberate boundaries and follow-up work

- The service creates a platform account only. It does not silently create an organisation or grant memberships; workspace provisioning remains a separate authenticated action.
- Social login, MFA, passkeys, trusted-device handling and account linking are not exposed yet.
- Personal and business workspace onboarding and organisation invitation issuance/acceptance are implemented in the workspace lifecycle layer. Invitations are bound to a normalised email address, expire after seven days, are single-use, and cannot grant the organisation-owner role.
- Rate limiting is a database-backed baseline, not a distributed edge/WAF defence. Production should add upstream throttling and review lockout policy to avoid denial-of-service against a targeted account.
- Password reset revokes all registered sessions and increments the account session version. The active-session page also supports individual, other-device and global revocation.
- Email delivery failures are not exposed to the visitor; production needs a monitored mail queue/retry path and a resend-verification flow.
- The auth smoke test uses only disposable CI MySQL data. It does not touch production.

This implementation is a reviewable security foundation, not a claim of production readiness. Complete staging security review and the follow-up controls above before customer launch.
