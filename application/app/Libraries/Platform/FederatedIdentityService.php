<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

/**
 * Provider-neutral identity-linking rules.
 *
 * The caller MUST pass claims only after an OIDC adapter has validated the
 * signature, issuer, audience, expiry, nonce and provider-specific requirements.
 */
final class FederatedIdentityService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * Create short-lived state and nonce values for an authenticated link flow.
     *
     * Store only their hashes. The caller returns the raw values to the OIDC
     * adapter and must bind the callback to the same authenticated session.
     *
     * @return array{state:string,nonce:string,expires_at:string}
     */
    public function createLinkChallenge(int $userId, string $provider): array
    {
        $provider = $this->normaliseProvider($provider);
        $this->assertActiveUser($userId);

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $expires = date('Y-m-d H:i:s', time() + 600);

        $this->db->table('auth_identity_link_challenges')->insert([
            'user_id' => $userId,
            'provider' => $provider,
            'state_hash' => hash('sha256', $state),
            'nonce_hash' => hash('sha256', $nonce),
            'expires_at' => $expires,
            'created_at' => $now,
        ]);

        if ($this->db->transStatus() === false) {
            throw new RuntimeException('The identity-link challenge could not be created.');
        }

        return ['state' => $state, 'nonce' => $nonce, 'expires_at' => $expires];
    }

    /**
     * Complete a link only with claims already cryptographically validated by
     * a trusted provider adapter. Email similarity alone never links accounts.
     */
    public function completeLink(
        int $userId,
        string $provider,
        string $subject,
        ?string $providerEmail,
        bool $emailVerified,
        string $state,
        string $nonce,
    ): bool {
        $provider = $this->normaliseProvider($provider);
        $subject = trim($subject);
        if ($userId < 1 || $subject === '' || strlen($subject) > 255
            || ! preg_match('/^[a-f0-9]{64}$/', $state)
            || ! preg_match('/^[a-f0-9]{64}$/', $nonce)
        ) {
            return false;
        }

        $this->assertActiveUser($userId);
        $now = date('Y-m-d H:i:s');
        // Provider email is retained only when the provider explicitly verified it.
        $email = ! $emailVerified || $providerEmail === null
            ? null
            : mb_strtolower(trim($providerEmail), 'UTF-8');
        if ($email !== null && ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL))) {
            return false;
        }

        $this->db->transBegin();
        try {
            $challenge = $this->db->query(
                'SELECT id, nonce_hash FROM auth_identity_link_challenges
                 WHERE user_id = ? AND provider = ? AND state_hash = ?
                   AND used_at IS NULL AND expires_at > ?
                 FOR UPDATE',
                [$userId, $provider, hash('sha256', $state), $now],
            )->getRowArray();

            if ($challenge === null || ! hash_equals($challenge['nonce_hash'], hash('sha256', $nonce))) {
                $this->db->transRollback();
                return false;
            }

            $existingSubject = $this->db->table('user_auth_identities')
                ->where('provider', $provider)->where('provider_subject', $subject)
                ->get()->getRowArray();
            if ($existingSubject !== null) {
                $this->db->transRollback();
                return false;
            }

            $existingProvider = $this->db->table('user_auth_identities')
                ->where('user_id', $userId)->where('provider', $provider)
                ->get()->getRowArray();
            if ($existingProvider !== null) {
                $this->db->transRollback();
                return false;
            }

            $this->db->table('user_auth_identities')->insert([
                'user_id' => $userId,
                'provider' => $provider,
                'provider_subject' => $subject,
                'email_at_provider' => $email,
                'linked_at' => $now,
                'last_authenticated_at' => $now,
                'created_at' => $now,
            ]);
            $this->db->table('auth_identity_link_challenges')->where('id', (int) $challenge['id'])
                ->update(['used_at' => $now]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The external identity could not be linked.');
            }
            $this->db->transCommit();
            return true;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Resolve an already-linked identity to an active platform account.
     * The provider+subject pair is the sole lookup key; email is never consulted.
     */
    public function authenticateLinkedIdentity(string $provider, string $subject): ?int
    {
        $provider = $this->normaliseProvider($provider);
        $subject = trim($subject);
        if ($subject === '' || strlen($subject) > 255) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $identity = $this->db->query(
                'SELECT i.id AS identity_id, i.user_id
                 FROM user_auth_identities i
                 INNER JOIN platform_users u ON u.id = i.user_id
                 WHERE i.provider = ? AND i.provider_subject = ?
                   AND u.account_status = ? AND u.deleted_at IS NULL
                 FOR UPDATE',
                [$provider, $subject, 'active'],
            )->getRowArray();

            if ($identity === null) {
                $this->db->transRollback();
                return null;
            }

            $this->db->table('user_auth_identities')
                ->where('id', (int) $identity['identity_id'])
                ->update(['last_authenticated_at' => $now]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The federated sign-in could not be recorded.');
            }
            $this->db->transCommit();
            return (int) $identity['user_id'];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @return list<array{provider:string,email_at_provider:?string,linked_at:string,last_authenticated_at:?string}> */
    public function listLinkedIdentities(int $userId): array
    {
        $this->assertActiveUser($userId);
        return $this->db->table('user_auth_identities')
            ->select('provider, email_at_provider, linked_at, last_authenticated_at')
            ->where('user_id', $userId)->orderBy('provider', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * An identity cannot be removed if it is the user's only remaining
     * authentication method and no local password is configured.
     */
    public function unlinkIdentity(int $userId, string $provider): bool
    {
        $provider = $this->normaliseProvider($provider);
        $this->assertActiveUser($userId);
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $user = $this->db->query(
                'SELECT id, password_hash FROM platform_users WHERE id = ? AND account_status = ? AND deleted_at IS NULL FOR UPDATE',
                [$userId, 'active'],
            )->getRowArray();
            if ($user === null) {
                $this->db->transRollback();
                return false;
            }

            $identity = $this->db->table('user_auth_identities')
                ->where('user_id', $userId)->where('provider', $provider)
                ->get()->getRowArray();
            if ($identity === null) {
                $this->db->transRollback();
                return false;
            }

            $count = $this->db->table('user_auth_identities')->where('user_id', $userId)->countAllResults();
            $hasPassword = is_string($user['password_hash']) && $user['password_hash'] !== '';
            if (! $hasPassword && $count <= 1) {
                $this->db->transRollback();
                return false;
            }

            $this->db->table('user_auth_identities')->where('id', (int) $identity['id'])->delete();
            // Removing a sign-in identity invalidates every existing session so
            // the removed provider cannot remain an implicit trust path.
            $this->db->table('platform_user_sessions')->where('user_id', $userId)
                ->where('revoked_at', null)->update(['revoked_at' => $now]);
            $this->db->table('platform_users')->where('id', $userId)
                ->set('session_version', 'session_version + 1', false)
                ->update(['updated_at' => $now]);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The identity unlink could not revoke existing sessions.');
            }
            $this->db->transCommit();
            return true;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function assertActiveUser(int $userId): void
    {
        if ($userId < 1 || $this->db->table('platform_users')->where('id', $userId)
            ->where('account_status', 'active')->where('deleted_at', null)->countAllResults() !== 1) {
            throw new RuntimeException('An active platform account is required.');
        }
    }

    private function normaliseProvider(string $provider): string
    {
        $provider = strtolower(trim($provider));
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{1,39}$/', $provider)) {
            throw new \InvalidArgumentException('Invalid identity provider key.');
        }
        return $provider;
    }
}
