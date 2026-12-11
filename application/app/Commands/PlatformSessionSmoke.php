<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\PlatformAuthenticationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Runs only against the disposable MySQL database used by CI. */
final class PlatformSessionSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:session-smoke';
    protected $description = 'Smoke-test session registry, individual revocation and global revocation.';
    protected $usage = 'platform:session-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $session = service('session');
        $auth = new PlatformAuthenticationService($db, $session);
        $email = 'session-' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = 0;
        $fakeSessionId = 0;

        try {
            $token = $auth->register($email, 'Session Smoke Test', 'Correct-Horse-Battery-42!');
            if ($token === '' || ! $auth->verifyEmail($token)) {
                throw new RuntimeException('Session smoke account registration or verification failed.');
            }
            $user = $db->table('platform_users')->select('id, session_version')
                ->where('email_normalized', $email)->get()->getRowArray();
            if ($user === null) {
                throw new RuntimeException('The verified test account was not found.');
            }
            $userId = (int) $user['id'];

            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1')) {
                throw new RuntimeException('The test account could not establish a session.');
            }
            if ($auth->authenticatedUserId() !== $userId) {
                throw new RuntimeException('The newly established session did not validate.');
            }

            $currentSessions = $auth->listSessions($userId);
            if (count($currentSessions) !== 1 || ! $currentSessions[0]['is_current']) {
                throw new RuntimeException('The active session was not listed as the current device.');
            }

            $now = date('Y-m-d H:i:s');
            $fakeTokenHash = hash('sha256', random_bytes(32));
            $db->table('platform_user_sessions')->insert([
                'user_id' => $userId,
                'session_token_hash' => $fakeTokenHash,
                'session_version' => (int) $user['session_version'],
                'auth_method' => 'password',
                'ip_hash' => null,
                'user_agent_hash' => null,
                'created_at' => $now,
                'last_seen_at' => $now,
                'expires_at' => date('Y-m-d H:i:s', time() + 86400),
                'revoked_at' => null,
            ]);
            $fakeSessionId = (int) $db->insertID();

            if (! $auth->revokeSession($userId, $fakeSessionId)) {
                throw new RuntimeException('An individual session could not be revoked.');
            }
            $auth->revokeOtherSessions($userId);
            $remaining = $auth->listSessions($userId);
            if (count($remaining) !== 1 || ! $remaining[0]['is_current']) {
                throw new RuntimeException('Revoking other sessions did not preserve only the current session.');
            }

            $auth->revokeAllSessions($userId);
            if ($auth->authenticatedUserId() !== null || $auth->listSessions($userId) !== []) {
                throw new RuntimeException('Global session revocation did not invalidate all sessions.');
            }

            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1')) {
                throw new RuntimeException('The account could not establish a new session after revocation.');
            }
            $auth->logout();
            CLI::write('Platform session management smoke test passed.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($userId > 0) {
                $db->table('platform_user_sessions')->where('user_id', $userId)->delete();
                $db->table('user_email_verification_tokens')->where('user_id', $userId)->delete();
                $db->table('user_password_reset_tokens')->where('user_id', $userId)->delete();
                $db->table('platform_users')->where('id', $userId)->delete();
            }
            $db->table('auth_login_attempts')->where('email_normalized', $email)->delete();
            $_SESSION = [];
        }
    }
}
