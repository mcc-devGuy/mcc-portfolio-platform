# Product access and entitlements

## Purpose

`ProductEntitlementService` is the central read-side decision point for access to released products and their active features. It combines three separate questions:

1. Is the product released and is the requested feature active?
2. Does the authenticated user have the relevant product permission in the selected organisation?
3. Does that organisation (or the specific user within it) have an active entitlement for the product or feature?

An entitlement is not an identity, membership or permission. Passing one check never bypasses the others.

## Customer access

Use `canAccess(TenantContext, productKey, featureKey?)` for a boolean decision, or `assertAccess(...)` when the caller must stop on denial.

- `TenantContext` must be created from the authenticated user and a server-side active membership lookup. Never construct it from request parameters alone.
- The service revalidates membership and the `product.access` permission for the selected organisation.
- Products must have `products.status = active`; planned or otherwise inactive products are unavailable even if a stale entitlement exists.
- A requested feature must belong to that product and have `product_features.is_active = 1`.
- Entitlements must match the organisation and product, have `status = active`, have started, and not have expired.
- An organisation-level entitlement (`user_id IS NULL`) applies to authorised members of that organisation. A user-level entitlement applies only to that member.
- A product-level entitlement (`feature_id IS NULL`) covers the product's active features. A feature-specific entitlement covers only that feature. A product listing may be visible where any current entitlement exists, but feature operations must request the exact feature key.

## Partner access

Use `canPartnerAccess(...)` or `assertPartnerAccess(...)` only when acting as a partner on behalf of a client.

The service requires all of the following:

- an active partner employee membership and partner-scoped role permission;
- the exact current session to be MFA-verified and not revoked or expired;
- an active partner/client relationship within its validity period;
- a live, unrevoked grant with sufficient read access;
- an explicit `partner_grant_products` row for the requested product; and
- a current organisation-level entitlement held by the client.

Personal/user-level client entitlements are deliberately never shared with partner employees. An organisation relationship alone, or a grant for another product/client, is insufficient.

## Entitlement ledger and commercial sources

`customer_entitlements` is the effective access ledger consumed by this service. It can represent grants originating from `freemium`, `purchase`, `subscription`, `bundle` or a reviewed administrative source. The service does not infer access from an order, invoice, payment transaction, plan, bundle or subscription row directly.

The process that issues or revokes ledger rows must be a separate, authorised workflow. It must:
- verify the commercial source and its organisation/product/plan relationships;
- use idempotent processing so retries cannot create duplicate effective grants;
- set the effective start/end dates and status;
- revoke or expire grants when the source no longer permits access; and
- record an auditable reason and source reference.

This PR does not issue entitlements, activate freemium plans, process payments, calculate tax, or enable subscriptions. Payment-provider integration remains inactive. Until an authorised grant-issuance workflow exists, the service is a safe access evaluator over explicitly provisioned ledger rows.

## Operational rules

- Every tenant-owned entitlement lookup is scoped by `organisation_id`.
- Never accept an organisation ID from the browser as proof of membership.
- Never let a partner's own organisation entitlement stand in for the client's entitlement.
- Do not use UI visibility as an access control; call the service at the protected operation boundary.
- Keep course enrolment and Academy access decisions separate. A product entitlement does not automatically enrol a learner or grant access to the existing Digital Assurance Academy.
- Add a dedicated integration/smoke test whenever a new product module calls this service.
