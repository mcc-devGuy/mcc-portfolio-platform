# Customer-visible support conversations

## Scope

This increment adds append-only, plain-text customer-visible messages to existing service requests. Customers use the conversation panel on `/account/support?request={id}`; authorised support staff use the customer-conversation panel in `/support/console`.

## Data separation

- Customer-visible messages are stored in `support_case_messages`.
- Staff-only observations remain in `support_case_internal_notes`.
- Neither API joins, serializes or aliases the other table.
- The message table stores author ID, explicit author type (`customer` or `support`), body and timestamp.
- A composite foreign key binds every message's service request and organisation to the same parent request. Author IDs reference platform users.
- Messages are append-only in the application; there are no edit or delete endpoints.

## Authorisation

- Customer reads and writes require the authenticated requester ID plus an active membership in the request's active workspace.
- A customer cannot view or reply to another user's request, even with a guessed request ID.
- Support reads require `support.cases.view`; support replies require `support.cases.manage`.
- The existing `support_viewer` can read the conversation but cannot reply.
- Staff-only notes remain protected by their existing endpoints and are never included in customer conversation responses.
- All message submissions require CSRF protection.
- Message bodies are plain text and escaped in the customer template; the support console renders them with DOM text nodes, never HTML.

## Workflow and audit

- Messages are limited to 4,000 characters; customer messages are subject to an application limit of 20 per user per rolling hour.
- Closed requests cannot receive new messages.
- A customer reply reopens a `new`, `pending_customer` or `resolved` request to `open`.
- A support reply moves a `new`, `open` or `resolved` request to `pending_customer`.
- Message creation and the metadata-only audit event are committed in one transaction. Audit metadata records message ID and character count, never message body.

## Deliberate exclusions

This increment does not send email or push notifications, add notification preferences, allow file attachments, expose internal notes, or provide live chat. Notification delivery and preferences should be a separate increment with verified delivery-provider configuration, consent/preference controls, retry/idempotency and privacy-safe message previews. No provider or notification channel is assumed to be configured.

## Release boundary

The migration is tested in CI only. No production migration, production deployment, customer data change or FTPS staging upload is included.
