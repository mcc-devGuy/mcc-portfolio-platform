<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Session\Session;
use RuntimeException;

final class PlatformAuthenticationService
{
    private const MAX_ATTEMPTS = 8;
    private const LOCK_MINUTES = 15;
    private const SESSION_LIFETIME_DAYS = 30;

    public function __construct(
        private readonly BaseConnection $db,
        private readonly Session $session,
    ) {
    }

    public function register(string $email, string $displayName, string $password): string
    {
        $email = $this->normaliseEmail($email);
        $displayName = trim($displayName);

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $displayName === '') {
            throw new \InvalidArgumentException('Please provide a valid email address and name.');
        }
        if (strlen($password) < 12 || strlen($password) > 1024) {
            throw new \InvalidArgumentException('The password must contain at least 12 characters.');
        }
        if (preg_match('/\p{C}/u', $password)) {
            throw new \InvalidArgumentException('The password contains unsupported control characters.');
        }
        if ($this->db->table('platform_users')->where('email_normalized', $email)->countAllResults() > 0) {
            return '';
        }

        $now = date('Y-m-d H:i:s');
        $token = bin2hex(random_bytes(32));
        $this->db->transBegin();
        try {
            $this->db->table('platform_users')->insert([
                'email' => $email,
                'email_normalized' => $email,
                'display_name' => $displayName,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'account_status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $userId = (int) $this->db->insertID();
            $this->db->table('user_email_verification_tokens')->insert([
                'user_id' => $userId,
                'token_hash' => hash('sha256', $token),
                'expires_at' => date('Y-m-d H:i:s', time() + 86400),
                'created_at' => $now,
            ]);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Account registration could not be completed.');
            }
            $this->db->transCommit();
            return $token;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function verifyEmail(string $token): bool
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $record = $this->db->query(
                'SELECT id, user_id FROM user_email_verification_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > ? FOR UPDATE',
                [hash('sha256', $token), $now],
            )->getRowArray();
            if ($record === null) {
                $this->db->transRollback();
                return false;
            }
            $this->db->table('platform_users')->where('id', (int) $record['user_id'])
                ->where('account_status', 'pending')
                ->update(['account_status' => 'active', 'email_verified_at' => $now, 'updated_at' => $now]);
            $this->db->table('user_email_verification_tokens')->where('id', (int) $record['id'])
                ->update(['used_at' => $now]);
            $ok = $this->db->transStatus();
            $this->db->transCommit();
            return $ok;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function login(string $email, string $password, string $ipAddress): bool
    {
        $email = $this->normaliseEmail($email);
        $ipHash = hash('sha256', $ipAddress);
        $now = date('Y-m-d H:i:s');
        $row = $this->db->table('auth_login_attempts')->where('email_normalized', $email)
            ->where('ip_hash', $ipHash)->get()->getRowArray();

        if ($row !== null && $row['locked_until'] !== null && $row['locked_until'] > $now) {
            return false;
        }

        $user = $this->db->table('platform_users')->where('email_normalized', $email)
            ->where('account_status', 'active')->where('deleted_at', null)->get()->getRowArray();

        if ($user === null || ! is_string($user['password_hash']) || ! password_verify($password, $user['password_hash'])) {
            $this->recordFailedAttempt($email, $ipHash, $row, $now);
            return false;
        }

        $this->db->table('auth_login_attempts')->where('email_normalized', $email)->where('ip_hash', $ipHash)->delete();
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->db->table('platform_users')->where('id', (int) $user['id'])
                ->update(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => $now]);
        }
        $userId = (int) $user['id'];
        $mfa = new PlatformMfaService($this->db, $this->session);
        if ($mfa->isEnabled($userId)) {
            $mfa->beginLoginChallenge($userId, 'password', $ipAddress);
            return true;
        }
        $this->establishSession($userId, $now, 'password', $ipAddress);
        return true;
    }

    /**
     * Establish a session for an active account resolved from a validated
     * provider+subject pair. This method never accepts an email address.
     */
    public function loginWithPlatformUserId(
        int $userId,
        string $authMethod = 'external',
        string $ipAddress = '',
        bool $mfaVerified = false,
    ): bool {
        $now = date('Y-m-d H:i:s');
        $user = $this->db->table('platform_users')->select('id')
            ->where('id', $userId)->where('account_status', 'active')
            ->where('deleted_at', null)->get()->getRowArray();
        if ($user === null) {
            return false;
        }
        if (! $mfaVerified) {
            $mfa = new PlatformMfaService($this->db, $this->session);
            if ($mfa->isEnabled($userId)) {
                $mfa->beginLoginChallenge($userId, $authMethod, $ipAddress);
                return true;
            }
        }
        $this->establishSession($userId, $now, $authMethod, $ipAddress, $mfaVerified);
        return true;
    }

