<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Session\Session;
use RuntimeException;
use Throwable;

/**
 * RFC 6238 TOTP with encrypted-at-rest shared secrets and one-time recovery codes.
 * The dedicated encryption key must be supplied through MCC_MFA_ENCRYPTION_KEY.
 */
final class PlatformMfaService
{
    private const SETUP_KEY = 'platform_mfa_setup';
    private const PENDING_KEY = 'platform_mfa_pending';
    private const CHALLENGE_TTL = 300;
    private const MAX_FAILURES = 5;

    public function __construct(
        private readonly BaseConnection $db,
        private readonly Session $session,
    ) {
    }

    public function isEnabled(int $userId): bool
    {
        return $this->db->table('platform_user_mfa')->where('user_id', $userId)->countAllResults() > 0;
    }

    /** @return array{secret:string,otpauth_uri:string} */
    public function beginSetup(int $userId, string $accountLabel): array
    {
        if ($this->isEnabled($userId)) {
            throw new RuntimeException('Authenticator MFA is already enabled.');
        }
        $secret = $this->base32Encode(random_bytes(20));
        $label = rawurlencode('McCarney:' . $accountLabel);
        $issuer = rawurlencode('McCarney');
        $uri = 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=' . $issuer . '&algorithm=SHA1&digits=6&period=30';
        $this->session->set(self::SETUP_KEY, [
            'user_id' => $userId,
            'secret' => $secret,
            'created_at' => time(),
        ]);
        return ['secret' => $secret, 'otpauth_uri' => $uri];
    }

