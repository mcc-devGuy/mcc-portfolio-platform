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
        $this->establishSession((int) $user['id'], $now);
        return true;
    }

    /**
     * Establish a session for an active account resolved from a validated
     * provider+subject pair. This method never accepts an email address.
     */
    public function loginWithPlatformUserId(int $userId): bool
    {
        $now = date('Y-m-d H:i:s');
        $user = $this->db->table('platform_users')->select('id')
            ->where('id', $userId)->where('account_status', 'active')
            ->where('deleted_at', null)->get()->getRowArray();
        if ($user === null) {
            return false;
        }
        $this->establishSession($userId, $now);
        return true;
    }

    private function establishSession(int $userId, string $now): void
    {
        // CLI commands deliberately do not start PHP sessions in CodeIgniter.
        if (! is_cli() && session_status() === PHP_SESSION_ACTIVE) {
            $this->session->regenerate(true);
        }
        $this->session->set('platform_user_id', $userId);
        $this->db->table('platform_users')->where('id', $userId)
            ->update(['last_login_at' => $now, 'updated_at' => $now]);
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
            $this->db->table('user_password_reset_tokens')->where('user_id', (int) $record['user_id'])
                ->where('used_at', null)->update(['used_at' => $now]);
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
        if (is_cli()) {
            $_SESSION = [];
            return;
        }
        $this->session->destroy();
    }

    public function authenticatedUserId(): ?int
    {
        $id = $this->session->get('platform_user_id');
        if (! is_int($id) || $id < 1) {
            return null;
        }
        $user = $this->db->table('platform_users')->select('id')->where('id', $id)
            ->where('account_status', 'active')->where('deleted_at', null)->get()->getRowArray();
        if ($user === null) {
            $this->session->remove('platform_user_id');
            return null;
        }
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
