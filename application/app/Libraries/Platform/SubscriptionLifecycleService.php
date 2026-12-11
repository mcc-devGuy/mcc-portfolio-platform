<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Applies trusted subscription lifecycle events to the subscription and
 * entitlement ledgers. It never contacts a payment provider.
 */
final class SubscriptionLifecycleService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * Record a paid billing period and grant the products fixed on
     * subscription_items. The payment must already be confirmed as succeeded.
     *
     * @return array{applied:bool,period_id:int,granted:int}
     */
    public function recordPaidPeriod(
        int $organisationId,
        int $subscriptionId,
        int $paymentTransactionId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
        string $eventKey,
    ): array {
        $this->validateIdentity($organisationId, $subscriptionId, $eventKey);
        if ($paymentTransactionId < 1 || $periodEnd <= $periodStart) {
            throw new DomainException('A valid successful payment and billing period are required.');
        }

        return $this->transaction(function () use (
            $organisationId, $subscriptionId, $paymentTransactionId,
            $periodStart, $periodEnd, $eventKey
        ): array {
            $subscription = $this->lockSubscription($organisationId, $subscriptionId);
            $periodStartValue = $periodStart->format('Y-m-d H:i:s');
            $payload = [
                'payment_transaction_id' => $paymentTransactionId,
                'period_start' => $periodStartValue,
                'period_end' => $periodEnd->format('Y-m-d H:i:s'),
            ];
            if ($this->isDuplicateEvent($organisationId, $subscriptionId, 'period_paid', $eventKey, $payload)) {
                return ['applied' => false, 'period_id' => 0, 'granted' => 0];
            }
            if (! in_array($subscription['status'], ['pending', 'active', 'past_due'], true)
                || (bool) $subscription['cancel_at_period_end']) {
                throw new DomainException('This subscription cannot receive another billing period.');
            }
            if ($subscription['current_period_end'] !== null
                && $periodStartValue < $subscription['current_period_end']) {
                throw new DomainException('A new paid period cannot overlap the current subscription period.');
            }

            $payment = $this->db->query(
                "SELECT id, currency_id FROM payment_transactions
                 WHERE id = ? AND organisation_id = ? AND subscription_id = ? AND status = 'succeeded'
                 FOR UPDATE",
                [$paymentTransactionId, $organisationId, $subscriptionId],
            )->getRowArray();
            if ($payment === null || (int) $payment['currency_id'] !== (int) $subscription['currency_id']) {
                throw new DomainException('A succeeded payment in the subscription currency is required.');
            }

            $items = $this->db->query(
                'SELECT id, product_id FROM subscription_items
                 WHERE organisation_id = ? AND subscription_id = ? ORDER BY id ASC FOR UPDATE',
                [$organisationId, $subscriptionId],
            )->getResultArray();
            if ($items === []) {
                throw new DomainException('A subscription without product items cannot be activated.');
            }

            if (! $this->appendEvent($organisationId, $subscriptionId, 'period_paid', $eventKey, $payload)) {
                return ['applied' => false, 'period_id' => 0, 'granted' => 0];
            }

            $existing = $this->db->query(
                'SELECT id FROM subscription_periods
                 WHERE organisation_id = ? AND subscription_id = ? AND period_start = ? FOR UPDATE',
                [$organisationId, $subscriptionId, $payload['period_start']],
            )->getRowArray();
            if ($existing !== null) {
                throw new DomainException('A billing period already exists for this subscription and start date.');
            }

            $now = $this->now();
            $this->db->table('subscription_periods')->insert([
                'organisation_id' => $organisationId,
                'subscription_id' => $subscriptionId,
                'payment_transaction_id' => $paymentTransactionId,
                'period_start' => $payload['period_start'],
                'period_end' => $payload['period_end'],
                'status' => 'active',
                'created_at' => $now,
            ]);
            $periodId = (int) $this->db->insertID();

            $granted = 0;
            foreach ($items as $item) {
                $this->db->query(
                    "INSERT IGNORE INTO customer_entitlements
                     (organisation_id, user_id, product_id, feature_id, source_type, source_id, status, starts_at, ends_at, created_at)
                     VALUES (?, ?, ?, NULL, 'subscription_period', ?, 'active', ?, ?, ?)",
                    [
                        $organisationId,
                        $subscription['user_id'] === null ? null : (int) $subscription['user_id'],
                        (int) $item['product_id'],
                        $periodId,
                        $payload['period_start'],
                        $payload['period_end'],
                        $now,
                    ],
                );
                $granted += $this->db->affectedRows();
            }

            $this->db->query(
                "UPDATE subscriptions
                 SET status = 'active',
                     started_at = COALESCE(started_at, ?),
                     current_period_start = ?,
                     current_period_end = ?,
                     updated_at = ?
                 WHERE id = ? AND organisation_id = ?",
                [$payload['period_start'], $payload['period_start'], $payload['period_end'], $now, $subscriptionId, $organisationId],
            );
            $this->db->table('subscription_periods')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)
                ->where('status', 'active')
                ->where('period_end <=', $payload['period_start'])
                ->update(['status' => 'ended']);
            $this->db->table('subscription_billing_state')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)
                ->update([
                    'failure_count' => 0,
                    'grace_until' => null,
                    'next_retry_at' => null,
                    'updated_at' => $now,
                ]);

            return ['applied' => true, 'period_id' => $periodId, 'granted' => $granted];
        });
    }

    public function scheduleCancellation(int $organisationId, int $subscriptionId, string $eventKey): bool
    {
        $this->validateIdentity($organisationId, $subscriptionId, $eventKey);

        return $this->transaction(function () use ($organisationId, $subscriptionId, $eventKey): bool {
            $subscription = $this->lockSubscription($organisationId, $subscriptionId);
            if ($subscription['status'] !== 'active') {
                throw new DomainException('Only an active subscription can be scheduled for cancellation.');
            }
            if ((bool) $subscription['cancel_at_period_end']) {
                return false;
            }
            if (! $this->appendEvent($organisationId, $subscriptionId, 'cancellation_scheduled', $eventKey, [
                'effective_at' => $subscription['current_period_end'],
            ])) {
                return false;
            }

            $this->db->query(
                'UPDATE subscriptions SET cancel_at_period_end = 1, updated_at = ?
                 WHERE id = ? AND organisation_id = ?',
                [$this->now(), $subscriptionId, $organisationId],
            );
            return true;
        });
    }

    public function cancelImmediately(
        int $organisationId,
        int $subscriptionId,
        string $eventKey,
        ?DateTimeImmutable $occurredAt = null,
    ): bool {
        $this->validateIdentity($organisationId, $subscriptionId, $eventKey);
        $at = ($occurredAt ?? new DateTimeImmutable())->format('Y-m-d H:i:s');

        return $this->transaction(function () use ($organisationId, $subscriptionId, $eventKey, $at): bool {
            $subscription = $this->lockSubscription($organisationId, $subscriptionId);
            if (in_array($subscription['status'], ['cancelled', 'expired'], true)) {
                return false;
            }
            if (! $this->appendEvent($organisationId, $subscriptionId, 'cancelled_immediately', $eventKey, [
                'effective_at' => $at,
            ])) {
                return false;
            }

            $this->db->query(
                "UPDATE subscriptions
                 SET status = 'cancelled', cancel_at_period_end = 0, cancelled_at = ?, updated_at = ?
                 WHERE id = ? AND organisation_id = ?",
                [$at, $this->now(), $subscriptionId, $organisationId],
            );
            $this->revokePeriodEntitlements($organisationId, $subscriptionId, $at);
            $this->db->table('subscription_periods')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)
                ->where('status', 'active')
                ->update(['status' => 'revoked']);
            return true;
        });
    }

    /**
     * Expire a subscription only when its paid period has ended. Scheduled
     * cancellations end at the same boundary; no automatic grace period is
     * assumed for an unpaid renewal.
     */
    public function expireIfDue(
        int $organisationId,
        int $subscriptionId,
        string $eventKey,
        ?DateTimeImmutable $at = null,
    ): bool {
        $this->validateIdentity($organisationId, $subscriptionId, $eventKey);
        $effectiveAt = ($at ?? new DateTimeImmutable())->format('Y-m-d H:i:s');

        return $this->transaction(function () use ($organisationId, $subscriptionId, $eventKey, $effectiveAt): bool {
            $subscription = $this->lockSubscription($organisationId, $subscriptionId);
            if (! in_array($subscription['status'], ['active', 'past_due'], true)
                || $subscription['current_period_end'] === null
                || $subscription['current_period_end'] > $effectiveAt) {
                return false;
            }
            if (! $this->appendEvent($organisationId, $subscriptionId, 'period_expired', $eventKey, [
                'effective_at' => $effectiveAt,
                'cancel_at_period_end' => (bool) $subscription['cancel_at_period_end'],
            ])) {
                return false;
            }

            $this->db->query(
                "UPDATE subscriptions SET status = 'expired', cancel_at_period_end = 0, updated_at = ?
                 WHERE id = ? AND organisation_id = ?",
                [$this->now(), $subscriptionId, $organisationId],
            );
            $this->revokePeriodEntitlements($organisationId, $subscriptionId, $effectiveAt);
            $this->db->table('subscription_periods')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)
                ->where('status', 'active')
                ->update(['status' => 'ended']);
            return true;
        });
    }

    private function revokePeriodEntitlements(int $organisationId, int $subscriptionId, string $at): void
    {
        $periods = $this->db->table('subscription_periods')
            ->select('id')
            ->where('organisation_id', $organisationId)
            ->where('subscription_id', $subscriptionId)
            ->get()->getResultArray();
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $periods);
        if ($ids === []) {
            return;
        }

        $this->db->query(
            "UPDATE customer_entitlements
             SET status = 'revoked',
                 ends_at = CASE WHEN ends_at IS NULL OR ends_at > ? THEN ? ELSE ends_at END
             WHERE organisation_id = ? AND source_type = 'subscription_period'
               AND source_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
               AND status = 'active'",
            array_merge([$at, $at, $organisationId], $ids),
        );
    }

    private function isDuplicateEvent(
        int $organisationId,
        int $subscriptionId,
        string $type,
        string $eventKey,
        array $payload,
    ): bool {
        $existing = $this->db->table('subscription_lifecycle_events')
            ->select('subscription_id, event_type, payload_json')
            ->where('organisation_id', $organisationId)
            ->where('event_key', $eventKey)
            ->get()->getRowArray();
        if ($existing === null) {
            return false;
        }

        $existingPayload = json_decode((string) $existing['payload_json'], true);
        if ((int) $existing['subscription_id'] !== $subscriptionId
            || $existing['event_type'] !== $type
            || $existingPayload !== $payload) {
            throw new DomainException('The lifecycle event key has already been used for a different event.');
        }

        return true;
    }

    private function appendEvent(
        int $organisationId,
        int $subscriptionId,
        string $type,
        string $eventKey,
        array $payload,
    ): bool {
        $now = $this->now();
        $this->db->query(
            'INSERT IGNORE INTO subscription_lifecycle_events
             (organisation_id, subscription_id, event_type, event_key, payload_json, occurred_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $organisationId,
                $subscriptionId,
                $type,
                $eventKey,
                json_encode($payload, JSON_THROW_ON_ERROR),
                $now,
                $now,
            ],
        );
        return $this->db->affectedRows() === 1;
    }

    private function lockSubscription(int $organisationId, int $subscriptionId): array
    {
        $row = $this->db->query(
            'SELECT id, organisation_id, user_id, currency_id, status, current_period_start,
                    current_period_end, cancel_at_period_end
             FROM subscriptions WHERE id = ? AND organisation_id = ? FOR UPDATE',
            [$subscriptionId, $organisationId],
        )->getRowArray();
        if ($row === null) {
            throw new DomainException('The subscription does not belong to this organisation.');
        }
        return $row;
    }

    private function validateIdentity(int $organisationId, int $subscriptionId, string $eventKey): void
    {
        if ($organisationId < 1 || $subscriptionId < 1 || trim($eventKey) === '' || strlen($eventKey) > 120) {
            throw new DomainException('A valid organisation, subscription and lifecycle event key are required.');
        }
    }

    private function transaction(callable $callback): mixed
    {
        $this->db->transBegin();
        try {
            $result = $callback();
            if (! $this->db->transStatus()) {
                throw new RuntimeException('The subscription lifecycle transaction failed.');
            }
            $this->db->transCommit();
            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
