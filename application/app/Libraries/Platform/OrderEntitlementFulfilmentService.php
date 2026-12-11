<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Issues product entitlements from verified, paid, one-time customer orders.
 *
 * Payment processing is deliberately outside this service. A payment must
 * already exist in the ledger with status "succeeded", and the order must
 * already be marked "paid" by a trusted payment/reconciliation workflow.
 */
final class OrderEntitlementFulfilmentService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @return array{issued:int,already_issued:int,skipped:int}
     */
    public function fulfilPaidOrder(int $organisationId, int $orderId): array
    {
        if ($organisationId < 1 || $orderId < 1) {
            throw new DomainException('A valid organisation and order are required.');
        }

        $this->db->transBegin();

        try {
            $order = $this->db->query(
                'SELECT id, organisation_id, user_id, status, placed_at
                 FROM customer_orders
                 WHERE id = ? AND organisation_id = ?
                 FOR UPDATE',
                [$orderId, $organisationId],
            )->getRowArray();

            if ($order === null) {
                throw new DomainException('The order does not belong to this organisation.');
            }

            if ($order['status'] !== 'paid') {
                throw new DomainException('Only orders marked paid can be fulfilled.');
            }

            $payment = $this->db->query(
                "SELECT id
                 FROM payment_transactions
                 WHERE organisation_id = ? AND order_id = ? AND status = 'succeeded'
                 LIMIT 1
                 FOR UPDATE",
                [$organisationId, $orderId],
            )->getRowArray();

            if ($payment === null) {
                throw new DomainException('A succeeded payment transaction is required before fulfilment.');
            }

            $items = $this->db->query(
                'SELECT id, product_id, plan_id, bundle_id, bundle_price_id, entitlement_snapshot_json
                 FROM order_items
                 WHERE organisation_id = ? AND order_id = ?
                 ORDER BY id ASC
                 FOR UPDATE',
                [$organisationId, $orderId],
            )->getResultArray();

            if ($items === []) {
                throw new DomainException('The order has no fulfilable items.');
            }

            $issued = 0;
            $alreadyIssued = 0;
            $skipped = 0;

            foreach ($items as $item) {
                $products = $this->resolveOneTimeProducts($item, $order['placed_at']);
                if ($products === []) {
                    $skipped++;
                    continue;
                }

                foreach ($products as $productId) {
                    $existing = $this->db->table('customer_entitlements')
                        ->select('id')
                        ->where('organisation_id', $organisationId)
                        ->where('source_type', 'order_item')
                        ->where('source_id', (int) $item['id'])
                        ->where('product_id', $productId)
                        ->get()->getRowArray();

                    if ($existing !== null) {
                        $alreadyIssued++;
                        continue;
                    }

                    $timestamp = date('Y-m-d H:i:s');
                    $this->db->query(
                        'INSERT IGNORE INTO customer_entitlements
                         (organisation_id, user_id, product_id, feature_id, source_type, source_id, status, starts_at, ends_at, created_at)
                         VALUES (?, ?, ?, NULL, ?, ?, ?, ?, NULL, ?)',
                        [
                            $organisationId,
                            $order['user_id'] === null ? null : (int) $order['user_id'],
                            $productId,
                            'order_item',
                            (int) $item['id'],
                            'active',
                            $timestamp,
                            $timestamp,
                        ],
                    );

                    if ($this->db->affectedRows() === 1) {
                        $issued++;
                    } else {
                        $alreadyIssued++;
                    }
                }
            }

            if (! $this->db->transStatus()) {
                throw new RuntimeException('The entitlement fulfilment transaction failed.');
            }

            $this->db->transCommit();

            return [
                'issued' => $issued,
                'already_issued' => $alreadyIssued,
                'skipped' => $skipped,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Return product IDs only for one-time items. Subscription items are
     * deliberately left to a separate subscription lifecycle workflow.
     *
     * @return list<int>
     */
    private function resolveOneTimeProducts(array $item, ?string $orderPlacedAt): array
    {
        if ($item['bundle_id'] !== null) {
            if ($item['bundle_price_id'] === null) {
                throw new DomainException('A bundle order item must reference its price snapshot.');
            }

            $bundle = $this->db->table('product_bundles')
                ->select('id')
                ->where('id', (int) $item['bundle_id'])
                ->get()->getRowArray();
            if ($bundle === null) {
                throw new DomainException('The ordered bundle no longer exists.');
            }

            $price = $this->db->table('bundle_prices')
                ->select('id, bundle_id, billing_interval, valid_from, valid_until')
                ->where('id', (int) $item['bundle_price_id'])
                ->where('bundle_id', (int) $item['bundle_id'])
                ->get()->getRowArray();

            if ($price === null || $price['billing_interval'] !== 'one_time') {
                return [];
            }
            if ($orderPlacedAt === null
                || $price['valid_from'] > $orderPlacedAt
                || ($price['valid_until'] !== null && $price['valid_until'] <= $orderPlacedAt)) {
                throw new DomainException('The bundle price was not valid when the order was placed.');
            }

            // Bundle membership can change after purchase. Fulfil only the
            // immutable product list captured on the order item at checkout.
            if ($item['entitlement_snapshot_json'] === null) {
                throw new DomainException('The bundle order item is missing its entitlement composition snapshot.');
            }

            try {
                $snapshot = json_decode($item['entitlement_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
            } catch (\\JsonException $e) {
                throw new DomainException('The bundle entitlement snapshot is invalid.', 0, $e);
            }

            if (! is_array($snapshot) || ! array_is_list($snapshot) || $snapshot === []) {
                throw new DomainException('The bundle entitlement snapshot must be a non-empty product ID list.');
            }

            $productIds = [];
            foreach ($snapshot as $snapshotProductId) {
                if (! is_int($snapshotProductId) || $snapshotProductId < 1) {
                    throw new DomainException('The bundle entitlement snapshot contains an invalid product ID.');
                }
                $productIds[] = $snapshotProductId;
            }

            $productIds = array_values(array_unique($productIds));
            $existingProducts = $this->db->table('products')
                ->select('id')
                ->whereIn('id', $productIds)
                ->get()->getResultArray();
            if (count($existingProducts) !== count($productIds)) {
                throw new DomainException('The bundle entitlement snapshot references a missing product.');
            }

            return array_values(array_unique($productIds));
        }

        $productId = $item['product_id'] === null ? null : (int) $item['product_id'];
        if ($item['plan_id'] !== null) {
            $plan = $this->db->table('product_plans')
                ->select('product_id, billing_model, is_active')
                ->where('id', (int) $item['plan_id'])
                ->get()->getRowArray();

            if ($plan === null || ! $plan['is_active']) {
                throw new DomainException('The ordered product plan is missing or inactive.');
            }
            if ($productId !== null && $productId !== (int) $plan['product_id']) {
                throw new DomainException('The ordered product and plan do not match.');
            }
            if ($plan['billing_model'] === 'subscription') {
                return [];
            }
            if ($item['plan_price_id'] === null) {
                throw new DomainException('A plan-backed order item must retain its plan price snapshot.');
            }
            if ($item['plan_price_id'] !== null) {
                $price = $this->db->table('plan_prices')
                    ->select('id, plan_id, billing_interval, is_active, valid_from, valid_until')
                    ->where('id', (int) $item['plan_price_id'])
                    ->where('plan_id', (int) $item['plan_id'])
                    ->get()->getRowArray();
                if ($price === null || $price['billing_interval'] !== 'one_time'
                    || $orderPlacedAt === null
                    || $price['valid_from'] > $orderPlacedAt
                    || ($price['valid_until'] !== null && $price['valid_until'] <= $orderPlacedAt)) {
                    throw new DomainException('The ordered plan price is invalid for one-time fulfilment.');
                }
            }
            $productId = (int) $plan['product_id'];
        }

        if ($productId === null) {
            throw new DomainException('The order item does not identify a product or bundle.');
        }

        return [$productId];
    }
}
