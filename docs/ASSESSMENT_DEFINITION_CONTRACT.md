# Assessment Definition Contract

## Purpose

The assessment definition service validates versioned questionnaire definitions before they are stored or published. It is a structural safety gate, not a regulatory decision engine and not a legal review.

## Version 1 shape

A definition is a JSON object with:

- `schema_version`: integer `1`.
- `questions`: ordered list of 1–100 question objects.
- Each question has a stable lowercase `key`, supported `type`, and `label` with non-empty `de` and `en` values.
- Optional `help` text, when present, must also be complete in German and English.
- Optional `required` must be boolean.
- Supported types: `text`, `textarea`, `boolean`, `single_choice`, `multi_choice`, `number`, and `date`.
- Choice questions require 2–30 choices. Choice keys are unique within the question and labels are bilingual.
- Numeric questions may define numeric `minimum` and `maximum`; the minimum cannot exceed the maximum.

Question and choice keys are stable machine identifiers. They must not be derived from translated labels, because labels may change while stored answers must remain interpretable.

## Publishing and change control

The database already stores each assessment template version separately. Published definitions should be treated as immutable: a content change creates a new version, while existing assessments continue to reference the version with which they started. This PR supplies validation only; persistence, publication workflow, answer capture and result evaluation remain separate increments.

## Safety boundaries

- No legal applicability or compliance conclusion is computed.
- No regulatory rules are automatically activated.
- No assessment is exposed to customers by this service alone.
- No customer answers, evidence or personal data are created by the smoke test.
- Product copy and all legal explanations still require bilingual subject-matter review before release.

## Validation

Run `php spark platform:assessment-definition-smoke`. The test checks a valid bilingual definition and rejects duplicate question keys, missing translations, duplicate choice keys, invalid numeric ranges and unsupported question types.
