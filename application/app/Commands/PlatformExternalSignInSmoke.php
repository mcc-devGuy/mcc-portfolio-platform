<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\FederatedIdentityService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Runs only against the disposable MySQL database used by CI. */
final class PlatformExternalSignInSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:external-signin-smoke';
    protected $description = 'Smoke-test linked-identity sign-in resolution and account-status enforcement.';
    protected $usage = 'platform:external-signin-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(6));
        $now = date('Y-m-d H:i:s');
        $userId = 0;

        try {
            $email = 'external-signin-' . $suffix . '@example.test';
            $db->table('platform_users')->insert([
                'email' => $email,
                'email_normalized' => $email,
                'display_name' => 'External Sign-in Smoke',
                'password_hash' => null,
                'account_status' => 'active',
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $userId = (int) $db->insertID();

            $subject = 'google-sub-' . $suffix;
            $db->table('user_auth_identities')->insert([
                'user_id' => $userId,
                'provider' => 'google',
                'provider_subject' => $subject,
                'email_at_provider' => 'different-email-' . $suffix . '@example.test',
                'linked_at' => $now,
                'last_authenticated_at' => null,
                'created_at' => $now,
            ]);

            $identities = new FederatedIdentityService($db);
            $resolved = $identities->authenticateLinkedIdentity('google', $subject);
            if ($resolved !== $userId) {
                throw new RuntimeException('A linked provider+subject pair did not resolve to its active platform account.');
            }

            $identity = $db->table('user_auth_identities')->where('user_id', $userId)
                ->where('provider', 'google')->get()->getRowArray();
            if ($identity === null || $identity['last_authenticated_at'] === null) {
                throw new RuntimeException('The successful federated authentication timestamp was not recorded.');
            }

            if ($identities->authenticateLinkedIdentity('google', 'unknown-' . $suffix) !== null) {
                throw new RuntimeException('An unknown provider subject was accepted.');
            }

            $db->table('platform_users')->where('id', $userId)
                ->update(['account_status' => 'suspended', 'updated_at' => date('Y-m-d H:i:s')]);
            if ($identities->authenticateLinkedIdentity('google', $subject) !== null) {
                throw new RuntimeException('A suspended account was allowed to sign in through a linked identity.');
            }

            CLI::write('External sign-in identity-resolution smoke test passed.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($userId > 0) {
                $db->table('user_auth_identities')->where('user_id', $userId)->delete();
                $db->table('platform_users')->where('id', $userId)->delete();
            }
        }
    }
}
