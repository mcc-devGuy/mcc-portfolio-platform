# Google and Microsoft identity linking

## Scope

This increment adds authenticated account-linking flows for Google OpenID Connect and Microsoft Entra ID. It does not create new McCarney accounts, sign users in, merge accounts, or grant workspace memberships. The user must already be signed in to the McCarney account being linked.

## Provider configuration

Configure values only in the server environment (or the hosting provider's secret manager):

| Variable | Purpose |
|---|---|
| `MCC_OIDC_GOOGLE_CLIENT_ID` | Google OAuth client ID |
| `MCC_OIDC_GOOGLE_CLIENT_SECRET` | Google OAuth client secret |
| `MCC_OIDC_MICROSOFT_TENANT_ID` | Exact Entra tenant GUID |
| `MCC_OIDC_MICROSOFT_CLIENT_ID` | Entra application client ID |
| `MCC_OIDC_MICROSOFT_CLIENT_SECRET` | Entra client secret |

The redirect URIs registered with each provider must exactly match the configured canonical `app.baseURL`. Both account linking and external sign-in use separate callback paths, so register both:

| Provider | Account linking | External sign-in |
|---|---|---|
| Google | `/account/identities/google/callback` | `/auth/external/google/callback` |
| Microsoft | `/account/identities/microsoft/callback` | `/auth/external/microsoft/callback` |

For the proposed canonical platform host, these become full HTTPS URLs under `https://apps.mc-carney.com`. Verify `app.baseURL` and the routes in the deployed release before registering them.

Use HTTPS and the canonical production hostname. Do not commit credentials to Git, put them in the database, or expose them to browser JavaScript. Keep the Entra application single-tenant unless a separately reviewed multi-tenant issuer policy is implemented.

## Security controls

- Authorization Code flow with PKCE S256.
- Cryptographically random state and nonce; database stores only hashes of the challenge values.
- The raw state, nonce and PKCE verifier are held in the initiating authenticated session and consumed on callback.
- CSRF-protected POST to initiate a link and CSRF-protected POST to unlink.
- Exact provider allow-list, HTTPS endpoint enforcement, provider-specific trusted host allow-lists, no HTTP redirects when retrieving discovery, token or JWKS documents.
- Pinned expected issuer, audience and authorised-party validation.
- RS256-only ID token signature validation against provider JWKS; expiry/not-before are checked by the JWT library, and issued-at, nonce and subject are checked by the adapter.
- Provider email is stored only when the provider explicitly marks it verified. An unverified or absent email is discarded; it is never used to identify or merge McCarney accounts.
- Access tokens, refresh tokens and ID tokens are not stored.

The adapter uses the `firebase/php-jwt` library. CI installs the dependency into the generated CodeIgniter application before packaging.

## Operational rollout

1. Register each provider application and exact HTTPS callback URI.
2. Store credentials in the production secret/environment configuration.
3. Test in a dedicated staging tenant with test accounts.
4. Verify provider consent, cancellation, wrong-state, wrong-nonce, expired-token, invalid-signature, duplicate-identity and unlink-protection behaviour.
5. Enable only the providers whose configuration and callback tests have been reviewed.

This feature is account linking only. A separate sign-in flow, account recovery policy, session revocation, MFA/passkeys and production security review remain future work. Do not enable provider credentials in production until staging verification and session-cookie hardening are complete.
