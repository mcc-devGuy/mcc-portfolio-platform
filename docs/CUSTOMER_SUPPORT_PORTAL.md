# Customer support portal

## Scope

The authenticated customer portal is available at `/account/support`. It allows a signed-in customer to submit a support request and review the status and original description of requests they personally submitted.

The portal deliberately does not implement customer/staff messaging, file attachments, internal-note visibility, account impersonation, password resets or access to assessment answers, evidence, reports, payment data or other tenant content. Staff-only case handling remains in the separately protected `/support/console`.

## Customer access rules

- Every request is protected by the central `platformAuth` filter through the `account/*` route namespace.
- State-changing submissions require CSRF.
- The service requires an active membership in the selected active workspace.
- A customer can list and retrieve only service requests where `requested_by_user_id` is the authenticated user and the organisation remains one of their active workspaces.
- Request detail uses the same ownership and workspace predicates as the list. An identifier belonging to another user returns not found.
- The service accepts only `general`, `product_support`, `billing` and `account` request types. Descriptions must contain 10–5,000 characters.
- A basic application limit of five requests per user per rolling hour is applied. Production release still requires upstream rate limiting/WAF protection and monitoring.
- Creation and audit metadata are written in one transaction. The audit event records the request type, not the description.
- Customer pages return request status and the original customer-submitted description only. They never query or serialize `support_case_internal_notes`.

## Localisation and usability

The portal provides English and German copy, uses the current application locale, escapes customer content on output, and supports workspace selection for users with more than one active membership.

## Operational boundary

This is an application-layer increment. It does not add a database migration, activate payment or email notifications, or deploy to production. Customers can see status changes made by support staff, but the portal does not yet notify customers when a status changes or provide a staff reply channel. Those capabilities require a separately designed, audited customer-message model and notification preferences.
