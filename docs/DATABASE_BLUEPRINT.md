# Platform Database Foundation

**Status:** Initial implementation on the feature/platform-database-foundation branch.  
**Database target:** MySQL/MariaDB with InnoDB and utf8mb4.  
**Application:** CodeIgniter 4.7.x, modular monolith.  
**Production status:** Not deployed. Migrations have not been run against the production database.

## 1. Purpose and design decisions

The database is designed for one McCarney-operated digital ecosystem with independently managed products and shared platform services. It supports B2C individuals, B2B organisations and professional partners.

The first release is Germany-focused, with German (de) and English (en) enabled. Reference data is structured for EU expansion and future locales and currencies. Language, currency and legal jurisdiction are independent dimensions.

The platform uses one shared database and strict tenant boundaries. An individual customer receives a personal organisation/workspace and is a member of it. This means personal and company data follow the same organisation-scoped access model.

The application is a modular monolith. Product modules own their product-specific workflows and rules; shared services provide identity, access control, billing, assessment, regulatory sources, reporting, learning, audit and retention.

## 2. Logical architecture

    McCarney Digital Ecosystem
    |
    +-- Identity and access
    |   +-- Users and authentication identity
    |   +-- Organisations and memberships
    |   +-- Organisation roles and permissions
    |   +-- Product-specific roles
    |   +-- Partner/client relationships and scoped grants
    |
    +-- Product portfolio
    |   +-- Product registry, versions, features and translations
    |   +-- Product-specific assessment templates
    |   +-- Product-specific obligations and rules
    |
    +-- Commercial services
    |   +-- Plans, price versions and bundles
    |   +-- Orders, subscriptions and payments
    |   +-- Entitlements and invoice snapshots
    |
    +-- Shared intelligence
    |   +-- Assessments, answers, results and evidence metadata
    |   +-- Regulatory sources, rules and obligations
    |   +-- Jurisdiction and effective-date references
    |
    +-- Learning and professional services
    |   +-- Courses, translations, enrolments and progress
    |   +-- Service requests and consulting engagements
    |
    +-- Governance
        +-- Consent, audit events and notifications
        +-- Retention policies and deletion requests
        +-- Country, currency, exchange-rate and locale references

## 3. Migration sequence

Migrations are additive and ordered by timestamp:

1. 20261211000100_CreatePlatformFoundation.php
   - Countries, currencies, country-currency validity, exchange rates, locales and jurisdictions.
   - Users, federated login identities, password-reset token hashes, organisations, memberships, invitations, roles and permissions.
   - Partner/client relationships and access grants.
   - Product registry, product versions, translations and features.

2. 20261211000200_CreateCommercialFoundation.php
   - Product plans and translated plan descriptions.
   - Versioned plan and bundle prices.
   - Bundles and translated bundle descriptions.
   - Billing profiles, subscriptions, orders, line items and payment transactions.
   - Customer entitlements and invoice records.

3. 20261211000300_CreateAssessmentLearningAndGovernance.php
   - Regulatory sources, versioned rules, translations and product obligations.
   - Assessment templates, versions, assessments, answers, results and evidence metadata.
   - Product-level membership roles and partner grant-to-product scopes.
   - Courses, translations, product/course relationships, enrolments and progress.
   - Service requests and engagements.
   - Consent, audit, notifications, retention policies and deletion requests.

4. 20261211000400_CreatePlatformAuthentication.php
   - Email-verification token records and login-attempt throttling.

5. 20261211000500_EnsureOrganisationInvitations.php
   - Reconciles the organisation invitation table if it is absent from an installation where the foundation migration was already recorded. This is non-destructive on rollback.

The reference seeder is PlatformReferenceSeeder. It inserts German and English locales, EU country and currency reference data, Germany and EU jurisdiction records, the initial product catalogue and baseline role/permission definitions. Product entries are seeded as planned; seeding does not publish or activate a product.

## 4. Tenant isolation rules

### 4.1 Ownership

- Every individual customer receives a personal organisation.
- Company employees are represented by organisation_memberships; organisation_invitations supports controlled employee onboarding.
- user_auth_identities supports linking external identity providers to the same platform user; provider secrets are not stored in this table.
- A user may belong to multiple organisations.
- Organisation-owned records carry a non-null organisation_id.
- Where a child record belongs to a parent record, composite foreign keys include the organisation identifier where applicable.
- User-specific operations within an organisation must verify that the user has an active membership in that same organisation.

### 4.2 Authorisation

- access_roles and access_permissions define reusable roles and permissions.
- membership_roles assigns organisation-level roles.
- membership_product_roles assigns product-level roles.
- Partner access starts with an approved partner_client_relationships record.
- partner_access_grants records the granted scope, access level, start, expiry and revocation.
- partner_grant_products narrows a grant to explicit products.
- Every partner request must validate the relationship status, client organisation, product scope, grant expiry/revocation and the acting user's partner membership.
- A partner account never implies access to all client organisations.

