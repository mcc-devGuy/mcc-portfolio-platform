# Platform Architecture

## 1. Domain and application architecture

Use one McCarney brand with distinct application and security boundaries:

- `mc-carney.com`: canonical public corporate website, consulting services, product marketing, public resources and legal/company information. `www.mc-carney.com` should redirect to the canonical root host.
- `apps.mc-carney.com`: the new portfolio platform, its CI4 application, dedicated database, platform identity, customer workspaces, product tools, purchases and platform-native learning services.
- `academy.mc-carney.com`: the preferred candidate hostname for the existing Digital Assurance Academy, subject to DNS, certificate, hosting and current-URL verification. This is a planned domain alignment, not confirmation that the hostname is already live.

The corporate website, portfolio platform and Academy remain separate deployable applications. Do not embed the platform into the corporate website or Academy codebase. Do not share production database credentials, PHP sessions, or authentication cookies between them. The fact that the hosts are sibling subdomains does not create a legal-entity or GDPR boundary.

### Academy continuity and integration

The existing Digital Assurance Academy remains operational and independent during the transition. Do not migrate, replace, or disrupt it as part of the platform rollout.

The intended customer journey is connected: customers can discover services and courses on the corporate website, use the portfolio platform for products and account/workspace management, and enter Academy learning experiences without unnecessary duplicate registration.

Integration must be designed before implementation:

1. Verify the Academy's current canonical URL, application/codebase, hosting document root, database and available integration interfaces.
2. Keep the Academy's existing course catalogue/content, enrolments and learning-progress records as its systems of record until a separately approved migration or ownership decision is made.
3. Treat the platform's course, enrolment and progress tables as platform-native learning capability or an integration model only. Do not dual-write the same course or learner-progress record into both systems.
4. Define stable cross-system identifiers, API contracts, idempotent synchronisation, error handling and reconciliation before exchanging course or enrolment data.
5. For shared sign-in, use a standards-based OIDC/SAML identity integration with explicit trust, audience, redirect and account-linking rules. The current platform OIDC implementation is a relying party for Google and Microsoft sign-in; it is not yet an OIDC identity provider for the Academy. Do not attempt SSO by sharing cookies or PHP session storage across subdomains.
6. Keep each application's authorisation checks and data ownership local. A shared identity must not automatically grant course access, organisation membership or partner permissions.

The eventual Academy hostname may be `academy.mc-carney.com`, but DNS and hosting changes must be separately approved and must not interrupt the current Academy service.

Do not share production database credentials with the corporate website or Academy.

## 2. Application style
Start with a modular monolith, not microservices. One independently deployable application contains clearly separated product modules and reusable platform services. This minimises hosting and operational overhead while preserving logical boundaries.

## 3. Confirmed runtime direction
The user has configured PHP 8.5 for the new application subdomain. Keep that assignment isolated from the corporate website and Academy.

Use CodeIgniter 4.7.7 or a later stable 4.7.x patch compatible with PHP 8.5. The official CodeIgniter requirements state that PHP 8.5 requires CodeIgniter 4.7.0 or later, and that required extensions include `intl` and `mbstring`. MySQL deployments should also enable `mysqli`/mysqlnd as appropriate. Confirm actual CLI and web PHP versions independently because cPanel's web PHP selection does not always determine the command-line PHP binary.

Use Composer to install the CodeIgniter 4 application starter and framework dependencies. CodeIgniter is not a pre-installed cPanel feature; it is a project dependency installed into the repository. Do not attempt to locate a CodeIgniter toggle in cPanel.

Recommended project creation from a local development environment with PHP 8.5 and Composer:
```bash
composer create-project codeigniter4/appstarter mcc-portfolio-platform
cd mcc-portfolio-platform
composer show codeigniter4/framework
```
For the existing documentation repository, first clone it and inspect its contents. Do not overwrite existing documentation. Initialise the app starter in a separate temporary directory, then merge generated application files carefully and commit the result. Pin and test the actual framework version in `composer.lock`.

## 4. Proposed stack
- PHP 8.5 for `apps.mc-carney.com`.
- CodeIgniter 4.7.7 or later compatible stable patch.
- MySQL/MariaDB supported by the selected framework release.
- Composer-managed dependencies and committed `composer.lock`.
- GitHub as source of truth.
- cPanel deployment to the application subdomain.
- English and German localisation from the first release.
- Light, Dark and Auto/System appearance modes.

## 5. Hosting layout
The `apps.mc-carney.com` document root must point to the framework's public web directory. Application source, environment configuration, dependencies, logs and writable data must remain outside direct public access wherever the hosting provider permits. Keep the corporate website and Academy document roots separate. Verify all three actual cPanel document roots before deployment.

