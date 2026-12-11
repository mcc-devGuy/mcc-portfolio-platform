<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\FederatedIdentityService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Runs only against the disposable MySQL database used by CI. */
final class PlatformFederatedIdentitySmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:federated-identity-smoke';
    protected $description = 'Smoke-test federated identity challenge, linking and unlinking rules.';
    protected $usage = 'platform:federated-identity-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(6));
        $now = date('Y-m-d H:i:s');
        $users = [];

        try {
            foreach (['local', 'passwordless', 'other'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'display_name' => ucfirst($label) . ' Identity Smoke',
                    'password_hash' => $label === 'local' ? password_hash('SmokePassword!123', PASSWORD_DEFAULT) : null,
                    'account_status' => 'active',
                    'email_verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $users[$label] = (int) $db->insertID();
            }

            $identities = new FederatedIdentityService($db);

            $localChallenge = $identities->createLinkChallenge($users['local'], 'google');
            if ($identities->completeLink(
                $users['local'], 'google', 'google-sub-' . $suffix,
                'local-' . $suffix . '@example.test', true,
                $localChallenge['state'], str_repeat('0', 64),
            )) {
                throw new RuntimeException('An invalid nonce was accepted.');
            }

            if (! $identities->completeLink(
                $users['local'], 'google', 'google-sub-' . $suffix,
                'local-' . $suffix . '@example.test', true,
                $localChallenge['state'], $localChallenge['nonce'],
            )) {
                throw new RuntimeException('A valid provider identity could not be linked.');
            }

            if ($identities->completeLink(
                $users['local'], 'google', 'google-sub-' . $suffix,
                'local-' . $suffix . '@example.test', true,
                $localChallenge['state'], $localChallenge['nonce'],
            )) {
                throw new RuntimeException('A consumed identity challenge was replayed.');
            }

            $otherChallenge = $identities->createLinkChallenge($users['other'], 'google');
            if ($identities->completeLink(
                $users['other'], 'google', 'google-sub-' . $suffix,
                'other-' . $suffix . '@example.test', true,
                $otherChallenge['state'], $otherChallenge['nonce'],
            )) {
                throw new RuntimeException('A provider subject already linked to another account was accepted.');
            }

            $passwordlessChallenge = $identities->createLinkChallenge($users['passwordless'], 'microsoft');
            if (! $identities->completeLink(
                $users['passwordless'], 'microsoft', 'ms-sub-' . $suffix,
                'passwordless-' . $suffix . '@example.test', true,
                $passwordlessChallenge['state'], $passwordlessChallenge['nonce'],
            )) {
                throw new RuntimeException('The passwordless account could not link its first identity.');
            }

            if ($identities->unlinkIdentity($users['passwordless'], 'microsoft')) {
                throw new RuntimeException('The only sign-in method was removed from a passwordless account.');
            }

            $secondChallenge = $identities->createLinkChallenge($users['passwordless'], 'github');
            if (! $identities->completeLink(
                $users['passwordless'], 'github', 'gh-sub-' . $suffix,
                'passwordless-' . $suffix . '@example.test', true,
                $secondChallenge['state'], $secondChallenge['nonce'],
            )) {
                throw new RuntimeException('A second identity could not be linked.');
            }

            if (! $identities->unlinkIdentity($users['passwordless'], 'microsoft')) {
                throw new RuntimeException('An identity could not be unlinked when another sign-in method remained.');
            }

            $entraChallenge = $identities->createLinkChallenge($users['other'], 'microsoft');
            if (! $identities->completeLink(
                $users['other'], 'microsoft', 'entra-sub-' . $suffix,
                'unverified-' . $suffix . '@example.test', false,
                $entraChallenge['state'], $entraChallenge['nonce'],
            )) {
                throw new RuntimeException('An identity without a verified provider email could not be linked.');
            }
            $entraLinked = $identities->listLinkedIdentities($users['other']);
            $entra = array_values(array_filter($entraLinked, static fn (array $identity): bool => $identity['provider'] === 'microsoft'));
            if (count($entra) !== 1 || $entra[0]['email_at_provider'] !== null) {
                throw new RuntimeException('An unverified provider email was stored as trusted metadata.');
            }

            if (! $identities->unlinkIdentity($users['local'], 'google')) {
                throw new RuntimeException('A linked identity could not be unlinked when a local password remained.');
            }

            CLI::write('Federated identity smoke test passed.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($users !== []) {
                $ids = array_values($users);
                $db->table('auth_identity_link_challenges')->whereIn('user_id', $ids)->delete();
                $db->table('user_auth_identities')->whereIn('user_id', $ids)->delete();
                $db->table('platform_users')->whereIn('id', $ids)->delete();
            }
        }
    }
}
