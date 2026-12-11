# Platform session management

## What is tracked

Each successful password or linked-provider sign-in creates a random 256-bit session token. The raw token stays in the server-side CodeIgniter session; only its SHA-256 hash is stored in `platform_user_sessions`. The registry records the platform user, authentication method, creation/last-activity/expiry times, and one-way digests of the IP address and user-agent when available.

The platform registry enforces a 30-day absolute session lifetime. The CodeIgniter session handler separately expires after two hours of inactivity. Every authenticated request that calls the shared authentication service validates the token hash, expiry, revocation timestamp, active account status and the user's current `session_version`. A revoked, expired, suspended or version-mismatched session is rejected.

## User controls

- `GET /account/sessions`: list active sessions and identify the current browser.
- `POST /account/sessions/{id}/revoke`: revoke one session belonging to the signed-in user.
- `POST /account/sessions/revoke-others`: revoke every other session while retaining the current one.
- `POST /account/sessions/revoke-all`: revoke every session, increment the account session version and sign out the current browser.

All state-changing routes use session-based CSRF protection. The platform cookie is named `__Host-mcc_session`, uses an empty cookie domain (host-only), Secure, HttpOnly and SameSite=Lax settings. Never broaden its scope to `.mc-carney.com`; sibling applications must not share PHP session cookies. Session IDs and token hashes are never shown to the user.

## Automatic revocation

- Password reset revokes all active sessions and increments `session_version`.
- Unlinking a federated identity revokes all active sessions and increments `session_version`; the user must authenticate again.
- Account suspension/deletion prevents session validation through the active-account check.
- Normal logout revokes the current registry record before destroying the browser session.

## Operational notes

The session registry stores only one-way hashes for IP and user-agent values; it does not display precise device or location information. Expired/revoked records need a scheduled retention cleanup. The 30-day absolute expiry is a baseline and should be reviewed against the final product risk profile.

This feature does not replace verified HTTPS, private encryption keys, reverse-proxy-aware edge rate limiting, MFA/passkeys policy, real-provider OIDC tests or tenant-isolation review. Verify the actual `Set-Cookie` header and session-based CSRF behaviour on the staging host. See [Security release gate](SECURITY_RELEASE_GATE.md). CI tests use a disposable MySQL database and do not touch production.