    /** @return list<string> */
    public function confirmSetup(int $userId, string $code): array
    {
        $pending = $this->session->get(self::SETUP_KEY);
        if (! is_array($pending) || (int) ($pending['user_id'] ?? 0) !== $userId
            || ! is_string($pending['secret'] ?? null)
            || ! is_int($pending['created_at'] ?? null)
            || $pending['created_at'] < time() - 600) {
            throw new RuntimeException('The authenticator setup has expired. Start again.');
        }
        $step = $this->matchingStep($pending['secret'], $code);
        if ($step === null) {
            throw new RuntimeException('The authenticator code is invalid. Check the device time and try again.');
        }

        $now = date('Y-m-d H:i:s');
        $ciphertext = $this->encryptSecret($pending['secret']);
        $this->db->transBegin();
        try {
            if ($this->isEnabled($userId)) {
                throw new RuntimeException('Authenticator MFA is already enabled.');
            }
            $this->db->table('platform_user_mfa')->insert([
                'user_id' => $userId,
                'secret_ciphertext' => $ciphertext,
                'enabled_at' => $now,
                'last_used_step' => $step,
                'failed_attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $codes = [];
            for ($i = 0; $i < 10; $i++) {
                $codeValue = strtoupper(bin2hex(random_bytes(6)));
                $codes[] = substr($codeValue, 0, 4) . '-' . substr($codeValue, 4, 4) . '-' . substr($codeValue, 8, 4);
                $this->db->table('platform_user_mfa_recovery_codes')->insert([
                    'user_id' => $userId,
                    'code_hash' => hash('sha256', $codes[$i]),
                    'created_at' => $now,
                    'used_at' => null,
                ]);
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('MFA could not be enabled.');
            }
            $this->db->transCommit();
            $this->session->remove(self::SETUP_KEY);
            return $codes;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function beginLoginChallenge(int $userId, string $authMethod, string $ipAddress = ''): void
    {
        if (! is_cli() && session_status() === PHP_SESSION_ACTIVE) {
            $this->session->regenerate(true);
        }
        $this->session->remove(['platform_user_id', 'platform_session_token', self::PENDING_KEY]);
        $this->session->set(self::PENDING_KEY, [
            'user_id' => $userId,
            'auth_method' => $authMethod,
            'ip_address' => $ipAddress,
            'created_at' => time(),
            'attempts' => 0,
        ]);
    }

    public function hasPendingLoginChallenge(): bool
    {
        $pending = $this->session->get(self::PENDING_KEY);
        return is_array($pending)
            && isset($pending['user_id'], $pending['auth_method'], $pending['created_at'])
            && is_int($pending['created_at'])
            && $pending['created_at'] >= time() - self::CHALLENGE_TTL
            && $pending['created_at'] <= time() + 30;
    }

    public function completeLoginChallenge(string $code): bool
    {
        $pending = $this->session->get(self::PENDING_KEY);
        if (! $this->hasPendingLoginChallenge() || ! is_array($pending)) {
            $this->session->remove(self::PENDING_KEY);
            return false;
        }
        $userId = (int) $pending['user_id'];
        $mfa = $this->db->table('platform_user_mfa')->where('user_id', $userId)->get()->getRowArray();
        if ($mfa === null || ($mfa['locked_until'] !== null && $mfa['locked_until'] > date('Y-m-d H:i:s'))) {
            return false;
        }

        $secret = $this->decryptSecret((string) $mfa['secret_ciphertext']);
        $step = $this->matchingStep($secret, $code);
        $valid = false;
        if ($step !== null) {
            $updated = $this->db->table('platform_user_mfa')
                ->where('user_id', $userId)
                ->groupStart()->where('last_used_step', null)->orWhere('last_used_step <', $step)->groupEnd()
                ->update(['last_used_step' => $step, 'failed_attempts' => 0, 'locked_until' => null, 'updated_at' => date('Y-m-d H:i:s')]);
            $valid = $updated && $this->db->affectedRows() === 1;
        } else {
            $normalised = strtoupper(str_replace('-', '', trim($code)));
            if (preg_match('/^[A-F0-9]{12}$/', $normalised)) {
                $recovery = substr($normalised, 0, 4) . '-' . substr($normalised, 4, 4) . '-' . substr($normalised, 8, 4);
                $record = $this->db->table('platform_user_mfa_recovery_codes')
                    ->where('user_id', $userId)->where('code_hash', hash('sha256', $recovery))
                    ->where('used_at', null)->get()->getRowArray();
                if ($record !== null) {
                    $now = date('Y-m-d H:i:s');
                    $this->db->table('platform_user_mfa_recovery_codes')->where('id', (int) $record['id'])
                        ->where('used_at', null)->update(['used_at' => $now]);
                    $valid = $this->db->affectedRows() === 1;
                }
            }
        }

        if (! $valid) {
            $attempts = (int) $mfa['failed_attempts'] + 1;
            $this->db->table('platform_user_mfa')->where('user_id', $userId)->update([
                'failed_attempts' => $attempts,
                'locked_until' => $attempts >= self::MAX_FAILURES ? date('Y-m-d H:i:s', time() + 900) : null,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $pending['attempts'] = (int) ($pending['attempts'] ?? 0) + 1;
            if ($pending['attempts'] >= self::MAX_FAILURES) {
                $this->session->remove(self::PENDING_KEY);
            } else {
                $this->session->set(self::PENDING_KEY, $pending);
            }
            return false;
        }

        $this->session->remove(self::PENDING_KEY);
        $auth = new PlatformAuthenticationService($this->db, $this->session);
        return $auth->loginWithPlatformUserId($userId, (string) $pending['auth_method'], (string) ($pending['ip_address'] ?? ''), true);
    }

    public function disable(int $userId, string $code): bool
    {
        $mfa = $this->db->table('platform_user_mfa')->where('user_id', $userId)->get()->getRowArray();
        if ($mfa === null) {
            return false;
        }
        $secret = $this->decryptSecret((string) $mfa['secret_ciphertext']);
        $step = $this->matchingStep($secret, $code);
        $valid = $step !== null;
        if (! $valid) {
            $normalised = strtoupper(str_replace('-', '', trim($code)));
            if (preg_match('/^[A-F0-9]{12}$/', $normalised)) {
                $recovery = substr($normalised, 0, 4) . '-' . substr($normalised, 4, 4) . '-' . substr($normalised, 8, 4);
                $record = $this->db->table('platform_user_mfa_recovery_codes')->where('user_id', $userId)
                    ->where('code_hash', hash('sha256', $recovery))->where('used_at', null)->get()->getRowArray();
                if ($record !== null) {
                    $this->db->table('platform_user_mfa_recovery_codes')->where('id', (int) $record['id'])
                        ->where('used_at', null)->update(['used_at' => date('Y-m-d H:i:s')]);
                    $valid = $this->db->affectedRows() === 1;
                }
            }
        }
        if (! $valid) {
            return false;
        }
        $this->db->transBegin();
        $this->db->table('platform_user_mfa_recovery_codes')->where('user_id', $userId)->delete();
        $this->db->table('platform_user_mfa')->where('user_id', $userId)->delete();
        if ($this->db->transStatus() === false) {
            $this->db->transRollback();
            return false;
        }
        $this->db->transCommit();
        return true;
    }

    private function matchingStep(string $secret, string $code): ?int
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $current = (int) floor(time() / 30);
        for ($step = $current - 1; $step <= $current + 1; $step++) {
            if (hash_equals($this->totp($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    private function totp(string $secret, int $step): string
    {
        $key = $this->base32Decode($secret);
        $counter = pack('N2', ($step >> 32) & 0xffffffff, $step & 0xffffffff);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function encryptSecret(string $secret): string
    {
        $key = $this->encryptionKey();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $key));
    }

    private function decryptSecret(string $ciphertext): string
    {
        $raw = base64_decode($ciphertext, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('The stored authenticator secret cannot be read.');
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->encryptionKey());
        if ($plain === false) {
            throw new RuntimeException('The MFA encryption key is missing or incorrect.');
        }
        return $plain;
    }

    private function encryptionKey(): string
    {
        if (! function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('The PHP sodium extension is required for authenticator MFA.');
        }
        $encoded = (string) env('MCC_MFA_ENCRYPTION_KEY');
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('MCC_MFA_ENCRYPTION_KEY must be a base64-encoded 32-byte key.');
        }
        return $key;
    }

    private function base32Encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $result = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) === 5) {
                $result .= $alphabet[bindec($chunk)];
            }
        }
        return $result;
    }

    private function base32Decode(string $encoded): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(strtoupper(rtrim($encoded, '='))) as $char) {
            $position = strpos($alphabet, $char);
            if ($position === false) {
                throw new RuntimeException('The authenticator secret is invalid.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr(bindec($chunk));
            }
        }
        return $bytes;
    }
}
