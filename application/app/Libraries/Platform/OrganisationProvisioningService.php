<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/**
 * Creates personal or business workspaces using the shared organisation
 * model. The caller must supply an already authenticated platform user ID.
 */
final class OrganisationProvisioningService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function createPersonalWorkspace(
        int $userId,
        string $displayName,
        string $countryCode = 'DE',
        string $localeCode = 'de',
    ): int {
        return $this->createWorkspace(
            $userId,
            $displayName,
            $displayName,
            'personal',
            $countryCode,
            $localeCode,
        );
    }

    public function createBusinessWorkspace(
        int $ownerUserId,
        string $legalName,
        string $displayName,
        string $countryCode = 'DE',
        string $localeCode = 'de',
    ): int {
        return $this->createWorkspace(
            $ownerUserId,
            $legalName,
            $displayName,
            'business',
            $countryCode,
            $localeCode,
        );
    }

    private function createWorkspace(
        int $ownerUserId,
        string $legalName,
        string $displayName,
        string $type,
        string $countryCode,
        string $localeCode,
    ): int {
        $legalName = trim($legalName);
        $displayName = trim($displayName);
        $countryCode = strtoupper(trim($countryCode));
        $localeCode = strtolower(trim($localeCode));

        if ($ownerUserId < 1 || $legalName === '' || $displayName === '') {
            throw new \\InvalidArgumentException('An owner and non-empty organisation names are required.');
        }
        if (! in_array($type, ['personal', 'business'], true)) {
            throw new \\InvalidArgumentException('Unsupported organisation type.');
        }

        $user = $this->db->table('platform_users')
            ->select('id')
            ->where('id', $ownerUserId)
            ->where('account_status', 'active')
            ->where('deleted_at', null)
            ->get()->getRowArray();

        if ($user === null) {
            throw new PlatformAccessDenied('The authenticated platform account is not active.');
        }

        $country = $this->db->table('ref_countries')
            ->select('id')
            ->where('iso2', $countryCode)
            ->where('active', 1)
            ->get()->getRowArray();
        $locale = $this->db->table('ref_locales')
            ->select('id')
            ->where('code', $localeCode)
            ->where('active', 1)
            ->get()->getRowArray();

        if ($country === null || $locale === null) {
            throw new \\InvalidArgumentException('The requested country or locale is not configured.');
        }

        $today = date('Y-m-d');
        $currency = $this->db->table('ref_country_currencies cc')
            ->select('cc.currency_id')
            ->join('ref_currencies c', 'c.id = cc.currency_id')
            ->where('cc.country_id', (int) $country['id'])
            ->where('cc.is_primary', 1)
            ->where('cc.valid_from <=', $today)
            ->groupStart()
                ->where('cc.valid_until', null)
                ->orWhere('cc.valid_until >=', $today)
            ->groupEnd()
            ->where('c.active', 1)
            ->orderBy('cc.valid_from', 'DESC')
            ->get()->getRowArray();

        if ($currency === null) {
            throw new RuntimeException('No active primary currency is configured for this country.');
        }

        $ownerRole = $this->db->table('access_roles')
            ->select('id')
            ->where('role_key', 'organisation_owner')
            ->where('scope_type', 'organisation')
            ->get()->getRowArray();

        if ($ownerRole === null) {
            throw new RuntimeException('The organisation owner role has not been seeded.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();

        try {
            $this->db->table('organisations')->insert([
                'organisation_type' => $type,
                'legal_name' => $legalName,
                'display_name' => $displayName,
                'country_id' => (int) $country['id'],
                'default_locale_id' => (int) $locale['id'],
                'default_currency_id' => (int) $currency['currency_id'],
                'organisation_status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $organisationId = (int) $this->db->insertID();

            $this->db->table('organisation_memberships')->insert([
                'organisation_id' => $organisationId,
                'user_id' => $ownerUserId,
                'membership_status' => 'active',
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $membershipId = (int) $this->db->insertID();

            $this->db->table('membership_roles')->insert([
                'membership_id' => $membershipId,
                'role_id' => (int) $ownerRole['id'],
                'created_at' => $now,
            ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Workspace provisioning failed; transaction marked for rollback.');
            }
            $this->db->transCommit();

            return $organisationId;
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }
}
