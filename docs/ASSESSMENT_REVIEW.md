# Assessment review and result snapshots

## Scope

This increment adds the first tenant-scoped human-review workflow for submitted platform assessment sessions.

- Only submitted assessment sessions can be assigned for review.
- The assigner and reviewer must be active members of the same organisation.
- The assigner and reviewer must hold the `assessment.review.manage` permission for the relevant product (through an organisation role or an explicit product-scoped role).
- A reviewer can retrieve only the sessions explicitly assigned to that reviewer.
- Reviewers must start an assignment before completing it. An authorised organisation reviewer can cancel an open assignment so a later review round can be assigned.
- A completed review is stored as an immutable, versioned result snapshot.
- Re-review creates a new assignment round and a new result version; historical snapshots are retained.
- Reviewer findings are observations with controlled severity labels. The result records the submitted-answer SHA-256 digest so the reviewed answer set can be identified.

## Permission model

The reference seeder grants `assessment.review.manage` to organisation owners, organisation administrators and product managers. It is not granted to ordinary organisation members or partner roles in this increment. Product-scoped assignments are evaluated against the session's product ID. A partner relationship or client grant does not implicitly grant review access.

## Result semantics and limitations

The available human-review outcomes are:

- `accepted`
- `changes_requested`
- `unable_to_assess`

A result snapshot contains the review summary, observations, severity labels, limitations and the hash of the submitted answers. It does not contain an automated score, legal opinion, certification, compliance status or regulatory conclusion. Severity labels describe review observations only and must not be interpreted as legal risk ratings.

The result history is append-only through the application service. There is no edit or delete operation for a completed result. Corrections and subsequent reviews must be represented by a new review round and result version.

## Deliberate exclusions

- No public HTTP routes, reviewer UI or customer-facing result publication.
- No delegated partner or cross-organisation reviewer access.
- No automated scoring rules or scoring engine in this increment.
- No evidence/file uploads or evidence retention processing.
- No legal or regulatory conclusions.
- No notifications or email delivery.
- No changes to the legacy assessment tables or Academy data.
- No production migration, deployment or staging upload.

The next separate increment can introduce versioned scoring rules and deterministic score snapshots. Any such score must remain distinct from human review and from legal/regulatory conclusions.
