<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Organisation-scoped human review for submitted assessments.
 * Review snapshots are append-only; this service does not issue compliance
 * conclusions or calculate an automated score.
 */
final class AssessmentReviewService
{
    private AuthorisationService $authorisation;

    public function __construct(private readonly BaseConnection $db)
    {
        $this->authorisation = new AuthorisationService($db);
    }

    public function assignReviewer(int $organisationId, int $sessionId, int $assignedByUserId, int $reviewerUserId): int
    {
        if (min($organisationId, $sessionId, $assignedByUserId, $reviewerUserId) < 1
            || $assignedByUserId === $reviewerUserId) {
            throw new InvalidArgumentException('Valid, distinct assigner and reviewer accounts are required.');
        }

        $this->assertActiveMembership($organisationId, $assignedByUserId);
        $this->assertActiveMembership($organisationId, $reviewerUserId);

        $this->db->transBegin();
        try {
            $session = $this->db->query(
                'SELECT id, product_id, status FROM platform_assessment_sessions
                 WHERE id = ? AND organisation_id = ? FOR UPDATE',
                [$sessionId, $organisationId]
            )->getRowArray();
            if ($session === null || $session['status'] !== 'submitted') {
                throw new DomainException('Only a submitted assessment in this organisation can be assigned for review.');
            }

            $productId = (int) $session['product_id'];
            $this->assertReviewPermission($organisationId, $assignedByUserId, $productId);
            $this->assertReviewPermission($organisationId, $reviewerUserId, $productId);

            $active = $this->db->table('platform_assessment_review_assignments')
                ->select('id')->where('organisation_id', $organisationId)->where('session_id', $sessionId)
                ->whereIn('status', ['assigned', 'in_review'])->get()->getRowArray();
            if ($active !== null) {
                throw new DomainException('This assessment already has an active review assignment.');
            }

            $version = $this->db->query(
                'SELECT COALESCE(MAX(review_round), 0) + 1 AS next_round
                 FROM platform_assessment_review_assignments WHERE session_id = ?',
                [$sessionId]
            )->getRowArray();
            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_assessment_review_assignments')->insert([
                'organisation_id' => $organisationId,
                'session_id' => $sessionId,
                'review_round' => (int) $version['next_round'],
                'assigned_reviewer_user_id' => $reviewerUserId,
                'assigned_by_user_id' => $assignedByUserId,
                'status' => 'assigned',
                'assigned_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $assignmentId = (int) $this->db->insertID();
            $this->audit($organisationId, $assignedByUserId, 'assessment.review.assigned', $sessionId, [
                'assignment_id' => $assignmentId,
                'reviewer_user_id' => $reviewerUserId,
            ]);
            $this->commitOrFail();
            return $assignmentId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** Returns the assigned reviewer's open queue, scoped to one organisation. */
    public function listMyAssignments(int $organisationId, int $reviewerUserId): array
    {
        $this->assertActiveMembership($organisationId, $reviewerUserId);

        $rows = $this->db->table('platform_assessment_review_assignments a')
            ->select('a.id, a.session_id, a.review_round, a.status, a.assigned_at, a.started_at,
                      s.product_id, s.template_id, s.template_version_id, s.submitted_at')
            ->join('platform_assessment_sessions s', 's.id = a.session_id AND s.organisation_id = a.organisation_id')
            ->where('a.organisation_id', $organisationId)
            ->where('a.assigned_reviewer_user_id', $reviewerUserId)
            ->whereIn('a.status', ['assigned', 'in_review'])
            ->where('s.status', 'submitted')
            ->orderBy('a.assigned_at', 'ASC')
            ->orderBy('a.id', 'ASC')
            ->get()->getResultArray();

        return array_values(array_filter($rows, function (array $row) use ($organisationId, $reviewerUserId): bool {
            return $this->authorisation->hasPermission(
                new TenantContext($reviewerUserId, $organisationId),
                'assessment.review.manage',
                (int) $row['product_id'],
            );
        }));
    }

    public function startReview(int $organisationId, int $assignmentId, int $reviewerUserId): void
    {
        $this->db->transBegin();
        try {
            $assignment = $this->assignmentForUpdate($organisationId, $assignmentId, $reviewerUserId);
            if ($assignment['status'] !== 'assigned') {
                throw new DomainException('Only an assigned review can be started.');
            }
            $session = $this->submittedSession($organisationId, (int) $assignment['session_id']);
            $this->assertReviewPermission($organisationId, $reviewerUserId, (int) $session['product_id']);
            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_assessment_review_assignments')->where('id', $assignmentId)
                ->where('organisation_id', $organisationId)->update([
                    'status' => 'in_review',
                    'started_at' => $now,
                    'updated_at' => $now,
                ]);
            $this->audit($organisationId, $reviewerUserId, 'assessment.review.started', (int) $assignment['session_id'], [
                'assignment_id' => $assignmentId,
            ]);
            $this->commitOrFail();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** A permitted organisation reviewer can release an assignment for a later review round. */
    public function cancelAssignment(int $organisationId, int $assignmentId, int $actorUserId): void
    {
        $this->db->transBegin();
        try {
            $assignment = $this->db->query(
                'SELECT * FROM platform_assessment_review_assignments
                 WHERE id = ? AND organisation_id = ? FOR UPDATE',
                [$assignmentId, $organisationId]
            )->getRowArray();
            if ($assignment === null || ! in_array($assignment['status'], ['assigned', 'in_review'], true)) {
                throw new DomainException('Only an open review assignment can be cancelled.');
            }
            $session = $this->submittedSession($organisationId, (int) $assignment['session_id']);
            $this->assertActiveMembership($organisationId, $actorUserId);
            $this->assertReviewPermission($organisationId, $actorUserId, (int) $session['product_id']);

            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_assessment_review_assignments')->where('id', $assignmentId)
                ->where('organisation_id', $organisationId)->update([
                    'status' => 'cancelled',
                    'cancelled_at' => $now,
                    'updated_at' => $now,
                ]);
            $this->audit($organisationId, $actorUserId, 'assessment.review.cancelled', (int) $assignment['session_id'], [
                'assignment_id' => $assignmentId,
                'previous_reviewer_user_id' => (int) $assignment['assigned_reviewer_user_id'],
            ]);
            $this->commitOrFail();
        } catch (\\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** Reviewer-only access to the submitted answer package. */
    public function getReviewPackage(int $organisationId, int $assignmentId, int $reviewerUserId): array
    {
        $assignment = $this->assignment($organisationId, $assignmentId, $reviewerUserId);
        if (! in_array($assignment['status'], ['assigned', 'in_review'], true)) {
            throw new DomainException('This review assignment is no longer open.');
        }
        $session = $this->submittedSession($organisationId, (int) $assignment['session_id']);
        $this->assertActiveMembership($organisationId, $reviewerUserId);
        $this->assertReviewPermission($organisationId, $reviewerUserId, (int) $session['product_id']);

        $answers = $this->db->table('platform_assessment_session_answers')
            ->select('question_key, answer_json')->where('organisation_id', $organisationId)
            ->where('session_id', (int) $session['id'])->orderBy('question_key', 'ASC')
            ->get()->getResultArray();
        $decoded = [];
        foreach ($answers as $answer) {
            $decoded[$answer['question_key']] = json_decode((string) $answer['answer_json'], true, 512, JSON_THROW_ON_ERROR);
        }

        return [
            'assignment' => $assignment,
            'session' => [
                'id' => (int) $session['id'],
                'product_id' => (int) $session['product_id'],
                'template_id' => (int) $session['template_id'],
                'template_version_id' => (int) $session['template_version_id'],
                'locale_id' => (int) $session['locale_id'],
                'submitted_at' => $session['submitted_at'],
                'title' => json_decode((string) $session['title_snapshot_json'], true, 512, JSON_THROW_ON_ERROR),
                'definition' => json_decode((string) $session['definition_snapshot_json'], true, 512, JSON_THROW_ON_ERROR),
            ],
            'answers' => $decoded,
        ];
    }

    /**
     * Completes a human review and writes an immutable result snapshot.
     * Findings are observations, not legal or regulatory determinations.
     */
    public function completeReview(
        int $organisationId,
        int $assignmentId,
        int $reviewerUserId,
        string $outcome,
        string $summary,
        array $findings,
        ?string $limitations = null,
    ): int {
        $allowedOutcomes = ['accepted', 'changes_requested', 'unable_to_assess'];
        if (! in_array($outcome, $allowedOutcomes, true)) {
            throw new InvalidArgumentException('Unsupported review outcome.');
        }
        $summary = trim($summary);
        if ($summary === '' || mb_strlen($summary) > 10000) {
            throw new InvalidArgumentException('A review summary of 1–10,000 characters is required.');
        }
        if (count($findings) > 100) {
            throw new InvalidArgumentException('A review may contain at most 100 findings.');
        }
        foreach ($findings as $finding) {
            if (! is_array($finding)
                || ! isset($finding['key'], $finding['observation'], $finding['severity'])
                || ! is_string($finding['key']) || preg_match('/^[a-z][a-z0-9_-]{0,79}$/', $finding['key']) !== 1
                || ! is_string($finding['observation']) || trim($finding['observation']) === ''
                || mb_strlen($finding['observation']) > 4000
                || ! in_array($finding['severity'], ['informational', 'low', 'medium', 'high', 'critical'], true)) {
                throw new InvalidArgumentException('Each finding needs a stable key, observation and supported severity.');
            }
        }
        if ($limitations !== null && mb_strlen($limitations) > 10000) {
            throw new InvalidArgumentException('Review limitations cannot exceed 10,000 characters.');
        }

        $this->db->transBegin();
        try {
            $assignment = $this->assignmentForUpdate($organisationId, $assignmentId, $reviewerUserId);
            if ($assignment['status'] !== 'in_review') {
                throw new DomainException('The review must be started before it can be completed.');
            }
            $session = $this->submittedSession($organisationId, (int) $assignment['session_id']);
            $this->assertReviewPermission($organisationId, $reviewerUserId, (int) $session['product_id']);

            $answerRows = $this->db->table('platform_assessment_session_answers')
                ->select('question_key, answer_json')->where('organisation_id', $organisationId)
                ->where('session_id', (int) $session['id'])->orderBy('question_key', 'ASC')
                ->get()->getResultArray();
            $canonicalAnswers = [];
            foreach ($answerRows as $row) {
                $canonicalAnswers[$row['question_key']] = json_decode((string) $row['answer_json'], true, 512, JSON_THROW_ON_ERROR);
            }
            $answersJson = json_encode($canonicalAnswers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $answersHash = hash('sha256', $answersJson);

            $next = $this->db->query(
                'SELECT COALESCE(MAX(result_version), 0) + 1 AS next_version
                 FROM platform_assessment_review_snapshots WHERE session_id = ?',
                [(int) $session['id']]
            )->getRowArray();
            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_assessment_review_snapshots')->insert([
                'organisation_id' => $organisationId,
                'session_id' => (int) $session['id'],
                'assignment_id' => $assignmentId,
                'result_version' => (int) $next['next_version'],
                'reviewer_user_id' => $reviewerUserId,
                'outcome' => $outcome,
                'summary_text' => $summary,
                'findings_json' => json_encode($findings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'limitations_text' => $limitations,
                'submitted_answers_sha256' => $answersHash,
                'created_at' => $now,
            ]);
            $resultId = (int) $this->db->insertID();
            $this->db->table('platform_assessment_review_assignments')->where('id', $assignmentId)
                ->where('organisation_id', $organisationId)->update([
                    'status' => 'completed',
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);
            $this->audit($organisationId, $reviewerUserId, 'assessment.review.completed', (int) $session['id'], [
                'assignment_id' => $assignmentId,
                'result_id' => $resultId,
                'result_version' => (int) $next['next_version'],
                'outcome' => $outcome,
            ]);
            $this->commitOrFail();
            return $resultId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** Result history is tenant-scoped and available to members with review permission. */
    public function listResultSnapshots(int $organisationId, int $sessionId, int $requestingUserId): array
    {
        $session = $this->submittedSession($organisationId, $sessionId);
        $this->assertActiveMembership($organisationId, $requestingUserId);
        $this->assertReviewPermission($organisationId, $requestingUserId, (int) $session['product_id']);

        return $this->db->table('platform_assessment_review_snapshots')
            ->select('id, session_id, assignment_id, result_version, reviewer_user_id, outcome,
                      summary_text, findings_json, limitations_text, submitted_answers_sha256, created_at')
            ->where('organisation_id', $organisationId)->where('session_id', $sessionId)
            ->orderBy('result_version', 'ASC')->get()->getResultArray();
    }

    private function assignment(int $organisationId, int $assignmentId, int $reviewerUserId): array
    {
        $row = $this->db->table('platform_assessment_review_assignments')
            ->where('id', $assignmentId)->where('organisation_id', $organisationId)
            ->where('assigned_reviewer_user_id', $reviewerUserId)->get()->getRowArray();
        if ($row === null) {
            throw new DomainException('Review assignment is unavailable.');
        }
        return $row;
    }

    private function assignmentForUpdate(int $organisationId, int $assignmentId, int $reviewerUserId): array
    {
        $row = $this->db->query(
            'SELECT * FROM platform_assessment_review_assignments
             WHERE id = ? AND organisation_id = ? AND assigned_reviewer_user_id = ? FOR UPDATE',
            [$assignmentId, $organisationId, $reviewerUserId]
        )->getRowArray();
        if ($row === null) {
            throw new DomainException('Review assignment is unavailable.');
        }
        $this->assertActiveMembership($organisationId, $reviewerUserId);
        return $row;
    }

    private function submittedSession(int $organisationId, int $sessionId): array
    {
        $row = $this->db->table('platform_assessment_sessions')
            ->where('id', $sessionId)->where('organisation_id', $organisationId)
            ->where('status', 'submitted')->get()->getRowArray();
        if ($row === null) {
            throw new DomainException('Submitted assessment is unavailable.');
        }
        return $row;
    }

    private function assertActiveMembership(int $organisationId, int $userId): void
    {
        $row = $this->db->query(
            "SELECT m.user_id FROM organisation_memberships m
             JOIN organisations o ON o.id = m.organisation_id
             JOIN platform_users u ON u.id = m.user_id
             WHERE m.organisation_id = ? AND m.user_id = ?
               AND m.membership_status = 'active' AND o.organisation_status = 'active'
               AND o.deleted_at IS NULL AND u.account_status = 'active' AND u.deleted_at IS NULL",
            [$organisationId, $userId]
        )->getRowArray();
        if ($row === null) {
            throw new DomainException('An active organisation membership is required.');
        }
    }

    private function assertReviewPermission(int $organisationId, int $userId, ?int $productId): void
    {
        $this->authorisation->assertPermission(
            new TenantContext($userId, $organisationId),
            'assessment.review.manage',
            $productId,
        );
    }

    private function audit(int $organisationId, int $userId, string $event, int $sessionId, array $metadata): void
    {
        $this->db->table('audit_events')->insert([
            'organisation_id' => $organisationId,
            'actor_user_id' => $userId,
            'event_key' => $event,
            'subject_type' => 'assessment_session',
            'subject_id' => (string) $sessionId,
            'metadata_json' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'occurred_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function commitOrFail(): void
    {
        if ($this->db->transStatus() === false) {
            $error = $this->db->error();
            $detail = is_array($error) ? trim((string) ($error['message'] ?? '')) : '';
            $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
            $this->db->transRollback();
            throw new RuntimeException('Assessment review transaction failed.'
                . ($code !== 0 ? ' Driver code: ' . $code . '.' : '')
                . ($detail !== '' ? ' Database: ' . $detail : ''));
        }
        $this->db->transCommit();
    }
}
