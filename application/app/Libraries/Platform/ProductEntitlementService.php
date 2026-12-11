<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

/**
 * Central product entitlement evaluator.
 *
 * Product access requires both an active product entitlement and the
 * appropriate organisation/partner authorisation path. This service reads
 * the entitlement ledger only; it never creates grants or processes payment.
 */
final class ProductEntitlementService
{
    private readonly AuthorisationService $authorisation;

    public function __construct(private readonly BaseConnection $db)
    {
        $this->authorisation = new AuthorisationService($db);
    }

    public function canAccess(
        TenantContext $context,
        string $productKey,
        ?string $featureKey = null,
        ?DateTimeImmutable $at = null,
    ): bool {
        if ($productKey === '') {
            return false;
        }

        try {
            $this->authorisation->resolveTenantContext($context->userId, $context->organisationId);
        } catch (PlatformAccessDenied) {
            return false;
        }

        $product = $this->activeProduct($productKey);
        if ($product === null) {
            return false;
        }

        $productId = (int) $product['id'];
        if (! $this->authorisation->hasPermission($context, 'product.access', $productId)) {
            return false;
        }

        $featureId = $this->activeFeatureId($productId, $featureKey);
        if ($featureKey !== null && $featureId === null) {
            return false;
        }

        return $this->hasEntitlement(
            (int) $context->organisationId,
            (int) $context->userId,
            $productId,
            $featureId,
            false,
            $featureKey !== null,
            $at,
        );
    }

    public function assertAccess(
        TenantContext $context,
        string $productKey,
        ?string $featureKey = null,
        ?DateTimeImmutable $at = null,
    ): void {
        if (! $this->canAccess($context, $productKey, $featureKey, $at)) {
            throw new PlatformAccessDenied('No active entitlement permits this product access.');
        }
    }

    /**
     * Partner access is a separate path. The partner employee must have an
     * MFA-verified session, an active partner role and a live product grant
     * for this exact client organisation and product. Only organisation-wide
     * client entitlements can be shared with a partner; personal entitlements
     * are never inherited by external partner staff.
     */
    public function canPartnerAccess(
        int $partnerUserId,
        int $partnerOrganisationId,
        int $clientOrganisationId,
        string $productKey,
        string $sessionToken,
        ?string $featureKey = null,
        ?DateTimeImmutable $at = null,
    ): bool {
        if ($partnerUserId < 1 || $partnerOrganisationId < 1 || $clientOrganisationId < 1
            || $partnerOrganisationId === $clientOrganisationId || $productKey === '') {
            return false;
        }

        $product = $this->activeProduct($productKey);
        if ($product === null) {
            return false;
        }

        $productId = (int) $product['id'];
        $featureId = $this->activeFeatureId($productId, $featureKey);
        if ($featureKey !== null && $featureId === null) {
            return false;
        }

        if (! $this->authorisation->canAccessClientOrganisation(
            $partnerUserId,
            $partnerOrganisationId,
            $clientOrganisationId,
            $productId,
            'read',
            $sessionToken,
        )) {
            return false;
        }

        return $this->hasEntitlement(
            $clientOrganisationId,
            null,
            $productId,
            $featureId,
            true,
            $featureKey !== null,
            $at,
        );
    }

    public function assertPartnerAccess(
        int $partnerUserId,
        int $partnerOrganisationId,
        int $clientOrganisationId,
        string $productKey,
        string $sessionToken,
        ?string $featureKey = null,
        ?DateTimeImmutable $at = null,
    ): void {
        if (! $this->canPartnerAccess(
            $partnerUserId,
            $partnerOrganisationId,
            $clientOrganisationId,
            $productKey,
            $sessionToken,
            $featureKey,
            $at,
        )) {
            throw new PlatformAccessDenied('No active client grant and entitlement permit this partner product access.');
        }
    }

    private function activeProduct(string $productKey): ?array
    {
        $product = $this->db->table('products')
            ->select('id')
            ->where('product_key', $productKey)
            ->where('status', 'active')
            ->get()->getRowArray();

        return $product ?: null;
    }

    private function activeFeatureId(int $productId, ?string $featureKey): ?int
    {
        if ($featureKey === null) {
            return null;
        }

        if ($featureKey === '') {
            return null;
        }

        $feature = $this->db->table('product_features')
            ->select('id')
            ->where('product_id', $productId)
            ->where('feature_key', $featureKey)
            ->where('is_active', 1)
            ->get()->getRowArray();

        return $feature === null ? null : (int) $feature['id'];
    }

    private function hasEntitlement(
        int $organisationId,
        ?int $userId,
        int $productId,
        ?int $featureId,
        bool $organisationOnly,
        bool $featureRequested,
        ?DateTimeImmutable $at,
    ): bool {
        $now = ($at ?? new DateTimeImmutable())->format('Y-m-d H:i:s');

        $query = $this->db->table('customer_entitlements')
            ->select('id')
            ->where('organisation_id', $organisationId)
            ->where('product_id', $productId)
            ->where('status', 'active')
            ->where('starts_at <=', $now)
            ->groupStart()
                ->where('ends_at', null)
                ->orWhere('ends_at >', $now)
            ->groupEnd();

        if ($organisationOnly) {
            $query->where('user_id', null);
        } elseif ($userId !== null) {
            $query->groupStart()
                ->where('user_id', null)
                ->orWhere('user_id', $userId)
            ->groupEnd();
        }

        if ($featureRequested && $featureId !== null) {
            $query->groupStart()
                ->where('feature_id', null)
                ->orWhere('feature_id', $featureId)
            ->groupEnd();
        }

        return $query->limit(1)->get()->getRowArray() !== null;
    }
}
