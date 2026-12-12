# Versioned Assessment Template Catalogue

## Scope

The catalogue stores platform-managed assessment templates associated with a platform product. It is not tenant-owned content. Customer assessment sessions, responses, evidence and regulatory conclusions are deliberately not part of this increment.

## Data model

- `platform_assessment_templates` identifies a stable template key within a product and carries its lifecycle state.
- `platform_assessment_template_versions` stores numbered versions, bilingual title/description metadata, the validated definition JSON and a SHA-256 integrity digest.
- The database prevents duplicate template keys per product and duplicate version numbers per template.
- Template and version creator/publisher references are nullable user references to preserve records if an account is later removed.

## Lifecycle

1. Creating a template stores version 1 as a draft.
2. Creating a later draft locks the template row and allocates the next version number.
3. Publishing is permitted only for a draft version. The definition is revalidated and its stored digest checked before publication.
4. Published version rows are not updated by this service. A change creates a new draft version.
5. Retiring a template prevents further draft creation or publication. Published versions remain historical records.

The service is an internal application service only in this increment. No HTTP routes or customer-facing catalogue are exposed. A future administration UI must enforce the platform assessment-management permission and MFA policy before calling it.

## Language and definition rules

Metadata requires German and English values. Definitions are validated by `AssessmentDefinitionService` from PR #36. The definition's schema version is stored separately for future validator evolution.

## Security and operational boundaries

- Templates are global platform reference content, not customer or partner records.
- No customer-supplied content is stored.
- No legal applicability or compliance result is calculated.
- No assessment is made available to customers by this service.
- No Academy catalogue, enrolment or learning progress is read or changed.
- No payment, production deployment or production migration is included.

## Validation

Run `php spark platform:assessment-template-catalogue-smoke`. The smoke test exercises draft creation, version numbering, bilingual metadata, publication, preservation of a previously published version and retirement.
