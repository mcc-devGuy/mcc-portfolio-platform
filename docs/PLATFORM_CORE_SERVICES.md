# Platform core services — first implementation

This increment introduces reusable CodeIgniter services for the first application-level tenancy controls. It deliberately does not expose customer-facing registration, login, invitations, or partner APIs yet.

## Included

- `TenantContext`: immutable pair of authenticated platform user ID and selected organisation ID.
- `OrganisationProvisioningService`: transactionally creates personal or business workspaces, an active owner membership, and the seeded organisation-owner role. Country, locale, and primary currency are resolved from reference tables.
- `AuthorisationService`: resolves an active tenant context, checks organisation and product-role permissions, and checks explicit partner grants with validity windows and product allow-lists.
- `PlatformAccessDenied`: a dedicated exception for denied tenant or partner access.

## Mandatory integration rules

1. Obtain the user ID from the authenticated server-side principal. Never accept a user ID from a form, query parameter, route segment, or request body as proof of identity.
2. Resolve the organisation context through `resolveTenantContext()` for every request that selects a workspace. A user may belong to multiple organisations; do not silently select one based on client input.
3. Call `assertPermission()` before each protected operation. Pass the product ID for product-scoped permissions.
4. Partner access is not ordinary membership in the client organisation. Call `assertClientAccess()` with the partner user's own organisation and the client organisation. Product access requires a matching `partner_grant_products` row.
5. Apply tenant predicates to every read and write query, even after authorisation. Authorisation is not a substitute for scoping the data query itself.
6. Do not treat a successful permission check as proof that a product is commercially entitled or activated. Entitlements and product lifecycle checks remain separate.
7. Do not log passwords, reset tokens, session tokens, payment credentials, or raw evidence content.

## Example

```php
$db = db_connect();
$authorisation = new \\App\\Libraries\\Platform\\AuthorisationService($db);

// $authenticatedUserId must come from the verified authentication session.
$context = $authorisation->resolveTenantContext($authenticatedUserId, $selectedOrganisationId);
$authorisation->assertPermission($context, 'assessment.create', $productId);

// Still scope the data query by the authorised organisation ID.
$assessments = $db->table('assessments')
    ->where('organisation_id', $context->organisationId)
    ->where('product_id', $productId)
    ->get();
```

## Current limitations

- Authentication/session issuance, email verification, password reset delivery, external identity login, invitation acceptance, and account recovery are not implemented here.
- No controller or public route trusts client-supplied identity or organisation IDs.
- The services are not a complete security boundary until they are wired into authenticated controllers and tested through HTTP-level authorisation tests.
- Database foreign keys provide additional same-tenant integrity, but MySQL does not automatically apply row-level security to arbitrary queries.
- Partner access-level semantics are currently ordered as read, write, admin. The application must keep its grant-creation workflow aligned with this contract.
- Product status and commercial entitlement checks are separate concerns and must be enforced by the relevant product entry point.

This is an application foundation, not a production-ready authentication system.
