<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\BillingReliabilityService;
use App\Libraries\Platform\SubscriptionLifecycleService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DateTimeImmutable;
use DomainException;
use RuntimeException;
use Throwable;

/** MySQL integration smoke test for billing reliability and reconciliation. */
final class BillingReliabilitySmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:billing-reliability-smoke';
    protected $description = 'Verify trusted event intake, renewal recovery, adjustments and reconciliation.';
    protected $usage = 'platform:billing-reliability-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $billing = new BillingReliabilityService($db);
        $lifecycle = new SubscriptionLifecycleService($db);
        $suffix = bin2hex(random_bytes(5));
        $now = new DateTimeImmutable();
        $nowSql = $now->format('Y-m-d H:i:s');
        $userId = null;
        $organisationId = null;
        $membershipId = null;
        $subscriptionId = null;
        $paymentId = null;
        $failedPaymentId = null;
        $eventIds = [];

        try {
            $currency = $db->table('ref_currencies')->select('id')->limit(1)->get()->getRowArray();
            $product = $db->table('products')->select('id')->limit(1)->get()->getRowArray();
            if ($currency === null || $product === null) {
                throw new RuntimeException('Currency or product reference data is missing.');
            }

            $email = 'billing-reliability-' . $suffix . '@example.test';
            $db->table('platform_users')->insert([
                'email' => $email, 'email_normalized' => $email,
                'display_name' => 'Billing Reliability Smoke', 'account_status' => 'active',
                'email_verified_at' => $nowSql, 'session_version' => 1,
                'created_at' => $nowSql, 'updated_at' => $nowSql,
            ]);
            $userId = (int) $db->insertID();

            $db->table('organisations')->insert([
                'organisation_type' => 'personal',
                'legal_name' => 'Billing Reliability Smoke ' . $suffix,
                'display_name' => 'Billing Reliability Smoke ' . $suffix,
                'organisation_status' => 'active',
                'created_at' => $nowSql, 'updated_at' => $nowSql,
            ]);
            $organisationId = (int) $db->insertID();

            $db->table('organisation_memberships')->insert([
                'organisation_id' => $organisationId, 'user_id' => $userId,
                'membership_status' => 'active', 'joined_at' => $nowSql,
                'created_at' => $nowSql, 'updated_at' => $nowSql,
            ]);
            $membershipId = (int) $db->insertID();

            $db->table('subscriptions')->insert([
                'organisation_id' => $organisationId, 'user_id' => $userId,
                'bundle_id' => null, 'bundle_price_id' => null, 'status' => 'pending',
                'currency_id' => (int) $currency['id'], 'started_at' => null,
                'current_period_start' => null, 'current_period_end' => null,
                'cancel_at_period_end' => 0, 'cancelled_at' => null,
                'external_reference' => 'billing-smoke-' . $suffix,
                'created_at' => $nowSql, 'updated_at' => $nowSql,
            ]);
            $subscriptionId = (int) $db->insertID();

            $db->table('subscription_items')->insert([
                'organisation_id' => $organisationId, 'subscription_id' => $subscriptionId,
                'product_id' => (int) $product['id'], 'plan_id' => null, 'plan_price_id' => null,
                'quantity' => 1, 'unit_amount' => '12.0000', 'created_at' => $nowSql,
            ]);

            $periodStart = $now->modify('-1 day');
            $periodEnd = $now->modify('+1 day');
            $db->table('payment_transactions')->insert([
                'organisation_id' => $organisationId, 'order_id' => null,
                'subscription_id' => $subscriptionId, 'provider' => 'ci-smoke',
                'provider_reference' => 'billing-paid-' . $suffix,
                'idempotency_key' => 'billing-paid-' . $suffix,
                'amount' => '12.0000', 'currency_id' => (int) $currency['id'],
                'status' => 'succeeded', 'processed_at' => $nowSql, 'created_at' => $nowSql,
            ]);
            $paymentId = (int) $db->insertID();

            $paid = $lifecycle->recordPaidPeriod(
                $organisationId, $subscriptionId, $paymentId, $periodStart, $periodEnd,
                'billing-smoke-paid-' . $suffix,
            );
            if (! $paid['applied'] || $paid['granted'] !== 1) {
                throw new RuntimeException('The initial paid subscription period was not provisioned.');
            }

            $db->table('payment_transactions')->insert([
                'organisation_id' => $organisationId, 'order_id' => null,
                'subscription_id' => $subscriptionId, 'provider' => 'ci-smoke',
                'provider_reference' => 'billing-failed-' . $suffix,
                'idempotency_key' => 'billing-failed-' . $suffix,
                'amount' => '12.0000', 'currency_id' => (int) $currency['id'],
                'status' => 'failed', 'processed_at' => $nowSql, 'created_at' => $nowSql,
            ]);
            $failedPaymentId = (int) $db->insertID();

            $event = $billing->registerVerifiedEvent(
                'ci-smoke', 'provider-event-' . $suffix, 'invoice.payment_failed',
                null, null, hash('sha256', 'safe-test-envelope'), $now,
            );
            $eventIds[] = $event['id'];
            $replay = $billing->registerVerifiedEvent(
                'ci-smoke', 'provider-event-' . $suffix, 'invoice.payment_failed',
                null, null, hash('sha256', 'safe-test-envelope'), $now,
            );
            if (! $event['created'] || $replay['created'] || $event['id'] !== $replay['id']) {
                throw new RuntimeException('Provider event replay was not idempotent.');
            }
            $eventClaim = $billing->claimEvent($event['id']);
            if ($eventClaim === null || $billing->claimEvent($event['id']) !== null) {
                throw new RuntimeException('Provider event claiming was not exclusive.');
            }
            $billing->markEventProcessed($event['id'], $eventClaim);
            $billing->markEventProcessed($event['id'], $eventClaim);
            $eventState = $db->table('payment_provider_events')->where('id', $event['id'])->get()->getRowArray();
            if ($eventState['status'] !== 'processed') {
                throw new RuntimeException('A verified provider event did not reach processed state.');
            }

            $failedEvent = $billing->registerVerifiedEvent(
                'ci-smoke', 'provider-event-failed-' . $suffix, 'invoice.payment_failed',
                null, null, hash('sha256', 'safe-failed-envelope'), $now,
            );
            $eventIds[] = $failedEvent['id'];
            $firstFailureClaim = $billing->claimEvent($failedEvent['id']);
            if ($firstFailureClaim === null) {
                throw new RuntimeException('A pending provider event could not be claimed.');
            }
            $billing->markEventFailed($failedEvent['id'], $firstFailureClaim, 'Simulated transient handler failure');
            $retryClaim = $billing->claimEvent($failedEvent['id']);
            if ($retryClaim === null) {
                throw new RuntimeException('A failed provider event could not be reclaimed for retry.');
            }
            try {
                $billing->markEventFailed($failedEvent['id'], $firstFailureClaim, 'Stale worker attempt');
                throw new RuntimeException('A worker with an expired claim token changed the event state.');
            } catch (DomainException) {
                // Expected stale-worker denial.
            }
            $billing->markEventFailed($failedEvent['id'], $retryClaim, 'Simulated retry failure');
            $failedEventState = $db->table('payment_provider_events')->where('id', $failedEvent['id'])->get()->getRowArray();
            if ($failedEventState['status'] !== 'failed' || (int) $failedEventState['attempt_count'] !== 2) {
                throw new RuntimeException('Provider event failure was not retained for operational recovery.');
            }

            $failure = $billing->recordRenewalFailure(
                $organisationId, $subscriptionId, $failedPaymentId, 2,
                'billing-smoke-renewal-failed-' . $suffix, $now->modify('+6 hours'), $now,
            );
            $expectedGrace = $periodEnd->modify('+2 days')->format('Y-m-d H:i:s');
            if ($failure['grace_until'] !== $expectedGrace || $failure['failure_count'] !== 1) {
                throw new RuntimeException('Renewal failure did not apply the configured grace period.');
            }
            $replayedFailure = $billing->recordRenewalFailure(
                $organisationId, $subscriptionId, $failedPaymentId, 2,
                'billing-smoke-renewal-failed-' . $suffix, $now->modify('+6 hours'), $now,
            );
            if (empty($replayedFailure['replayed']) || $replayedFailure['failure_count'] !== 1) {
                throw new RuntimeException('Renewal failure replay incremented the failure count.');
            }

            $graceEntitlement = $db->table('customer_entitlements')
                ->where('organisation_id', $organisationId)
                ->where('source_type', 'subscription_period')->where('source_id', $paid['period_id'])
                ->where('status', 'active')->get()->getRowArray();
            if ($graceEntitlement === null || $graceEntitlement['ends_at'] !== $expectedGrace) {
                throw new RuntimeException('The active period entitlement was not extended to the grace deadline.');
            }

            if (! $billing->expireGraceIfDue(
                $organisationId, $subscriptionId, 'billing-smoke-grace-expired-' . $suffix,
                new DateTimeImmutable($expectedGrace . ' +1 second'),
            )) {
                throw new RuntimeException('An overdue grace period was not expired.');
            }
            $expired = $db->table('subscriptions')->select('status')
                ->where('id', $subscriptionId)->where('organisation_id', $organisationId)->get()->getRowArray();
            $revoked = $db->table('customer_entitlements')
                ->where('organisation_id', $organisationId)
                ->where('source_type', 'subscription_period')->where('source_id', $paid['period_id'])
                ->where('status', 'revoked')->get()->getRowArray();
            if ($expired === null || $expired['status'] !== 'expired' || $revoked === null) {
                throw new RuntimeException('Grace expiry did not expire the subscription and revoke its period entitlement.');
            }

            $adjustment = $billing->recordPaymentAdjustment(
                $organisationId, $paymentId, 'ci-smoke', 'refund-' . $suffix,
                'refund', '12.0000', (int) $currency['id'],
                'billing-smoke-refund-' . $suffix, $now,
            );
            $adjustmentReplay = $billing->recordPaymentAdjustment(
                $organisationId, $paymentId, 'ci-smoke', 'refund-' . $suffix,
                'refund', '12.0000', (int) $currency['id'],
                'billing-smoke-refund-' . $suffix, $now,
            );
            $paymentState = $db->table('payment_transactions')->where('id', $paymentId)->get()->getRowArray();
            if (! $adjustment['created'] || ! $adjustment['fully_reversed']
                || $adjustmentReplay['created'] || $paymentState['status'] !== 'refunded') {
                throw new RuntimeException('A full refund was not recorded idempotently.');
            }

            $reconciliation = $billing->reconcileSubscription($organisationId, $subscriptionId);
            if ($reconciliation['issues_found'] !== 0) {
                throw new RuntimeException('A consistent subscription produced reconciliation issues.');
            }

            CLI::write('Billing reliability smoke test passed: verified-event inbox, event replay, failure handling, configured grace, idempotent renewal recovery, grace expiry, full refund, entitlement revocation and reconciliation.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($organisationId !== null) {
                $db->table('billing_reconciliation_issues')->where('organisation_id', $organisationId)->delete();
                $db->table('payment_adjustments')->where('organisation_id', $organisationId)->delete();
                $db->table('payment_provider_events')->whereIn('id', $eventIds ?: [0])->delete();
                $db->table('subscription_billing_state')->where('organisation_id', $organisationId)->delete();
                $db->table('customer_entitlements')->where('organisation_id', $organisationId)->delete();
                if ($subscriptionId !== null) {
                    $db->table('subscription_lifecycle_events')->where('organisation_id', $organisationId)->where('subscription_id', $subscriptionId)->delete();
                    $db->table('subscription_periods')->where('organisation_id', $organisationId)->where('subscription_id', $subscriptionId)->delete();
                    $db->table('subscription_items')->where('organisation_id', $organisationId)->where('subscription_id', $subscriptionId)->delete();
                }
                $db->table('payment_transactions')->where('organisation_id', $organisationId)->delete();
                if ($subscriptionId !== null) {
                    $db->table('subscriptions')->where('id', $subscriptionId)->where('organisation_id', $organisationId)->delete();
                }
                if ($membershipId !== null) {
                    $db->table('organisation_memberships')->where('id', $membershipId)->delete();
                }
                $db->table('organisations')->where('id', $organisationId)->delete();
            }
            if ($userId !== null) {
                $db->table('platform_users')->where('id', $userId)->delete();
            }
        }
    }
}
