<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Billing reliability primitives. Provider-specific signature verification
 * remains the responsibility of an adapter before these methods are called.
 */
final class BillingReliabilityService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * Persist only a provider event whose signature has already been verified
     * by a trusted provider adapter. Raw provider payloads are never stored.
     *
     * @return array{id:int,created:bool,status:string}
     */
    public function registerVerifiedEvent(
        string $provider,
        string $providerEventId,
        string $eventType,
        ?int $organisationId,
        ?int $paymentTransactionId,
        string $payloadSha256,
        DateTimeImmutable $signatureVerifiedAt,
    ): array {
        if (! preg_match('/^[a-z0-9_-]{2,40}$/i', $provider)
            || trim($providerEventId) === '' || strlen($providerEventId) > 180
            || trim($eventType) === '' || strlen($eventType) > 80
            || ! preg_match('/^[a-f0-9]{64}$/i', $payloadSha256)
            || $signatureVerifiedAt > new DateTimeImmutable()) {
            throw new DomainException('A valid, verified provider event envelope is required.');
        }
        if (($organisationId === null) !== ($paymentTransactionId === null)
            || ($organisationId !== null && ($organisationId < 1 || $paymentTransactionId < 1))) {
            throw new DomainException('Provider event tenant and payment references must be supplied together.');
        }

        if ($organisationId !== null) {
            $payment = $this->db->table('payment_transactions')->select('id')
                ->where('id', $paymentTransactionId)->where('organisation_id', $organisationId)
                ->get()->getRowArray();
            if ($payment === null) {
                throw new DomainException('The provider event payment does not belong to the supplied organisation.');
            }
        }

        $now = $this->now();
        $inserted = $this->db->query(
            'INSERT IGNORE INTO payment_provider_events
             (provider, provider_event_id, event_type, organisation_id, payment_transaction_id,
              payload_sha256, signature_verified_at, received_at, status, attempt_count)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'pending\', 0)',
            [
                strtolower($provider), $providerEventId, $eventType, $organisationId,
                $paymentTransactionId, strtolower($payloadSha256),
                $signatureVerifiedAt->format('Y-m-d H:i:s'), $now,
            ],
        );
        if ($inserted === false) {
            $error = $this->db->error();
            throw new RuntimeException('Provider event insert failed: ' . ($error['message'] ?? 'unknown database error'));
        }
        $created = $this->db->affectedRows() === 1;
        $eventQuery = $this->db->query(
            'SELECT id, event_type, payload_sha256, organisation_id, payment_transaction_id, status
             FROM payment_provider_events
             WHERE `provider` = ? AND provider_event_id = ? LIMIT 1',
            [strtolower($provider), $providerEventId],
        );
        if ($eventQuery === false) {
            $error = $this->db->error();
            throw new RuntimeException('Provider event lookup failed: ' . ($error['message'] ?? 'unknown database error'));
        }
        $event = $eventQuery->getRowArray();
        if ($event === null) {
            throw new RuntimeException('The provider event could not be persisted.');
        }
        if ($event['event_type'] !== $eventType
            || $event['payload_sha256'] !== strtolower($payloadSha256)
            || (int) ($event['organisation_id'] ?? 0) !== (int) ($organisationId ?? 0)
            || (int) ($event['payment_transaction_id'] ?? 0) !== (int) ($paymentTransactionId ?? 0)) {
            throw new DomainException('The provider event ID was replayed with different event content or tenant references.');
        }

        return ['id' => (int) $event['id'], 'created' => $created, 'status' => $event['status']];
    }

    /** Atomically claim an inbox item and return an unguessable worker token. */
    public function claimEvent(int $eventId, int $leaseSeconds = 300): ?string
    {
        if ($eventId < 1 || $leaseSeconds < 30 || $leaseSeconds > 3600) {
            throw new DomainException('A valid provider event and a 30–3600 second processing lease are required.');
        }
        $now = new DateTimeImmutable();
        $nowSql = $now->format('Y-m-d H:i:s');
        $leaseUntil = $now->modify('+' . $leaseSeconds . ' seconds')->format('Y-m-d H:i:s');
        $token = sprintf('%s-%s-%s-%s-%s',
            bin2hex(random_bytes(4)), bin2hex(random_bytes(2)),
            bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)),
        );
        $this->db->query(
            "UPDATE payment_provider_events
             SET status = 'processing', attempt_count = attempt_count + 1,
                 claimed_at = ?, lease_expires_at = ?, claim_token = ?, last_error = NULL
             WHERE id = ? AND (
                 status IN ('pending', 'failed')
                 OR (status = 'processing' AND lease_expires_at <= ?)
             )",
            [$nowSql, $leaseUntil, $token, $eventId, $nowSql],
        );
        return $this->db->affectedRows() === 1 ? $token : null;
    }

    public function markEventProcessed(int $eventId, string $claimToken): void
    {
        $this->db->transBegin();
        try {
            $event = $this->db->query(
                'SELECT id, status, claim_token, lease_expires_at
                 FROM payment_provider_events WHERE id = ? FOR UPDATE',
                [$eventId],
            )->getRowArray();
            if ($event === null || ! hash_equals((string) $event['claim_token'], $claimToken)) {
                throw new DomainException('The provider event claim is not owned by this worker.');
            }
            if ($event['status'] === 'processed') {
                $this->db->transCommit();
                return;
            }
            if ($event['status'] !== 'processing' || $event['lease_expires_at'] === null
                || $event['lease_expires_at'] <= $this->now()) {
                throw new DomainException('The provider event claim has expired or is no longer processing.');
            }
            $this->db->query(
                "UPDATE payment_provider_events SET status = 'processed',
                 processed_at = ?, lease_expires_at = NULL, last_error = NULL WHERE id = ? AND claim_token = ?",
                [$this->now(), $eventId, $claimToken],
            );
            $this->commit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function markEventFailed(int $eventId, string $claimToken, string $reason): void
    {
        if ($eventId < 1 || trim($claimToken) === '' || trim($reason) === '') {
            throw new DomainException('A provider event claim and failure reason are required.');
        }
        $this->db->query(
            "UPDATE payment_provider_events
             SET status = 'failed', lease_expires_at = NULL, last_error = ?
             WHERE id = ? AND status = 'processing' AND claim_token = ? AND lease_expires_at > ?",
            [mb_substr($reason, 0, 500), $eventId, $claimToken, $this->now()],
        );
        if ($this->db->affectedRows() !== 1) {
            $row = $this->db->table('payment_provider_events')->where('id', $eventId)->get()->getRowArray();
            if ($row === null || $row['status'] !== 'failed'
                || ! hash_equals((string) $row['claim_token'], $claimToken)) {
                throw new DomainException('The provider event claim is not owned by this worker.');
            }
        }
    }

    /**
     * Mark a failed renewal past_due and extend only its current period grants
     * through the explicitly configured grace deadline.
     */
    public function recordRenewalFailure(
        int $organisationId,
        int $subscriptionId,
        int $paymentTransactionId,
        int $gracePeriodDays,
        string $eventKey,
        ?DateTimeImmutable $nextRetryAt = null,
        ?DateTimeImmutable $failedAt = null,
    ): array {
        if ($organisationId < 1 || $subscriptionId < 1 || $paymentTransactionId < 1
            || $gracePeriodDays < 0 || $gracePeriodDays > 90
            || trim($eventKey) === '' || strlen($eventKey) > 120) {
            throw new DomainException('Valid renewal failure details and a grace period of 0–90 days are required.');
        }
        $at = $failedAt ?? new DateTimeImmutable();
        $atSql = $at->format('Y-m-d H:i:s');

        return $this->transaction(function () use (
            $organisationId, $subscriptionId, $paymentTransactionId, $gracePeriodDays,
            $eventKey, $nextRetryAt, $at, $atSql
        ): array {
            $subscription = $this->lockSubscription($organisationId, $subscriptionId);
            if (! in_array($subscription['status'], ['active', 'past_due'], true)
                || $subscription['current_period_end'] === null) {
                throw new DomainException('Only a subscription with a current paid period can enter renewal recovery.');
            }
            $payment = $this->db->query(
                "SELECT id, status, currency_id FROM payment_transactions
                 WHERE id = ? AND organisation_id = ? AND subscription_id = ? FOR UPDATE",
                [$paymentTransactionId, $organisationId, $subscriptionId],
            )->getRowArray();
            if ($payment === null || $payment['status'] !== 'failed'
                || (int) $payment['currency_id'] !== (int) $subscription['currency_id']) {
                throw new DomainException('The renewal payment must already be recorded as failed.');
            }

            $graceUntil = (new DateTimeImmutable($subscription['current_period_end']))
                ->modify('+' . $gracePeriodDays . ' days');
            $graceSql = $graceUntil->format('Y-m-d H:i:s');
            $payload = [
                'payment_transaction_id' => $paymentTransactionId,
                'grace_period_days' => $gracePeriodDays,
                'grace_until' => $graceSql,
                'next_retry_at' => $nextRetryAt?->format('Y-m-d H:i:s'),
            ];
            if (! $this->appendLifecycleEvent($organisationId, $subscriptionId, 'renewal_failed', $eventKey, $payload)) {
                $state = $this->db->table('subscription_billing_state')->select('grace_until, failure_count')
                    ->where('organisation_id', $organisationId)->where('subscription_id', $subscriptionId)
                    ->get()->getRowArray();
                return [
                    'grace_until' => $state['grace_until'] ?? $graceSql,
                    'failure_count' => (int) ($state['failure_count'] ?? 0),
                    'replayed' => true,
                ];
            }

            $this->db->query(
                "INSERT INTO subscription_billing_state
                 (organisation_id, subscription_id, grace_period_days, failure_count, grace_until, next_retry_at, last_failure_at, updated_at)
                 VALUES (?, ?, ?, 1, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   grace_period_days = VALUES(grace_period_days),
                   failure_count = failure_count + 1,
                   grace_until = VALUES(grace_until),
                   next_retry_at = VALUES(next_retry_at),
                   last_failure_at = VALUES(last_failure_at),
                   updated_at = VALUES(updated_at)",
                [
                    $organisationId, $subscriptionId, $gracePeriodDays, $graceSql,
                    $nextRetryAt?->format('Y-m-d H:i:s'), $atSql, $this->now(),
                ],
            );
            $this->db->query(
                "UPDATE subscriptions SET status = 'past_due', updated_at = ?
                 WHERE id = ? AND organisation_id = ?",
                [$this->now(), $subscriptionId, $organisationId],
            );
            $this->db->query(
                "UPDATE customer_entitlements e
                 INNER JOIN subscription_periods p
                   ON p.id = e.source_id AND p.organisation_id = e.organisation_id
                 SET e.ends_at = ?
                 WHERE p.organisation_id = ? AND p.subscription_id = ?
                   AND p.status = 'active' AND p.period_end = ?
                   AND e.source_type = 'subscription_period' AND e.status = 'active'",
                [$graceSql, $organisationId, $subscriptionId, $subscription['current_period_end']],
            );

            return ['grace_until' => $graceSql, 'failure_count' => (int) $this->db->table('subscription_billing_state')
                ->select('failure_count')->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)->get()->getRow('failure_count')];
        });
    }

    /** End grace access and expire a delinquent subscription once its deadline passes. */
    public function expireGraceIfDue(
        int $organisationId,
        int $subscriptionId,
        string $eventKey,
        ?DateTimeImmutable $at = null,
    ): bool {
        if ($organisationId < 1 || $subscriptionId < 1 || trim($eventKey) === '' || strlen($eventKey) > 120) {
            throw new DomainException('A valid tenant, subscription and event key are required.');
        }
        $effectiveAt = ($at ?? new DateTimeImmutable())->format('Y-m-d H:i:s');

        return $this->transaction(function () use ($organisationId, $subscriptionId, $eventKey, $effectiveAt): bool {
            $subscription = $this->lockSubscription($organisationId, $subscriptionId);
            $state = $this->db->query(
                'SELECT grace_until FROM subscription_billing_state
                 WHERE organisation_id = ? AND subscription_id = ? FOR UPDATE',
                [$organisationId, $subscriptionId],
            )->getRowArray();
            if ($subscription['status'] !== 'past_due' || $state === null
                || $state['grace_until'] === null || $state['grace_until'] > $effectiveAt) {
                return false;
            }
            if (! $this->appendLifecycleEvent($organisationId, $subscriptionId, 'grace_expired', $eventKey, [
                'effective_at' => $effectiveAt,
                'grace_until' => $state['grace_until'],
            ])) {
                return false;
            }
            $this->db->query(
                "UPDATE customer_entitlements e
                 INNER JOIN subscription_periods p
                   ON p.id = e.source_id AND p.organisation_id = e.organisation_id
                 SET e.status = 'revoked',
                     e.ends_at = CASE WHEN e.ends_at IS NULL OR e.ends_at > ? THEN ? ELSE e.ends_at END
                 WHERE p.organisation_id = ? AND p.subscription_id = ?
                   AND p.status = 'active' AND p.period_end = ?
                   AND e.source_type = 'subscription_period' AND e.status = 'active'",
                [$effectiveAt, $effectiveAt, $organisationId, $subscriptionId, $subscription['current_period_end']],
            );
            $this->db->table('subscription_periods')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)
                ->where('period_end', $subscription['current_period_end'])
                ->where('status', 'active')->update(['status' => 'ended']);
            $this->db->query(
                "UPDATE subscriptions SET status = 'expired', updated_at = ?
                 WHERE id = ? AND organisation_id = ?",
                [$this->now(), $subscriptionId, $organisationId],
            );
            $this->db->table('subscription_billing_state')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)
                ->update(['next_retry_at' => null, 'updated_at' => $this->now()]);
            return true;
        });
    }

    /** Apply a verified full or partial refund/chargeback; access is revoked only on full reversal. */
    public function recordPaymentAdjustment(
        int $organisationId,
        int $paymentTransactionId,
        string $provider,
        string $providerAdjustmentId,
        string $type,
        string $amount,
        int $currencyId,
        string $eventKey,
        ?DateTimeImmutable $effectiveAt = null,
    ): array {
        if ($organisationId < 1 || $paymentTransactionId < 1 || $currencyId < 1
            || ! in_array($type, ['refund', 'chargeback'], true)
            || ! preg_match('/^[a-z0-9_-]{2,40}$/i', $provider)
            || trim($providerAdjustmentId) === '' || strlen($providerAdjustmentId) > 180
            || trim($eventKey) === '' || strlen($eventKey) > 120
            || ! preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,4})?$/', $amount)
            || $this->amountToUnits($amount) < 1) {
            throw new DomainException('A valid payment adjustment is required.');
        }
        $atSql = ($effectiveAt ?? new DateTimeImmutable())->format('Y-m-d H:i:s');

        return $this->transaction(function () use (
            $organisationId, $paymentTransactionId, $provider, $providerAdjustmentId,
            $type, $amount, $currencyId, $eventKey, $atSql
        ): array {
            $payment = $this->db->query(
                'SELECT id, order_id, subscription_id, amount, currency_id, status
                 FROM payment_transactions
                 WHERE id = ? AND organisation_id = ? FOR UPDATE',
                [$paymentTransactionId, $organisationId],
            )->getRowArray();
            if ($payment === null || ! in_array($payment['status'], ['succeeded', 'refunded', 'chargeback'], true)
                || (int) $payment['currency_id'] !== $currencyId) {
                throw new DomainException('A succeeded payment in the adjustment currency is required.');
            }
            $existing = $this->db->table('payment_adjustments')
                ->where('provider', strtolower($provider))
                ->where('provider_adjustment_id', $providerAdjustmentId)
                ->get()->getRowArray();
            if ($existing !== null) {
                if ((int) $existing['organisation_id'] !== $organisationId
                    || (int) $existing['payment_transaction_id'] !== $paymentTransactionId
                    || $existing['adjustment_type'] !== $type
                    || $this->amountToUnits((string) $existing['amount']) !== $this->amountToUnits($amount)) {
                    throw new DomainException('The provider adjustment ID was replayed with different payment details.');
                }
                return ['created' => false, 'fully_reversed' => $payment['status'] !== 'succeeded'];
            }

            $totals = $this->db->query(
                'SELECT COALESCE(SUM(amount), 0) AS adjusted
                 FROM payment_adjustments WHERE organisation_id = ? AND payment_transaction_id = ?',
                [$organisationId, $paymentTransactionId],
            )->getRowArray();
            $adjustedUnits = $this->amountToUnits((string) $totals['adjusted']) + $this->amountToUnits($amount);
            $paymentUnits = $this->amountToUnits((string) $payment['amount']);
            if ($adjustedUnits > $paymentUnits) {
                throw new DomainException('Cumulative refunds and chargebacks cannot exceed the captured payment amount.');
            }
            $this->db->table('payment_adjustments')->insert([
                'organisation_id' => $organisationId,
                'payment_transaction_id' => $paymentTransactionId,
                'provider' => strtolower($provider),
                'provider_adjustment_id' => $providerAdjustmentId,
                'adjustment_type' => $type,
                'amount' => $amount,
                'currency_id' => $currencyId,
                'effective_at' => $atSql,
                'created_at' => $this->now(),
            ]);
            $adjustmentId = (int) $this->db->insertID();
            $fullyReversed = $adjustedUnits === $paymentUnits;
            if ($fullyReversed) {
                $status = $type === 'chargeback' ? 'chargeback' : 'refunded';
                $this->db->table('payment_transactions')->where('id', $paymentTransactionId)
                    ->where('organisation_id', $organisationId)->update(['status' => $status, 'processed_at' => $atSql]);
                $this->revokePaymentEntitlements($organisationId, $payment, $atSql);
                if ($payment['subscription_id'] !== null) {
                    $this->db->table('subscription_periods')
                        ->where('organisation_id', $organisationId)
                        ->where('subscription_id', (int) $payment['subscription_id'])
                        ->where('payment_transaction_id', $paymentTransactionId)
                        ->update(['status' => 'revoked']);
                }
            }
            $this->appendLifecycleEvent($organisationId, (int) ($payment['subscription_id'] ?? 0),
                'payment_' . $type, $eventKey, [
                    'payment_transaction_id' => $paymentTransactionId,
                    'adjustment_id' => $adjustmentId,
                    'amount' => $amount,
                    'fully_reversed' => $fullyReversed,
                ], $payment['subscription_id'] === null);

            return ['created' => true, 'fully_reversed' => $fullyReversed, 'adjustment_id' => $adjustmentId];
        });
    }

    /**
     * Compare the paid-period ledger with its payment and product entitlements.
     * Findings are persisted as tenant-scoped, deduplicated operational issues.
     */
    public function reconcileSubscription(int $organisationId, int $subscriptionId): array
    {
        if ($organisationId < 1 || $subscriptionId < 1) {
            throw new DomainException('A valid organisation and subscription are required.');
        }
        $subscription = $this->lockSubscription($organisationId, $subscriptionId);
        $periods = $this->db->query(
            'SELECT id, payment_transaction_id, period_start, period_end, status
             FROM subscription_periods WHERE organisation_id = ? AND subscription_id = ? ORDER BY id',
            [$organisationId, $subscriptionId],
        )->getResultArray();
        $issues = [];
        foreach ($periods as $period) {
            $payment = $this->db->query(
                'SELECT status, currency_id FROM payment_transactions
                 WHERE id = ? AND organisation_id = ?',
                [(int) $period['payment_transaction_id'], $organisationId],
            )->getRowArray();
            if ($payment === null || ($payment['status'] !== 'succeeded' && $period['status'] === 'active')
                || ($payment !== null && (int) $payment['currency_id'] !== (int) $subscription['currency_id'])) {
                $issues[] = [
                    'type' => 'period_payment_mismatch',
                    'period_id' => (int) $period['id'],
                    'payment_transaction_id' => (int) $period['payment_transaction_id'],
                ];
            }
            if ($period['status'] === 'active') {
                $missing = $this->db->query(
                    "SELECT si.product_id FROM subscription_items si
                     LEFT JOIN customer_entitlements e
                       ON e.organisation_id = si.organisation_id
                      AND e.product_id = si.product_id
                      AND e.source_type = 'subscription_period'
                      AND e.source_id = ?
                      AND e.status = 'active'
                     WHERE si.organisation_id = ? AND si.subscription_id = ?
                       AND e.id IS NULL",
                    [(int) $period['id'], $organisationId, $subscriptionId],
                )->getResultArray();
                foreach ($missing as $row) {
                    $issues[] = [
                        'type' => 'missing_period_entitlement',
                        'period_id' => (int) $period['id'],
                        'product_id' => (int) $row['product_id'],
                    ];
                }
            }
        }

        foreach ($issues as $issue) {
            $key = hash('sha256', $subscriptionId . ':' . json_encode($issue, JSON_THROW_ON_ERROR));
            $now = $this->now();
            $this->db->query(
                "INSERT INTO billing_reconciliation_issues
                 (organisation_id, subscription_id, payment_transaction_id, issue_key, issue_type,
                  details_json, status, first_detected_at, last_detected_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'open', ?, ?)
                 ON DUPLICATE KEY UPDATE status = 'open', last_detected_at = VALUES(last_detected_at), resolved_at = NULL",
                [
                    $organisationId, $subscriptionId,
                    $issue['payment_transaction_id'] ?? null, $key,
                    $issue['type'], json_encode($issue, JSON_THROW_ON_ERROR), $now, $now,
                ],
            );
        }

        return ['periods_checked' => count($periods), 'issues_found' => count($issues), 'issues' => $issues];
    }

    private function revokePaymentEntitlements(int $organisationId, array $payment, string $at): void
    {
        if ($payment['subscription_id'] !== null) {
            $period = $this->db->table('subscription_periods')->select('id')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', (int) $payment['subscription_id'])
                ->where('payment_transaction_id', (int) $payment['id'])
                ->get()->getRowArray();
            if ($period !== null) {
                $this->db->query(
                    "UPDATE customer_entitlements SET status = 'revoked',
                     ends_at = CASE WHEN ends_at IS NULL OR ends_at > ? THEN ? ELSE ends_at END
                     WHERE organisation_id = ? AND source_type = 'subscription_period'
                       AND source_id = ? AND status = 'active'",
                    [$at, $at, $organisationId, (int) $period['id']],
                );
            }
        }
        if ($payment['order_id'] !== null) {
            $items = $this->db->table('order_items')->select('id')
                ->where('organisation_id', $organisationId)
                ->where('order_id', (int) $payment['order_id'])->get()->getResultArray();
            $ids = array_map(static fn (array $row): int => (int) $row['id'], $items);
            if ($ids !== []) {
                $this->db->query(
                    "UPDATE customer_entitlements SET status = 'revoked',
                     ends_at = CASE WHEN ends_at IS NULL OR ends_at > ? THEN ? ELSE ends_at END
                     WHERE organisation_id = ? AND source_type = 'order_item'
                       AND source_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
                       AND status = 'active'",
                    array_merge([$at, $at, $organisationId], $ids),
                );
            }
        }
    }

    private function amountToUnits(string $amount): int
    {
        if (! preg_match('/^(\\d{1,9})(?:\\.(\\d{1,4}))?$/', $amount, $matches)) {
            throw new DomainException('Payment amounts must be positive decimals with at most four fractional digits.');
        }
        return ((int) $matches[1] * 10000) + (int) str_pad($matches[2] ?? '', 4, '0');
    }

    private function appendLifecycleEvent(
        int $organisationId,
        int $subscriptionId,
        string $type,
        string $eventKey,
        array $payload,
        bool $allowNoSubscription = false,
    ): bool {
        if ($subscriptionId < 1 && ! $allowNoSubscription) {
            throw new DomainException('A subscription is required for this lifecycle event.');
        }
        if ($subscriptionId < 1) {
            return true;
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $existing = $this->db->table('subscription_lifecycle_events')
            ->select('event_type, payload_json')->where('organisation_id', $organisationId)
            ->where('event_key', $eventKey)->get()->getRowArray();
        if ($existing !== null) {
            if ($existing['event_type'] !== $type || $existing['payload_json'] !== $json) {
                throw new DomainException('The lifecycle event key was reused with different content.');
            }
            return false;
        }
        $now = $this->now();
        $this->db->table('subscription_lifecycle_events')->insert([
            'organisation_id' => $organisationId, 'subscription_id' => $subscriptionId,
            'event_type' => $type, 'event_key' => $eventKey, 'payload_json' => $json,
            'occurred_at' => $now, 'created_at' => $now,
        ]);
        return true;
    }

    private function lockSubscription(int $organisationId, int $subscriptionId): array
    {
        $row = $this->db->query(
            'SELECT id, organisation_id, currency_id, status, current_period_end
             FROM subscriptions WHERE id = ? AND organisation_id = ? FOR UPDATE',
            [$subscriptionId, $organisationId],
        )->getRowArray();
        if ($row === null) {
            throw new DomainException('The subscription does not belong to this organisation.');
        }
        return $row;
    }

    private function transaction(callable $callback): mixed
    {
        $this->db->transBegin();
        try {
            $result = $callback();
            $this->commit();
            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function commit(): void
    {
        if (! $this->db->transStatus()) {
            throw new RuntimeException('The billing reliability transaction failed.');
        }
        $this->db->transCommit();
    }

    private function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