**Important:** MySQL does not provide automatic row-level security for this design. Application queries must always scope tenant-owned data by the authenticated organisation, and partner queries must additionally validate the explicit client grant. These checks belong in shared authorisation/services and tenant-scoped data access methods; hiding a UI element is not an access control.

### 4.3 Service-layer invariants

The application must reject writes that violate these invariants:

- Exactly one customer workspace owns each billing profile, order, subscription or entitlement. In this design the organisation is mandatory; the optional user identifies a member/contact within that organisation.
- Any optional user attached to an organisation-owned commercial record must be a member of that organisation.
- A partner and client cannot be the same organisation.
- A partner grant cannot exceed the approved relationship or the permissions granted by the client.
- A grant must be active and within its validity period.
- A subscription/order currency must match its recorded amount currency.
- Product, plan, bundle and price references on an order line must be mutually consistent.
- An assessment's template version must belong to the selected product.
- A service request linked to an assessment must belong to the same organisation.
- An enrolment must be for a user who is a member of the owning organisation.

## 5. Commercial and financial integrity

- Product and bundle prices are effective-dated records; do not overwrite a price that has already been used.
- Orders, order items, payment transactions and invoices retain the transaction currency.
- Monetary amounts use fixed-precision DECIMAL, not floating-point types.
- Order lines retain the applied tax rate, category, jurisdiction and tax amount.
- Invoice records retain billing and tax snapshots so later changes to customer profiles do not rewrite historical invoices.
- Payment provider references and idempotency keys are stored; card PAN, CVV and other raw payment credentials must never be stored.
- customer_entitlements is the access-grant ledger consumed by product authorisation.
- The schema supports one-off purchases, subscriptions, freemium entitlements and bundles. Payment provider integration and actual tax calculation are separate implementation decisions and are not activated by this schema.

## 6. Regulatory content governance

Regulatory rules are global reference content, not customer-owned records. Each rule has a jurisdiction, source, version, category, effective dates, review date and reviewer. German and English descriptions are stored separately.

An assessment must preserve the template version and jurisdiction used. Its result is a versioned snapshot, not a live calculation that silently changes when a rule is edited later.

The database supports traceability; it does not make regulatory content legally authoritative. Each rule and translation requires source verification and qualified review. Product outputs must distinguish binding requirements from guidance and assumptions and must not guarantee legal compliance.

## 7. Data protection and operational safeguards

- Collect only information needed for a defined product purpose.
- Evidence tables store file metadata and a storage key, not file bytes. Evidence files must be stored outside the public web root with organisation-scoped access checks.
- Define and review retention policies before collecting customer evidence.
- Audit events should avoid secrets and unnecessary personal data. IP addresses should not be stored in plain form; the schema provides a hash field.
- Deletion requests must be assessed against applicable legal retention duties before deletion is performed.
- Consent records preserve the policy version and grant/withdrawal timestamps.
- Reports and invoices must be access-controlled and stored outside the public directory.
- Backups, restore testing, log rotation and storage quotas are operational requirements before launch.

## 8. Localisation and geography

- Locale codes use language tags (de, en initially); product, plan, bundle, regulatory and course text uses translation tables.
- Country, currency and jurisdiction are separate references.
- ref_country_currencies records effective-dated primary currency assignments.
- ref_exchange_rates stores sourced, effective-dated rates; it is not populated with invented rates.
- EUR is the initial operating currency. EU member states that do not use EUR retain their local currency reference.
- The seed data is a current EU reference snapshot beginning 2026-01-01. It is not a full historical currency database or a tax engine. Before production use, review the reference list and load authoritative historical/effective-date data as required.

## 9. Product catalogue

The seeder registers the 17 planned portfolio products, all initially inactive/planned:

- FristenPilot
- E-Rechnung readiness
- NIS2 readiness
- EU AI Act Article 50
- BFSG
- GoBD readiness
- Supply-chain due diligence (LkSG)
- Whistleblowing readiness
- eIDAS 2.0 / EUDI
- Rental-cost checker
- Salary and benefits simulator
- Bureaucracy navigator
- Qualification navigator
- Car-cost calculator
- Caregiver planner
- Energy and renovation calculator
- HR GDPR toolkit

This catalogue does not prescribe release order. Product activation requires a reviewed scope, user journey, privacy review, sources/rules, tests, support process and a validated commercial case.

## 10. Validation and rollout

1. Run the GitHub Actions build and syntax checks for every migration and seeder.
2. The CI workflow applies all five migrations and the reference seeder against a disposable MySQL 8.4 service, then runs a tenant-isolation smoke test. This verifies DDL execution and selected cross-tenant constraints; it is not a substitute for full application-level authorisation tests.
3. Review the generated schema and indexes, especially composite tenant foreign keys.
4. Run migrations and seeder only in a disposable development/staging database first.
5. Verify tenant-isolation tests with at least two unrelated organisations and one partner with a limited client grant.
6. Verify rollback only in disposable environments. down() methods drop tables and must not be used as a casual production rollback.
7. Take a verified backup and document a recovery plan before any production migration.
8. Deploy only after explicit production approval.

No production migration, seed operation, customer account creation, payment integration or FTPS deployment is authorised by this blueprint.