Illustrative layout:
```
/home/ACCOUNT/
  public_html/                 # existing corporate website
  academy/                     # existing Academy, actual path to verify
  portfolio-app/               # new application project root
    app/
    public/                    # apps.mc-carney.com document root
    writable/
    vendor/
    .env                       # never commit
```

## 6. Shared platform services
- Product registry and module availability.
- Questionnaire and assessment engine.
- Versioned rules and decision engine.
- Obligation and source registry.
- Results and action-plan generation.
- PDF/report generation with retention controls.
- Authentication and authorisation when accounts are justified.
- Subscription/payment integration only after willingness to pay is validated.
- Security events, operational logging and privacy controls.
- Shared translation catalogue with English and German locales.
- Shared design tokens and theme resolver for Light, Dark and Auto/System.

## 7. Data boundaries
Use a dedicated database and least-privilege database user. Use migrations and versioned schemas. Minimise personal data. Do not collect customer uploads unless essential. Reports must be access-controlled and stored outside the public directory.

## 8. Confirmed internationalisation and appearance decisions
### Language
- Supported locales from first release: English (`en`) and German (`de`).
- First visit: detect the browser's preferred language.
- If the browser language is unsupported, fall back to English.
- A saved explicit visitor selection takes precedence over browser detection on subsequent visits.
- Language switching should preserve the equivalent route/product/assessment step where a reviewed translation exists.
- Both languages must be implemented for every product journey released to customers; do not silently fall back to untranslated legal/product copy.
- Localise dates, numbers, currency and pluralisation.

### Appearance
- Available modes: Light, Dark and Auto/System.
- First-visit default: Auto/System.
- Persist the selected mode; Auto follows system preference and reacts to changes.
- Explicit Light or Dark overrides the operating system preference.
- Use shared CSS design tokens and avoid theme flash on initial rendering.
- Verify contrast and component behaviour in both themes.

## 9. Compliance content governance
Each legal or regulatory rule must record:
- jurisdiction and applicability scope;
- source authority and URL;
- effective-from and, where applicable, effective-to date;
- last-reviewed date and reviewer;
- rule/version identifier;
- explanation and distinction between binding requirement, guidance and assumption.

Assessments provide orientation and readiness support; they must not guarantee legal compliance. Legal explanations must be professionally reviewed in both languages.

## 10. Security and operations
- HTTPS only, with redirects and correctly validated certificates on every active host.
- Platform session cookies are host-only for `apps.mc-carney.com`; never set a parent-domain cookie for `.mc-carney.com`.
- Session cookies are Secure, HttpOnly and SameSite=Lax; use session-based CSRF protection because sibling subdomains are same-site in browser security models.
- Secrets in environment configuration, never Git.
- CSRF protection and server-side validation.
- Output encoding and parameterised database access.
- Secure session and cookie settings.
- Role-based access for administrative functions.
- Controlled error handling; no debug output in production.
- Dependency updates and vulnerability checks.
- Backup and restore procedure tested before launch.
- Storage quotas and report retention monitored due to the reported 1 GB account limit.
- Production release is blocked until every item in [Security release gate](SECURITY_RELEASE_GATE.md) is verified and signed off.

## 11. Deployment strategy
Develop locally, commit to GitHub, test, then deploy to a staging or controlled beta environment. Keep a documented rollback procedure. No deployment should modify the existing website or Academy.


## 12. Confirmed ecosystem and database foundation

The platform serves individuals, businesses and professional partners through one shared account system. Individual customers receive a personal organisation/workspace; business customers can have multiple employee memberships and role assignments. Product-specific roles supplement organisation-level permissions.

The initial market is Germany, with German and English available from the first release. The reference model separates locale, country, currency and legal jurisdiction so that EU expansion does not require hardcoded assumptions. EUR is the initial operating currency; other EU currencies are represented independently.

Customers may purchase products individually or through bundles. The commercial schema supports one-off purchases, subscriptions, freemium entitlements, invoices and professional services, but payment integration and commercial activation remain phased decisions.

Professional partners have their own organisation accounts. Access to a client requires an approved relationship and explicit, time-bound grants, optionally restricted to selected products. Partner access must be checked server-side for every request.

The shared-database model uses organisation_id on tenant-owned records and composite foreign keys for important parent/child relationships. MySQL does not provide row-level security here; all tenant queries must be organisation-scoped in application services and repositories. Personal customer workspaces use the same isolation model as company workspaces.

See docs/DATABASE_BLUEPRINT.md for the schema domains, migration sequence, tenant invariants, commercial integrity rules, regulatory versioning and rollout safeguards. The migrations are not authorised for production execution until staging migration tests, tenant-isolation tests, backup and recovery verification have passed.
