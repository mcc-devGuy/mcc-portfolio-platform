# Assessment execution foundation

This increment introduces the first persistence and lifecycle layer for platform-native assessment sessions. It does not expose customer-facing HTTP routes or a browser questionnaire.

## Scope

- A session can be started only by an active member of an active organisation.
- The product must be active and the organisation must hold an active entitlement for it.
- Only a published version of a non-retired platform assessment template can be used.
- The selected template definition and bilingual title are snapshotted into the session so later catalogue changes cannot alter an in-progress or submitted assessment.
- Answers are stored separately by stable question key and validated against the snapshotted question type and constraints.
- In-progress sessions can be resumed by their creator.
- Submission requires all required questions to have an answer and makes the session read-only.
- Session start, answer save and submission write tenant-scoped audit events.
- Composite foreign keys bind sessions and answers to the same organisation.

## Deliberate boundaries

- The legacy `assessments`, `assessment_answers` and legacy template tables are not modified.
- New tables are named `platform_assessment_sessions` and `platform_assessment_session_answers`.
- This first increment permits only the session creator to read or change their session. Multi-respondent collaboration, delegated partner completion and reviewer workflows need separate permission models.
- There are no public routes, UI, evidence uploads, result scoring, recommendations, regulatory conclusions, notifications or exports.
- No Academy catalogue, enrolment or learner progress records are read or written.
- Expired sessions are denied for mutation; scheduled expiry processing is a later operational increment.

## Validation

The CI smoke test creates disposable organisation, user, entitlement, product and template records, then verifies entitlement gating, published-version snapshotting, answer type validation, draft resume, cross-tenant denial, required-answer submission and post-submission immutability. It removes its test records afterward.

## Privacy and legal posture

Answers may contain personal or confidential business information. Before enabling customer-facing assessment routes, define purpose-specific privacy notices, data minimisation, retention and deletion rules, access/export procedures, encryption and backup handling. An assessment response is user-provided information, not an independently verified compliance finding.
