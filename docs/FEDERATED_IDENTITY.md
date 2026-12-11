# Federated identity and account linking

## Scope of this increment

This increment establishes provider-neutral account-linking persistence and lifecycle rules. It does **not** yet enable Google, Microsoft Entra ID, Apple, or another live identity provider. No external provider is trusted until a dedicated OpenID Connect (OIDC) adapter is configured and independently tested.

## Security model

- Every link begins from an already authenticated, active McCarney account.
- The link challenge is bound to the McCarney user ID and provider key, expires after ten minutes, and is single-use.
- Random state and nonce values are 256-bit values; only SHA-256 hashes are persisted.
- The OIDC adapter must validate token signature against trusted provider keys, exact issuer, client audience (and authorised party where applicable), expiry, issued-at policy, nonce, and provider-specific requirements before calling `completeLink()`.
- Callback handling must also bind the challenge to the same browser session that initiated it. A state value alone is not sufficient.
- A provider email address is metadata only. Matching email addresses never merge accounts or transfer ownership.
- Provider subject identifiers are the stable identity key; they are unique per provider.
- One platform user may link at most one identity per provider.
- Unlinking is blocked if it would leave a passwordless user without any authentication method.
- Raw access tokens, refresh tokens, ID tokens and client secrets are not stored by this increment.

## Integration contract

A future provider adapter must:
1. Use Authorization Code flow with PKCE (S256).
2. Use exact registered redirect URIs and HTTPS outside local development.
3. Generate a fresh state and nonce through `FederatedIdentityService::createLinkChallenge()`.
4. Bind the challenge to the initiating authenticated session.
5. Exchange the code server-side and validate the returned ID token cryptographically.
6. Call `completeLink()` only with validated issuer-scoped provider subject, provider email, verified-email claim, state and nonce.
7. Never accept provider, subject, email, or verification flags directly from browser form fields.
8. Avoid automatic account creation or account merging based on email.

## Rollout

No provider is enabled by default. Configure and review one provider at a time, beginning with a test tenant. Before production enablement, add callback integration tests for invalid signature, issuer, audience, nonce, state replay, expired token, duplicate subject, wrong-session callback, and unlinking the final authentication method.
