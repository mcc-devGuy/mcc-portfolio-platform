<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\SubscriptionLifecycleService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DomainException;
use RuntimeException;
use Throwable;

/** MySQL integration smoke test for subscription lifecycle and entitlement handling. */
final class SubscriptionLifecycleSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:subscription-lifecycle-smoke';
    protected $description = 'Verify paid subscription periods, cancellation, expiry, audit and tenant isolation.';
    protected $usage = 'platform:subscription-lifecycle-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(5));
        $now = new \DateTimeImmutable();
        $nowSql = $now->format('Y-m-d H:i:s');
        $userId = null;
        $organisationId = null;
        $membershipId = null;
        $subscriptionId = null;
        $paymentId = null;
        $periodId = null;
        $service = new SubscriptionLifecycleService($db);

        try {
            $currency = $db->table('ref_currencies')->select('id')->limit(1)->get()->getRowArray();
            $product = $db->table('products')->select('id')->where('status', 'active')->limit(1)->get()->getRowArray();
            if ($currency === null || $product === null) {
                throw new RuntimeException('Currency or active product reference data is missing.');
            }

            $email = 'subscription-lifecycle-' . $suffix . '@example.test';
            $db->table('platform_users')->insert([
                'email' => $email,
                'email_normalized' => $email,
                'display_name' => 'Subscription Lifecycle Smoke',
                'account_status' => 'active',
                'email_verified_at' => $nowSql,
                'session_version' => 1,
                'created_at' => $nowSql,
                'updated_at' => $nowSql,
            ]);
            $userId = (int) $db->insertID();

            $db->table('organisations')->insert([
                'organisation_type' => 'personal',
                'legal_name' => 'Subscription Lifecycle Smoke ' . $suffix,
                'display_name' => 'Subscription Lifecycle Smoke ' . $suffix,
                'organisation_status' => 'active',
                'created_at' => $nowSql,
                'updated_at' => $nowSql,
            ]);
            $organisationId = (int) $db->insertID();

            $db->table('organisation_memberships')->insert([
                'organisation_id' => $organisationId,
                'user_id' => $userId,
                'membership_status' => 'active',
                'joined_at' => $nowSql,
                'created_at' => $nowSql,
                'updated_at' => $nowSql,
            ]);
            $membershipId = (int) $db->insertID();

            $db->table('subscriptions')->insert([
                'organisation_id' => $organisationId,
                'user_id' => $userId,
                'bundle_id' => null,
                'bundle_price_id' => null,
                'status' => 'pending',
                'currency_id' => (int) $currency['id'],
                'started_at' => null,
                'current_period_start' => null,
                'current_period_end' => null,
                'cancel_at_period_end' => 0,
                'cancelled_at' => null,
                'external_reference' => 'ci-smoke-' . $suffix,
                'created_at' => $nowSql,
                'updated_at' => $nowSql,
            ]);
            $subscriptionId = (int) $db->insertID();

            $db->table('subscription_items')->insert([
                'organisation_id' => $organisationId,
                'subscription_id' => $subscriptionId,
                'product_id' => (int) $product['id'],
                'plan_id' => null,
                'plan_price_id' => null,
                'quantity' => 1,
                'unit_amount' => '12.0000',
                'created_at' => $nowSql,
            ]);

            $db->table('payment_transactions')->insert([
                'organisation_id' => $organisationId,
                'order_id' => null,
                'subscription_id' => $subscriptionId,
                'provider' => 'ci-smoke',
                'provider_reference' => 'subscription-smoke-' . $suffix,
                'idempotency_key' => 'subscription-smoke-' . $suffix,
                'amount' => '12.0000',
                'currency_id' => (int) $currency['id'],
                'status' => 'succeeded',
                'processed_at' => $nowSql,
                'created_at' => $nowSql,
            ]);
            $paymentId = (int) $db->insertID();

            $periodStart = $now->modify('-1 hour');
            $periodEnd = $now->modify('+1 day');
            $eventKey = 'subscription-smoke-period-' . $suffix;
            $first = $service->recordPaidPeriod(
                $organisationId, $subscriptionId, $paymentId, $periodStart, $periodEnd, $eventKey,
            );
            if (! $first['applied'] || $first['granted'] !== 1 || $first['period_id'] < 1) {
                throw new RuntimeException('A succeeded subscription payment did not activate and grant the paid period.');
            }
            $periodId = $first['period_id'];

            $replay = $service->recordPaidPeriod(
                $organisationId, $subscriptionId, $paymentId, $periodStart, $periodEnd, $eventKey,
            );
            if ($replay['applied'] || $replay['granted'] !== 0) {
                throw new RuntimeException('Replaying the paid-period event was not idempotent.');
            }

            $entitlement = $db->table('customer_entitlements')
                ->where('organisation_id', $organisationId)
                ->where('source_type', 'subscription_period')
                ->where('source_id', $periodId)
                ->where('status', 'active')
                ->get()->getRowArray();
            if ($entitlement === null) {
                throw new RuntimeException('The active paid period did not create its product entitlement.');
            }

            if (! $service->scheduleCancellation($organisationId, $subscriptionId, 'subscription-smoke-cancel-' . $suffix)) {
                throw new RuntimeException('Scheduling cancellation at period end failed.');
            }

            $scheduled = $db->table('subscriptions')->select('cancel_at_period_end')
                ->where('id', $subscriptionId)->where('organisation_id', $organisationId)->get()->getRowArray();
            if ($scheduled === null || (int) $scheduled['cancel_at_period_end'] !== 1) {
                throw new RuntimeException('The scheduled cancellation flag was not persisted.');
            }

            try {
                $service->recordPaidPeriod(
                    $organisationId,
                    $subscriptionId,
                    $paymentId,
                    $periodEnd,
                    $periodEnd->modify('+1 month'),
                    'subscription-smoke-blocked-renewal-' . $suffix,
                );
                throw new RuntimeException('A cancellation-scheduled subscription accepted a new billing period.');
            } catch (DomainException) {
                // Expected denial.
            }

            $future = $periodEnd->modify('+1 second');
            if (! $service->expireIfDue(
                $organisationId,
                $subscriptionId,
                'subscription-smoke-expiry-' . $suffix,
                $future,
            )) {
                throw new RuntimeException('The subscription did not expire at the end of its paid period.');
            }

            $state = $db->table('subscriptions')->select('status, cancel_at_period_end')
                ->where('id', $subscriptionId)->where('organisation_id', $organisationId)->get()->getRowArray();
            $revoked = $db->table('customer_entitlements')
                ->where('organisation_id', $organisationId)
                ->where('source_type', 'subscription_period')
                ->where('source_id', $periodId)
                ->where('status', 'revoked')
                ->get()->getRowArray();
            $eventCount = $db->table('subscription_lifecycle_events')
                ->where('organisation_id', $organisationId)
                ->where('subscription_id', $subscriptionId)
                ->countAllResults();
            if ($state === null || $state['status'] !== 'expired'
                || (int) $state['cancel_at_period_end'] !== 0
                || $revoked === null || $eventCount !== 3) {
                throw new RuntimeException('Expiry did not revoke period access and preserve all three lifecycle events.');
            }

            try {
                $service->expireIfDue(
                    $organisationId + 999999,
                    $subscriptionId,
                    'subscription-smoke-cross-tenant-' . $suffix,
                    $future,
                );
                throw new RuntimeException('A subscription was accessed through another organisation boundary.');
            } catch (DomainException) {
                // Expected denial.
            }

            CLI::write('Subscription lifecycle smoke test passed: succeeded-payment gate, period grants, event replay idempotency, scheduled cancellation, renewal blocking, expiry, entitlement revocation, audit history and tenant isolation.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($organisationId !== null) {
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
