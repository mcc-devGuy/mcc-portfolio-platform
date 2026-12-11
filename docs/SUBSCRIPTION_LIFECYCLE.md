# Subscription lifecycle management

## Scope and trust boundary

`SubscriptionLifecycleService` applies lifecycle events supplied by a trusted server-side billing or reconciliation workflow. It does not create checkout sessions, contact a payment provider, capture payment credentials, or mark transactions as paid.

A billing period can be recorded only when:
- the subscription belongs to the exact supplied organisation;
- the payment transaction belongs to that same organisation and subscription;
- the transaction status is `succeeded` and its currency matches the subscription;
- the subscription is pending, active or past due, and is not scheduled to cancel;
- the subscription has at least one product item; and
- the new period does not overlap the current period.

## Period grants

Each paid period is stored in `subscription_periods`, uniquely identified by organisation, subscription and period start. The successful payment can fund only one period. Each product fixed in `subscription_items` receives an entitlement with source type `subscription_period` and source ID equal to the period ledger ID. The entitlement starts and ends at the exact paid-period boundaries. Replaying the same event key is a no-op; database uniqueness also protects against duplicate period/payment issuance.

Subscription product composition is taken from `subscription_items`, not re-expanded from a bundle's current membership. This preserves the product set attached to the subscription.

## Cancellation and expiry

- Scheduled cancellation sets `cancel_at_period_end`; it does not prematurely revoke access. A scheduled cancellation blocks another billing period from being added.
- Immediate cancellation changes the subscription to `cancelled`, records its effective time and revokes only entitlements sourced from that subscription's period ledger. Other entitlement sources remain untouched.
- Expiry is allowed only when the current paid period has ended. It changes the subscription to `expired`, closes active period records and revokes that subscription's period entitlements.
- No grace period, automatic retry policy, proration, refunds, chargebacks, tax recalculation or provider webhook verification is assumed. Those require separately specified rules.

## Audit and tenant boundaries

Every accepted lifecycle transition writes a uniquely keyed row to `subscription_lifecycle_events` in the same transaction as the state change. Event keys are unique within an organisation. All subscription, payment, period and entitlement operations are scoped to the exact organisation; a cross-organisation reference is rejected. The event history is append-only through this service's application interface.

## Operational boundary

This implementation is a domain service and integration test foundation. It is not connected to a payment provider, is not invoked by public routes, and does not activate billing. No production migration or deployment is included. A trusted orchestration layer must validate provider signatures and event authenticity before calling these methods.
