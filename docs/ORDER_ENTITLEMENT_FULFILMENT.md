# Paid-order entitlement fulfilment

## Scope

`OrderEntitlementFulfilmentService` converts an already-confirmed, one-time order into effective rows in `customer_entitlements`. It is a fulfilment component, not a checkout or payment processor.

The service requires:
- the order to exist under the exact supplied organisation;
- `customer_orders.status = paid`;
- at least one payment transaction for that same organisation and order with `status = succeeded`; and
- at least one order item.

The service does not create or update orders, payment transactions, invoices, tax values or payment-provider state. A trusted payment/reconciliation workflow must set the paid/succeeded records before calling fulfilment.

## One-time items

- A direct product order item grants that product.
- A plan-backed item must reference an active plan belonging to the same product. Subscription-billing plans are not fulfilled by this service.
- If a plan price snapshot is present, it must belong to the selected plan, be active, be valid at fulfilment time and use the `one_time` interval.
- A bundle item must reference its bundle price snapshot and an order-time-valid `one_time` interval.
- Bundle products are read from `order_items.entitlement_snapshot_json`, an immutable list that the checkout workflow must capture when the order is placed. Fulfilment deliberately does not expand the bundle's current membership, because its contents may have changed since purchase.
- Plan-backed items retain the exact plan price ID. The service validates that the price belongs to the plan and was valid at order placement; subscription-interval prices are left to subscription fulfilment.
- A granted entitlement inherits the order's user scope: an order associated with a user creates a user-scoped entitlement; an organisation order creates an organisation-scoped entitlement.

Subscription fulfilment and renewal are deliberately separate work. An item skipped because it is subscription-based does not receive access from this service.

## Idempotency and transaction safety

A unique index on `(organisation_id, source_type, source_id, product_id)` prevents duplicate grants from the same order item. The source type is `order_item`; the source ID is the order item ID. The product ID differentiates products expanded from a bundle.

Fulfilment locks the order, payment record and order items, performs all ledger writes in one database transaction, and uses `INSERT IGNORE` against the unique key so concurrent retries cannot issue duplicate rows. A replay returns counts for newly issued and already issued grants.

The unique index allows NULL source IDs so existing manually provisioned/freemium grants remain supported. A new nullable `order_items.entitlement_snapshot_json` column stores the purchased product composition for bundle order items.

## Reversals and subscriptions

This first fulfilment step does not automatically revoke entitlements after refunds, chargebacks, cancellations or disputes. Nor does it issue subscription-period grants. Those lifecycle paths require a separate reconciliation design with explicit status transitions, audit history and rules for overlapping entitlement sources. Until then, a refund or subscription status change must not be assumed to have been reconciled merely because the source record changed.

## Safety boundary

- Every source lookup and entitlement write is scoped to the same organisation.
- No client-supplied organisation identifier is treated as proof of membership.
- Payment provider integrations remain inactive.
- No production migration or deployment is part of this change.
