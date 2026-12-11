<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\OrderEntitlementFulfilmentService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DomainException;
use RuntimeException;
use Throwable;

/** MySQL integration smoke test for paid-order entitlement fulfilment. */
final class OrderEntitlementFulfilmentSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:order-entitlement-smoke';
    protected $description = 'Verify paid-order entitlement fulfilment, bundle expansion and idempotency.';
    protected $usage = 'platform:order-entitlement-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(5));
        $now = date('Y-m-d H:i:s');
        $userId = null;
        $organisationId = null;
        $membershipId = null;
        $bundleId = null;
        $bundlePriceId = null;
        $paidOrderId = null;
        $unpaidOrderId = null;
        $unpaidNoPaymentOrderId = null;
        $paymentId = null;
        $orderItemIds = [];
        $service = new OrderEntitlementFulfilmentService($db);

        try {
            $currency = $db->table('ref_currencies')->select('id')->limit(1)->get()->getRowArray();
            if ($currency === null) {
                throw new RuntimeException('Reference currency data is missing.');
            }

            $email = 'order-entitlement-' . $suffix . '@example.test';
            $db->table('platform_users')->insert([
                'email' => $email,
                'email_normalized' => $email,
                'display_name' => 'Order Entitlement Smoke',
                'account_status' => 'active',
                'email_verified_at' => $now,
                'session_version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $userId = (int) $db->insertID();

            $db->table('organisations')->insert([
                'organisation_type' => 'personal',
                'legal_name' => 'Order Entitlement Smoke ' . $suffix,
                'display_name' => 'Order Entitlement Smoke ' . $suffix,
                'organisation_status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $organisationId = (int) $db->insertID();

            $db->table('organisation_memberships')->insert([
                'organisation_id' => $organisationId,
                'user_id' => $userId,
                'membership_status' => 'active',
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $membershipId = (int) $db->insertID();

            $products = $db->table('products')->select('id, product_key')
                ->whereIn('product_key', ['fristenpilot', 'e_rechnung'])
                ->get()->getResultArray();
            $productIds = [];
            foreach ($products as $product) {
                $productIds[$product['product_key']] = (int) $product['id'];
            }
            if (! isset($productIds['fristenpilot'], $productIds['e_rechnung'])) {
                throw new RuntimeException('Required product reference rows are missing.');
            }

            $db->table('product_bundles')->insert([
                'bundle_key' => 'smoke-' . $suffix,
                'name' => 'Entitlement Smoke Bundle',
                'description' => 'Temporary bundle for CI integration test.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $bundleId = (int) $db->insertID();

            $db->table('bundle_items')->insert([
                'bundle_id' => $bundleId,
                'product_id' => $productIds['e_rechnung'],
                'plan_id' => null,
                'created_at' => $now,
            ]);

            $db->table('bundle_prices')->insert([
                'bundle_id' => $bundleId,
                'currency_id' => (int) $currency['id'],
                'amount' => '10.0000',
                'billing_interval' => 'one_time',
                'interval_count' => 1,
                'tax_treatment' => 'to_be_determined',
                'valid_from' => date('Y-m-d H:i:s', time() - 60),
                'valid_until' => null,
                'is_active' => true,
                'created_at' => $now,
            ]);
            $bundlePriceId = (int) $db->insertID();

            $db->table('customer_orders')->insert([
                'order_number' => 'SMOKE-' . strtoupper($suffix) . '-PAID',
                'organisation_id' => $organisationId,
                'user_id' => $userId,
                'currency_id' => (int) $currency['id'],
                'status' => 'paid',
                'subtotal' => '20.0000',
                'tax_total' => '0.0000',
                'grand_total' => '20.0000',
                'placed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $paidOrderId = (int) $db->insertID();

            $db->table('order_items')->insert([
                'organisation_id' => $organisationId,
                'order_id' => $paidOrderId,
                'product_id' => $productIds['fristenpilot'],
                'plan_id' => null,
                'bundle_id' => null,
                'plan_price_id' => null,
                'bundle_price_id' => null,
                'item_description' => 'Smoke direct product',
                'quantity' => 1,
                'unit_amount' => '10.0000',
                'tax_rate' => '0.0000',
                'tax_category' => 'unspecified',
                'tax_amount' => '0.0000',
                'line_total' => '10.0000',
                'created_at' => $now,
            ]);
            $orderItemIds[] = (int) $db->insertID();

            $db->table('order_items')->insert([
                'organisation_id' => $organisationId,
                'order_id' => $paidOrderId,
                'product_id' => null,
                'plan_id' => null,
                'bundle_id' => $bundleId,
                'plan_price_id' => null,
                'bundle_price_id' => $bundlePriceId,
                'entitlement_snapshot_json' => json_encode([$productIds['e_rechnung']], JSON_THROW_ON_ERROR),
                'item_description' => 'Smoke bundle',
                'quantity' => 1,
                'unit_amount' => '10.0000',
                'tax_rate' => '0.0000',
                'tax_category' => 'unspecified',
                'tax_amount' => '0.0000',
                'line_total' => '10.0000',
                'created_at' => $now,
            ]);
            $orderItemIds[] = (int) $db->insertID();

            $db->table('payment_transactions')->insert([
                'organisation_id' => $organisationId,
                'order_id' => $paidOrderId,
                'subscription_id' => null,
                'provider' => 'ci-smoke',
                'provider_reference' => 'smoke-' . $suffix,
                'idempotency_key' => 'smoke-' . $suffix,
                'amount' => '20.0000',
                'currency_id' => (int) $currency['id'],
                'status' => 'succeeded',
                'processed_at' => $now,
                'created_at' => $now,
            ]);
            $paymentId = (int) $db->insertID();

            $first = $service->fulfilPaidOrder($organisationId, $paidOrderId);
            if ($first !== ['issued' => 2, 'already_issued' => 0, 'skipped' => 0]) {
                throw new RuntimeException('The first fulfilment did not issue exactly two product entitlements.');
            }

            $second = $service->fulfilPaidOrder($organisationId, $paidOrderId);
            if ($second !== ['issued' => 0, 'already_issued' => 2, 'skipped' => 0]) {
                throw new RuntimeException('Replaying fulfilment did not remain idempotent.');
            }

            $count = $db->table('customer_entitlements')
                ->where('organisation_id', $organisationId)
                ->where('source_type', 'order_item')
                ->whereIn('source_id', $orderItemIds)
                ->countAllResults();
            if ($count !== 2) {
                throw new RuntimeException('The entitlement ledger contains an unexpected number of issued rows.');
            }

            $db->table('customer_orders')->insert([
                'order_number' => 'SMOKE-' . strtoupper($suffix) . '-UNPAID',
                'organisation_id' => $organisationId,
                'user_id' => $userId,
                'currency_id' => (int) $currency['id'],
                'status' => 'pending',
                'subtotal' => '1.0000',
                'tax_total' => '0.0000',
                'grand_total' => '1.0000',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $unpaidOrderId = (int) $db->insertID();

            try {
                $service->fulfilPaidOrder($organisationId, $unpaidOrderId);
                throw new RuntimeException('An unpaid order was fulfilled.');
            } catch (DomainException) {
                // Expected denial.
            }

            $db->table('customer_orders')->insert([
                'order_number' => 'SMOKE-' . strtoupper($suffix) . '-NO-PAYMENT',
                'organisation_id' => $organisationId,
                'user_id' => $userId,
                'currency_id' => (int) $currency['id'],
                'status' => 'paid',
                'subtotal' => '1.0000',
                'tax_total' => '0.0000',
                'grand_total' => '1.0000',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $unpaidNoPaymentOrderId = (int) $db->insertID();

            try {
                $service->fulfilPaidOrder($organisationId, $unpaidNoPaymentOrderId);
                throw new RuntimeException('An order without a successful payment was fulfilled.');
            } catch (DomainException) {
                // Expected denial.
            }

            try {
                $service->fulfilPaidOrder($organisationId + 999999, $paidOrderId);
                throw new RuntimeException('An order was fulfilled through a different organisation boundary.');
            } catch (DomainException) {
                // Expected denial.
            }

            CLI::write('Order entitlement smoke test passed: paid-order verification, direct products, bundle expansion, replay idempotency, unpaid rejection and tenant isolation.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($organisationId !== null) {
                $db->table('customer_entitlements')->where('organisation_id', $organisationId)->delete();
                $db->table('payment_transactions')->where('organisation_id', $organisationId)->delete();
                $db->table('order_items')->where('organisation_id', $organisationId)->delete();
                if ($unpaidNoPaymentOrderId !== null) {
                    $db->table('customer_orders')->where('id', $unpaidNoPaymentOrderId)->delete();
                }
                if ($unpaidOrderId !== null) {
                    $db->table('customer_orders')->where('id', $unpaidOrderId)->delete();
                }
                if ($paidOrderId !== null) {
                    $db->table('customer_orders')->where('id', $paidOrderId)->delete();
                }
            }
            if ($bundlePriceId !== null) {
                $db->table('bundle_prices')->where('id', $bundlePriceId)->delete();
            }
            if ($bundleId !== null) {
                $db->table('bundle_items')->where('bundle_id', $bundleId)->delete();
                $db->table('product_bundles')->where('id', $bundleId)->delete();
            }
            if ($membershipId !== null) {
                $db->table('organisation_memberships')->where('id', $membershipId)->delete();
            }
            if ($organisationId !== null) {
                $db->table('organisations')->where('id', $organisationId)->delete();
            }
            if ($userId !== null) {
                $db->table('platform_users')->where('id', $userId)->delete();
            }
        }
    }
}
