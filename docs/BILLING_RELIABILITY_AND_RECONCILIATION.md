# Billing reliability and reconciliation

## Scope and trust boundary

This change adds billing reliability primitives, not an activated payment integration. There are no public webhook routes, checkout routes, provider SDKs, payment credentials, or live payment-provider configuration.

A provider-specific adapter must:
1. Read the raw provider request without altering the signed bytes.
2. Verify the provider signature, timestamp/replay rules and account/environment identity using provider-specific official rules.
3. Resolve the provider event to the correct internal tenant and payment transaction.
4. Call `registerVerifiedEvent()` only after successful verification.
5. Process the normalised event idempotently and mark the inbox item processed or failed.

The generic service does not verify signatures. Its `signature_verified_at` argument is an attestation from trusted server-side code, not a cryptographic proof. Never expose this service directly to an unauthenticated route or accept the verification timestamp from a browser. Raw webhook payloads and payment credentials are not stored; only a SHA-256 digest and normalised references are retained.

Provider event IDs are unique per provider. Replaying the same ID with changed event type, payload digest or tenant/payment references is rejected. Processing status and failure attempts remain visible for operational recovery. Workers claim items with a bounded lease and an unguessable per-claim token; only one worker can claim an unexpired item, completion/failure must present the current token, and an abandoned processing item can be reclaimed after its lease expires.

## Renewal failure and grace

A renewal failure is accepted only when the payment transaction is already recorded as `failed` and belongs to the exact organisation and subscription. The subscription moves to `past_due`; a tenant-scoped billing state records failure count, configured grace days, grace deadline and an optional next retry timestamp.

Grace is explicit and bounded to 0–90 days. The current paid-period entitlements are extended only to the calculated grace deadline. `expireGraceIfDue()` revokes those period-sourced entitlements and expires the subscription once the deadline is reached. The service records the next retry timestamp but does not execute retries, schedule jobs or contact a provider. Retry policy, communications and collection orchestration remain separate work.

A grace period is a commercial policy choice, not a legal or payment-network default. Configure it deliberately per product/plan and tenant policy.

## Refunds and chargebacks

Verified refunds and chargebacks are recorded in an immutable adjustment ledger with provider adjustment identity, amount, currency and effective time. Cumulative adjustments cannot exceed the captured payment amount. Partial adjustments are retained but do not revoke all access. When the cumulative adjustment fully reverses the payment, the payment status is updated and only entitlements sourced from that payment are revoked:
- subscription payment: only the matching paid-period entitlements;
- one-off order payment: only entitlements issued from that order's item rows.

No unrelated freemium, manual, bundle, or other subscription entitlements are touched. This foundation does not calculate tax, issue credit notes, determine consumer statutory withdrawal rights, or decide accounting treatment. Those require separate jurisdiction-aware rules.

## Reconciliation

`reconcileSubscription()` compares period records with payment status and expected subscription product entitlements. Findings are stored as tenant-scoped, deduplicated operational issues for review. It does not silently manufacture missing entitlements, change payment states, or erase ledger history. Operational tooling must review and resolve issues through an explicitly authorised workflow.

## Tenant and data controls

All state-changing subscription operations lock and scope the subscription by both ID and organisation. Payment adjustments validate the payment's organisation and currency. Composite foreign keys enforce that provider-event, adjustment and reconciliation payment references belong to the same organisation recorded on the ledger row. Adjustment amounts use the transaction currency and fixed-precision decimal representation.

No PAN, CVV, bank credentials, access tokens, raw webhook bodies or unnecessary personal data are stored. Provider payload digests support replay/integrity diagnostics without retaining payload contents.

## Explicit exclusions

- No live provider integration or signature-verification implementation.
- No public webhook or billing endpoints.
- No automatic retry worker, scheduler, dunning email or grace-period default.
- No proration, tax recalculation, credit-note generation or chargeback evidence workflow.
- No production migration or deployment.

All migration and integration coverage runs in CI against MySQL. Production remains unchanged until separately reviewed and explicitly authorised.