    private function establishSession(int $userId, string $now, string $authMethod = 'password', string $ipAddress = '', bool $mfaVerified = false): void
    {
        if (! preg_match('/^[a-z0-9._-]{2,40}$/', $authMethod)) {
            throw new \InvalidArgumentException('Invalid authentication method.');
        }
        if (! is_cli() && session_status() === PHP_SESSION_ACTIVE) {
            $this->session->regenerate(true);
        }
        $user = $this->db->table('platform_users')->select('session_version')
            ->where('id', $userId)->where('account_status', 'active')->where('deleted_at', null)
            ->get()->getRowArray();
        if ($user === null) {
            throw new RuntimeException('An active platform account is required.');
        }

        $sessionToken = bin2hex(random_bytes(32));
        $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $this->db->transBegin();
        try {
            $this->db->table('platform_user_sessions')->insert([
                'user_id' => $userId,
                'session_token_hash' => hash('sha256', $sessionToken),
                'session_version' => (int) $user['session_version'],
                'auth_method' => $authMethod,
                'mfa_verified' => $mfaVerified ? 1 : 0,
                'ip_hash' => $ipAddress !== '' ? hash('sha256', $ipAddress) : null,
                'user_agent_hash' => $userAgent !== '' ? hash('sha256', $userAgent) : null,
                'created_at' => $now,
                'last_seen_at' => $now,
                'expires_at' => date('Y-m-d H:i:s', time() + self::SESSION_LIFETIME_DAYS * 86400),
                'revoked_at' => null,
            ]);
            $this->db->table('platform_users')->where('id', $userId)
                ->update(['last_login_at' => $now, 'updated_at' => $now]);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The authenticated session could not be recorded.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        $this->session->set([
            'platform_user_id' => $userId,
            'platform_session_token' => $sessionToken,
        ]);
    }

    /** @return list<array{id:int,auth_method:string,created_at:string,last_seen_at:string,expires_at:string,is_current:bool}> */
    public function listSessions(int $userId): array
    {
        $currentToken = $this->session->get('platform_session_token');
        $currentHash = is_string($currentToken) ? hash('sha256', $currentToken) : '';
        $rows = $this->db->table('platform_user_sessions')
            ->select('id, session_token_hash, auth_method, created_at, last_seen_at, expires_at')
            ->where('user_id', $userId)->where('revoked_at', null)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->orderBy('last_seen_at', 'DESC')->get()->getResultArray();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'auth_method' => (string) $row['auth_method'],
            'created_at' => (string) $row['created_at'],
            'last_seen_at' => (string) $row['last_seen_at'],
            'expires_at' => (string) $row['expires_at'],
            'is_current' => $currentHash !== '' && hash_equals($currentHash, (string) $row['session_token_hash']),
        ], $rows);
    }

    public function revokeSession(int $userId, int $sessionId): bool
    {
        $row = $this->db->table('platform_user_sessions')->select('session_token_hash')
            ->where('id', $sessionId)->where('user_id', $userId)
            ->where('revoked_at', null)->get()->getRowArray();
        if ($row === null) {
            return false;
        }
        $this->db->table('platform_user_sessions')->where('id', $sessionId)
            ->where('user_id', $userId)->update(['revoked_at' => date('Y-m-d H:i:s')]);
        $currentToken = $this->session->get('platform_session_token');
        if (is_string($currentToken) && hash_equals((string) $row['session_token_hash'], hash('sha256', $currentToken))) {
            $this->session->remove(['platform_user_id', 'platform_session_token']);
        }
        return $this->db->transStatus() !== false;
    }

    public function revokeOtherSessions(int $userId): void
    {
        $currentToken = $this->session->get('platform_session_token');
        if (! is_string($currentToken) || $currentToken === '') {
            throw new RuntimeException('The current authenticated session cannot be identified.');
        }
        $this->db->table('platform_user_sessions')
            ->where('user_id', $userId)->where('revoked_at', null)
            ->where('session_token_hash !=', hash('sha256', $currentToken))
            ->update(['revoked_at' => date('Y-m-d H:i:s')]);
    }

    public function revokeAllSessions(int $userId): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        $this->db->table('platform_user_sessions')->where('user_id', $userId)
            ->where('revoked_at', null)->update(['revoked_at' => $now]);
        $this->db->table('platform_users')->where('id', $userId)
            ->set('session_version', 'session_version + 1', false)
            ->update(['updated_at' => $now]);
        if ($this->db->transStatus() === false) {
            $this->db->transRollback();
            throw new RuntimeException('All sessions could not be revoked.');
        }
        $this->db->transCommit();
        $this->session->remove(['platform_user_id', 'platform_session_token']);
    }

    public function requestPasswordReset(string $email): string
    {
        $email = $this->normaliseEmail($email);
        $user = $this->db->table('platform_users')->where('email_normalized', $email)
            ->where('account_status', 'active')->where('deleted_at', null)->get()->getRowArray();
        if ($user === null) {
            return '';
        }
        $token = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $this->db->table('user_password_reset_tokens')->where('user_id', (int) $user['id'])
            ->where('used_at', null)->update(['used_at' => $now]);
        $this->db->table('user_password_reset_tokens')->insert([
            'user_id' => (int) $user['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
            'created_at' => $now,
        ]);
        return $token;
    }

    public function resetPassword(string $token, string $password): bool
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token) || strlen($password) < 12 || strlen($password) > 1024) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $record = $this->db->query(
                'SELECT id, user_id FROM user_password_reset_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > ? FOR UPDATE',
                [hash('sha256', $token), $now],
            )->getRowArray();
            if ($record === null) {
                $this->db->transRollback();
                return false;
            }
            $this->db->table('platform_users')->where('id', (int) $record['user_id'])
                ->where('account_status', 'active')->update([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'updated_at' => $now,
                ]);
            if ($this->db->affectedRows() !== 1) {
                $this->db->transRollback();
                return false;
            }
            $this->db->table('user_password_reset_tokens')->where('user_id', (int) $record['user_id'])
                ->where('used_at', null)->update(['used_at' => $now]);
            $this->db->table('platform_user_sessions')->where('user_id', (int) $record['user_id'])
                ->where('revoked_at', null)->update(['revoked_at' => $now]);
            $this->db->table('platform_users')->where('id', (int) $record['user_id'])
                ->set('session_version', 'session_version + 1', false)->update(['updated_at' => $now]);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('The password reset could not revoke all active sessions.');
            }
            $this->db->transCommit();
            $this->destroySession();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function logout(): void
    {
        $this->destroySession();
    }

    private function destroySession(): void
    {
        $token = $this->session->get('platform_session_token');
        $userId = $this->session->get('platform_user_id');
        if (is_string($token) && is_int($userId)) {
            $this->db->table('platform_user_sessions')
                ->where('user_id', $userId)
                ->where('session_token_hash', hash('sha256', $token))
                ->where('revoked_at', null)
                ->update(['revoked_at' => date('Y-m-d H:i:s')]);
        }
        if (is_cli()) {
            $_SESSION = [];
            return;
        }
        $this->session->destroy();
    }

    /** Returns true only when this exact active browser session completed MFA. */
    public function currentSessionHasMfa(): bool
    {
        $userId = $this->authenticatedUserId();
        $token = $this->session->get('platform_session_token');
        if ($userId === null || ! is_string($token) || $token === '') {
            return false;
        }

        return $this->db->table('platform_user_sessions')
            ->where('user_id', $userId)
            ->where('session_token_hash', hash('sha256', $token))
            ->where('mfa_verified', 1)
            ->where('revoked_at', null)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->countAllResults() === 1;
    }

    public function authenticatedUserId(): ?int
    {
        $id = $this->session->get('platform_user_id');
        if (! is_int($id) || $id < 1) {
            return null;
        }
        $token = $this->session->get('platform_session_token');
        if (! is_string($token) || $token === '') {
            $this->session->remove(['platform_user_id', 'platform_session_token']);
            return null;
        }
        $now = date('Y-m-d H:i:s');
        $row = $this->db->query(
            'SELECT s.id FROM platform_user_sessions s
             INNER JOIN platform_users u ON u.id = s.user_id
             WHERE s.user_id = ? AND s.session_token_hash = ?
               AND s.revoked_at IS NULL AND s.expires_at > ?
               AND s.session_version = u.session_version
               AND u.account_status = ? AND u.deleted_at IS NULL',
            [$id, hash('sha256', $token), $now, 'active'],
        )->getRowArray();
        if ($row === null) {
            $this->session->remove(['platform_user_id', 'platform_session_token']);
            return null;
        }
        $this->db->table('platform_user_sessions')->where('id', (int) $row['id'])
            ->update(['last_seen_at' => $now]);
        return $id;
    }

    private function recordFailedAttempt(string $email, string $ipHash, ?array $row, string $now): void
    {
        $windowExpired = $row === null || strtotime($row['window_started_at']) < time() - 900;
        $attempts = $windowExpired ? 1 : (int) $row['failed_attempts'] + 1;
        $data = [
            'failed_attempts' => $attempts,
            'window_started_at' => $windowExpired ? $now : $row['window_started_at'],
            'locked_until' => $attempts >= self::MAX_ATTEMPTS ? date('Y-m-d H:i:s', time() + self::LOCK_MINUTES * 60) : null,
            'updated_at' => $now,
        ];
        if ($row === null) {
            $this->db->table('auth_login_attempts')->insert($data + ['email_normalized' => $email, 'ip_hash' => $ipHash]);
        } else {
            $this->db->table('auth_login_attempts')->where('id', (int) $row['id'])->update($data);
        }
    }

    private function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }
}
