<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Creates and manages tenant-owned assessment sessions.
 * The first execution increment intentionally supports the owning organisation
 * member only; delegated partner completion and multi-respondent workflows are
 * separate authorisation decisions.
 */
final class AssessmentExecutionService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function startSession(
        int $organisationId,
        int $userId,
        int $productId,
        int $templateId,
        int $versionId,
        int $localeId,
        ?string $expiresAt = null,
    ): int {
        if (min($organisationId, $userId, $productId, $templateId, $versionId, $localeId) < 1) {
            throw new InvalidArgumentException('Assessment session identifiers must be positive.');
        }
        if ($expiresAt !== null && (strtotime($expiresAt) === false || strtotime($expiresAt) <= time())) {
            throw new InvalidArgumentException('Session expiry must be a valid date/time.');
        }

        $this->db->transBegin();
        try {
            $membership = $this->db->query(
                "SELECT m.user_id FROM organisation_memberships m
                 JOIN organisations o ON o.id = m.organisation_id
                 JOIN platform_users u ON u.id = m.user_id
                 WHERE m.organisation_id = ? AND m.user_id = ?
                   AND m.membership_status = 'active' AND o.organisation_status = 'active'
                   AND u.account_status = 'active' AND u.deleted_at IS NULL
                 FOR UPDATE",
                [$organisationId, $userId]
            )->getRowArray();
            if ($membership === null) {
                throw new DomainException('An active organisation membership is required.');
            }

            $template = $this->db->query(
                "SELECT t.id, t.product_id, t.status AS template_status,
                        v.id AS version_id, v.status AS version_status,
                        v.title_json, v.definition_json
                 FROM platform_assessment_templates t
                 JOIN platform_assessment_template_versions v ON v.template_id = t.id
                 WHERE t.id = ? AND t.product_id = ? AND v.id = ?
                 FOR UPDATE",
                [$templateId, $productId, $versionId]
            )->getRowArray();
            if ($template === null || $template['template_status'] === 'retired'
                || $template['version_status'] !== 'published') {
                throw new DomainException('Only a published version of an available template can be started.');
            }

            $product = $this->db->table('products')->select('id')
                ->where('id', $productId)->where('status', 'active')->get()->getRowArray();
            if ($product === null) {
                throw new DomainException('The product is not active.');
            }

            $now = date('Y-m-d H:i:s');
            $entitlement = $this->db->query(
                "SELECT id FROM customer_entitlements
                 WHERE organisation_id = ? AND product_id = ? AND status = 'active'
                   AND (user_id IS NULL OR user_id = ?)
                   AND starts_at <= ? AND (ends_at IS NULL OR ends_at > ?)
                 LIMIT 1 FOR UPDATE",
                [$organisationId, $productId, $userId, $now, $now]
            )->getRowArray();
            if ($entitlement === null) {
                throw new DomainException('An active product entitlement is required to start this assessment.');
            }

            $locale = $this->db->table('ref_locales')->select('id')
                ->where('id', $localeId)->where('active', 1)->get()->getRowArray();
            if ($locale === null) {
                throw new InvalidArgumentException('The requested assessment locale is not active.');
            }

            $definition = json_decode((string) $template['definition_json'], true, 512, JSON_THROW_ON_ERROR);
            $title = json_decode((string) $template['title_json'], true, 512, JSON_THROW_ON_ERROR);
            $this->assertValidDefinition($definition);
            if (! is_array($title) || ! isset($title['de'], $title['en'])) {
                throw new RuntimeException('Published assessment template metadata is invalid.');
            }

            $this->db->table('platform_assessment_sessions')->insert([
                'organisation_id' => $organisationId,
                'created_by_user_id' => $userId,
                'product_id' => $productId,
                'template_id' => $templateId,
                'template_version_id' => $versionId,
                'locale_id' => $localeId,
                'status' => 'in_progress',
                'title_snapshot_json' => json_encode($title, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'definition_snapshot_json' => json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'started_at' => $now,
                'last_saved_at' => $now,
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $sessionId = (int) $this->db->insertID();
            $this->audit($organisationId, $userId, 'assessment.session.started', $sessionId);
            $this->commitOrFail();
            return $sessionId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function saveAnswer(int $organisationId, int $sessionId, int $userId, string $questionKey, mixed $answer): void
    {
        if ($questionKey === '' || strlen($questionKey) > 120) {
            throw new InvalidArgumentException('A valid question key is required.');
        }

        $this->db->transBegin();
        try {
            $session = $this->ownedSessionForUpdate($organisationId, $sessionId, $userId);
            $definition = json_decode((string) $session['definition_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
            $question = $this->questionByKey($definition, $questionKey);
            $this->assertAnswerValue($question, $answer, false);

            $now = date('Y-m-d H:i:s');
            $existing = $this->db->table('platform_assessment_session_answers')
                ->select('id')->where('organisation_id', $organisationId)
                ->where('session_id', $sessionId)->where('question_key', $questionKey)
                ->get()->getRowArray();
            $row = [
                'answer_json' => json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'answered_by_user_id' => $userId,
                'updated_at' => $now,
            ];
            if ($existing === null) {
                $this->db->table('platform_assessment_session_answers')->insert($row + [
                    'organisation_id' => $organisationId,
                    'session_id' => $sessionId,
                    'question_key' => $questionKey,
                    'created_at' => $now,
                ]);
            } else {
                $this->db->table('platform_assessment_session_answers')->where('id', (int) $existing['id'])->update($row);
            }
            $this->db->table('platform_assessment_sessions')->where('id', $sessionId)
                ->where('organisation_id', $organisationId)->update(['last_saved_at' => $now, 'updated_at' => $now]);
            $this->audit($organisationId, $userId, 'assessment.answer.saved', $sessionId, ['question_key' => $questionKey]);
            $this->commitOrFail();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function submitSession(int $organisationId, int $sessionId, int $userId): void
    {
        $this->db->transBegin();
        try {
            $session = $this->ownedSessionForUpdate($organisationId, $sessionId, $userId);
            $definition = json_decode((string) $session['definition_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
            $rows = $this->db->table('platform_assessment_session_answers')
                ->select('question_key, answer_json')->where('organisation_id', $organisationId)
                ->where('session_id', $sessionId)->get()->getResultArray();
            $answers = [];
            foreach ($rows as $row) {
                $answers[$row['question_key']] = json_decode((string) $row['answer_json'], true, 512, JSON_THROW_ON_ERROR);
            }
            foreach ($definition['questions'] as $question) {
                $key = $question['key'];
                $value = $answers[$key] ?? null;
                if (($question['required'] ?? false) === true && $value === null) {
                    throw new DomainException('Required question is unanswered: ' . $key);
                }
                if (array_key_exists($key, $answers)) {
                    $this->assertAnswerValue($question, $value, true);
                }
            }

            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_assessment_sessions')->where('id', $sessionId)
                ->where('organisation_id', $organisationId)->update([
                    'status' => 'submitted',
                    'submitted_at' => $now,
                    'last_saved_at' => $now,
                    'updated_at' => $now,
                ]);
            $this->audit($organisationId, $userId, 'assessment.session.submitted', $sessionId);
            $this->commitOrFail();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** Returns the caller's own session and its answers; never a cross-tenant lookup. */
    public function getSession(int $organisationId, int $sessionId, int $userId): array
    {
        $session = $this->ownedSession($organisationId, $sessionId, $userId);
        $answers = $this->db->table('platform_assessment_session_answers')
            ->select('question_key, answer_json, updated_at')
            ->where('organisation_id', $organisationId)->where('session_id', $sessionId)
            ->orderBy('question_key', 'ASC')->get()->getResultArray();
        $session['answers'] = [];
        foreach ($answers as $answer) {
            $session['answers'][$answer['question_key']] = json_decode((string) $answer['answer_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        $session['title'] = json_decode((string) $session['title_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
        $session['definition'] = json_decode((string) $session['definition_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
        unset($session['title_snapshot_json'], $session['definition_snapshot_json']);
        return $session;
    }

    private function ownedSession(int $organisationId, int $sessionId, int $userId): array
    {
        $row = $this->db->table('platform_assessment_sessions')
            ->where('id', $sessionId)->where('organisation_id', $organisationId)
            ->where('created_by_user_id', $userId)->get()->getRowArray();
        if ($row === null) {
            throw new DomainException('Assessment session is unavailable.');
        }
        $membership = $this->db->query(
            "SELECT m.user_id FROM organisation_memberships m JOIN platform_users u ON u.id = m.user_id
             WHERE m.organisation_id = ? AND m.user_id = ? AND m.membership_status = 'active'
               AND u.account_status = 'active' AND u.deleted_at IS NULL",
            [$organisationId, $userId]
        )->getRowArray();
        if ($membership === null) {
            throw new DomainException('An active organisation membership is required.');
        }
        return $row;
    }

    private function ownedSessionForUpdate(int $organisationId, int $sessionId, int $userId): array
    {
        $row = $this->db->query(
            'SELECT * FROM platform_assessment_sessions WHERE id = ? AND organisation_id = ? AND created_by_user_id = ? FOR UPDATE',
            [$sessionId, $organisationId, $userId]
        )->getRowArray();
        if ($row === null) {
            throw new DomainException('Assessment session is unavailable.');
        }
        $this->assertSessionOpen($row);
        $membership = $this->db->query(
            "SELECT m.user_id FROM organisation_memberships m JOIN platform_users u ON u.id = m.user_id
             WHERE m.organisation_id = ? AND m.user_id = ? AND m.membership_status = 'active'
               AND u.account_status = 'active' AND u.deleted_at IS NULL",
            [$organisationId, $userId]
        )->getRowArray();
        if ($membership === null) {
            throw new DomainException('An active organisation membership is required.');
        }
        return $row;
    }

    private function assertSessionOpen(array $session): void
    {
        if ($session['status'] !== 'in_progress') {
            throw new DomainException('Only an in-progress assessment can be changed.');
        }
        if ($session['expires_at'] !== null && strtotime((string) $session['expires_at']) <= time()) {
            throw new DomainException('Assessment session has expired.');
        }
    }

    private function questionByKey(array $definition, string $key): array
    {
        foreach ($definition['questions'] ?? [] as $question) {
            if (($question['key'] ?? null) === $key) {
                return $question;
            }
        }
        throw new InvalidArgumentException('Unknown assessment question.');
    }

    private function assertValidDefinition(array $definition): void
    {
        $result = (new AssessmentDefinitionService())->validate($definition);
        if (! $result['valid']) {
            throw new RuntimeException('Published assessment definition is invalid.');
        }
    }

    private function assertAnswerValue(array $question, mixed $answer, bool $submitting): void
    {
        if ($answer === null) {
            if ($submitting && ($question['required'] ?? false)) {
                throw new DomainException('Required answer cannot be empty.');
            }
            return;
        }

        $type = $question['type'];
        $valid = match ($type) {
            'text' => is_string($answer) && mb_strlen($answer) <= 5000,
            'textarea' => is_string($answer) && mb_strlen($answer) <= 20000,
            'boolean' => is_bool($answer),
            'single_choice' => is_string($answer) && $this->hasChoice($question, $answer),
            'multi_choice' => is_array($answer) && array_is_list($answer)
                && count($answer) <= 30 && count(array_filter($answer, 'is_string')) === count($answer)
                && count($answer) === count(array_unique($answer))
                && array_reduce($answer, fn (bool $carry, mixed $item): bool => $carry && is_string($item) && $this->hasChoice($question, $item), true),
            'number' => (is_int($answer) || is_float($answer)) && is_finite((float) $answer)
                && (! isset($question['minimum']) || $answer >= $question['minimum'])
                && (! isset($question['maximum']) || $answer <= $question['maximum']),
            'date' => is_string($answer) && $this->isIsoDate($answer),
            default => false,
        };
        if (! $valid) {
            throw new InvalidArgumentException('Answer does not match the published question type or constraints.');
        }
    }

    private function hasChoice(array $question, string $key): bool
    {
        foreach ($question['choices'] ?? [] as $choice) {
            if (($choice['key'] ?? null) === $key) {
                return true;
            }
        }
        return false;
    }

    private function isIsoDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function audit(int $organisationId, int $userId, string $event, int $sessionId, array $metadata = []): void
    {
        $this->db->table('audit_events')->insert([
            'organisation_id' => $organisationId,
            'actor_user_id' => $userId,
            'event_key' => $event,
            'subject_type' => 'assessment_session',
            'subject_id' => (string) $sessionId,
            'metadata_json' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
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
            throw new RuntimeException('Assessment execution transaction failed.'
                . ($code !== 0 ? ' Driver code: ' . $code . '.' : '')
                . ($detail !== '' ? ' Database: ' . $detail : ''));
        }
        $this->db->transCommit();
    }
}
