<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\PlatformAuthenticationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Runs only against the disposable MySQL database used by CI. */
final class PlatformAuthSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:auth-smoke';
    protected $description = 'Smoke-test registration, email verification, login, reset and logout.';
    protected $usage = 'platform:auth-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $session = service('session');
        $session->start();
        $auth = new PlatformAuthenticationService($db, $session);
        $email = 'auth-' . bin2hex(random_bytes(8)) . '@example.test';
        $token = '';

        try {
            $token = $auth->register($email, 'Authentication Smoke Test', 'Correct-Horse-Battery-42!');
            if ($token === '' || $auth->authenticatedUserId() !== null) {
                throw new RuntimeException('Registration did not create a pending, signed-out account.');
            }
            if (! $auth->verifyEmail($token)) {
                throw new RuntimeException('Email verification failed.');
            }
            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1')) {
                throw new RuntimeException('Verified account could not sign in.');
            }
            if ($auth->authenticatedUserId() === null) {
                throw new RuntimeException('Successful login did not establish the platform session.');
            }
            $resetToken = $auth->requestPasswordReset($email);
            if ($resetToken === '' || ! $auth->resetPassword($resetToken, 'New-Correct-Horse-42!')) {
                throw new RuntimeException('Password reset flow failed.');
            }
            if ($auth->authenticatedUserId() !== null) {
                throw new RuntimeException('Password reset did not destroy the current session.');
            }
            if (! $auth->login($email, 'New-Correct-Horse-42!', '127.0.0.1')) {
                throw new RuntimeException('Updated password could not sign in.');
            }
            $auth->logout();
            CLI::write('Platform authentication smoke test passed.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            $user = $db->table('platform_users')->select('id')->where('email_normalized', $email)->get()->getRowArray();
            if ($user !== null) {
                $db->table('user_email_verification_tokens')->where('user_id', (int) $user['id'])->delete();
                $db->table('user_password_reset_tokens')->where('user_id', (int) $user['id'])->delete();
                $db->table('platform_users')->where('id', (int) $user['id'])->delete();
            }
            $db->table('auth_login_attempts')->where('email_normalized', $email)->delete();
            $session->start();
            $session->destroy();
        }
    }
}
