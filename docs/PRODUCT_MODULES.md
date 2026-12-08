# Product Module Architecture

## Design principle
Each product owns its questionnaire, domain rules, result interpretation and product-specific content. Shared platform capabilities are implemented once and consumed through stable service interfaces.

## Shared contracts
A product module should expose:
- stable product key and display metadata;
- assessment definition/version;
- question definitions and validation;
- rule evaluation entry point;
- result sections and recommendations;
- source references;
- report presentation data;
- availability/status metadata.

Product modules must not directly depend on another product's internal models or database implementation.

## Shared services
1. ProductRegistry
2. AssessmentEngine
3. RuleEngine
4. ObligationRegistry
5. SourceRegistry
6. RecommendationService
7. ReportService
8. AuditService
9. RetentionService

## Initial modules

### FristenPilot
Purpose: help small businesses understand potentially relevant obligations, organise deadlines and identify practical next actions.
Initial capabilities:
- business profile and context questions;
- obligation catalogue with scope and source;
- applicability result with rationale and limitations;
- deadline/action overview;
- evidence checklist;
- exportable summary report.

### E-Rechnung readiness
Purpose: assess an organisation's e-invoicing process readiness.
Initial capabilities:
- business and invoicing context;
- incoming/outgoing invoice process questions;
- software and workflow readiness;
- gap summary and action plan;
- source-linked report.

### NIS2 readiness
Purpose: initial orientation on potential applicability and organisational/security readiness.
Initial capabilities:
- organisation context questions;
- preliminary scope indicators;
- governance and security capability assessment;
- prioritised improvement actions;
- source-linked report.

## Planned later modules
AI Act Article 50; BFSG; GoBD; rental-cost checker; salary and benefits simulator; bureaucracy navigator; qualification navigator; car-cost calculator; caregiver planner; energy and renovation calculator; HR GDPR; LkSG; whistleblowing readiness; eIDAS 2.0/EUDI orientation.

## Release governance
A module is not production-ready until its user journey, rules, source register, limitations, privacy impact, tests and support path have been reviewed. Do not publish a module merely because its landing page exists.
