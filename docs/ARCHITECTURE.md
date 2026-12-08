# Platform Architecture

## 1. Architectural decision
Use a hybrid model:
- `mc-carney.com`: corporate presence, service information and product marketing.
- Existing Digital Assurance Academy: remains independent and operational.
- `apps.mc-carney.com`: separate portfolio application, codebase and database.

Do not embed the new platform into the existing CodeIgniter application. Do not share production database credentials with the corporate website or Academy.

## 2. Application style
Start with a modular monolith, not microservices. One independently deployable application contains clearly separated product modules and reusable platform services. This minimises hosting and operational overhead while preserving logical boundaries.

## 3. Proposed stack
- PHP with a supported runtime.
- CodeIgniter 4, subject to hosting compatibility.
- MySQL/MariaDB supported by the selected framework release.
- Composer-managed dependencies.
- GitHub as source of truth.
- cPanel deployment to the application subdomain.

PHP 8.0 is not suitable for this new application. Confirm PHP 8.4 or 8.5 availability for the application domain only. Do not change runtime assignments for existing properties.

## 4. Hosting layout
The subdomain document root must point to the framework's public web directory. Application source, environment configuration, dependencies, logs and writable data must remain outside direct public access wherever the hosting provider permits.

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

## 5. Shared platform services
- Product registry and module availability.
- Questionnaire and assessment engine.
- Versioned rules and decision engine.
- Obligation and source registry.
- Results and action-plan generation.
- PDF/report generation with retention controls.
- Authentication and authorisation when accounts are justified.
- Subscription/payment integration only after willingness to pay is validated.
- Security events, operational logging and privacy controls.

## 6. Data boundaries
Use a dedicated database and least-privilege database user. Use migrations and versioned schemas. Minimise personal data. Do not collect customer uploads unless essential. Reports must be access-controlled and stored outside the public directory.

## 7. Compliance content governance
Each legal or regulatory rule must record:
- jurisdiction and applicability scope;
- source authority and URL;
- effective-from and, where applicable, effective-to date;
- last-reviewed date and reviewer;
- rule/version identifier;
- explanation and distinction between binding requirement, guidance and assumption.

Assessments provide orientation and readiness support; they must not guarantee legal compliance.

## 8. Security and operations
- HTTPS only.
- Secrets in environment configuration, never Git.
- CSRF protection and server-side validation.
- Output encoding and parameterised database access.
- Secure session and cookie settings.
- Role-based access for administrative functions.
- Controlled error handling; no debug output in production.
- Dependency updates and vulnerability checks.
- Backup and restore procedure tested before launch.
- Storage quotas and report retention monitored due to the reported 1 GB account limit.

## 9. Deployment strategy
Develop locally, commit to GitHub, test, then deploy to a staging or controlled beta environment. Keep a documented rollback procedure. No deployment should modify the existing website or Academy.
