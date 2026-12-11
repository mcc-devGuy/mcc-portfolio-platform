<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\PlatformMfaService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Runs TOTP enrollment and challenge tests only against disposable CI MySQL. */
final class PlatformMfaSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:mfa-smoke';
    protected $description = 'Smoke-test TOTP enrolment, login challenges and recovery codes.';
    protected $usage = 'platform:mfa-smoke';

    public function run(array $params)
    {
        if (! function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('The sodium extension is required for MFA tests.');
        }
        $db = db_connect();
        $session = service('session');
        $email = 'mfa-' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = 0;
        $auth = new PlatformAuthenticationService($db, $session);
        $mfa = new PlatformMfaService($db, $session);

        try {
            $verificationToken = $auth->register($email, 'MFA Smoke Test', 'Correct-Horse-Battery-42!');
            if ($verificationToken === '' || ! $auth->verifyEmail($verificationToken)) {
                throw new RuntimeException('Could not create verified MFA test account.');
            }
            $user = $db->table('platform_users')->select('id')->where('email_normalized', $email)->get()->getRowArray();
            $userId = (int) $user['id'];
            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1')) {
                throw new RuntimeException('Initial MFA test account login failed.');
            }
            if ($auth->currentSessionHasMfa()) {
                throw new RuntimeException('A password-only session was incorrectly marked MFA-verified.');
            }

            $setup = $mfa->beginSetup($userId, $email);
            $setupCode = self::totp($setup['secret'], (int) floor(time() / 30));
            $recoveryCodes = $mfa->confirmSetup($userId, $setupCode);
            if (count($recoveryCodes) !== 10 || ! $mfa->isEnabled($userId)) {
                throw new RuntimeException('TOTP enrolment or recovery code generation failed.');
            }

            $auth->logout();
            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1') || ! $mfa->hasPendingLoginChallenge()) {
                throw new RuntimeException('Password sign-in did not require the TOTP challenge.');
            }
            if ($mfa->completeLoginChallenge('000000')) {
                throw new RuntimeException('An invalid TOTP challenge was accepted.');
            }
            $validCode = self::totp($setup['secret'], (int) floor(time() / 30));
            if (! $mfa->completeLoginChallenge($validCode) || $auth->authenticatedUserId() !== $userId || ! $auth->currentSessionHasMfa()) {
                throw new RuntimeException('A valid TOTP challenge did not establish the authenticated session.');
            }

            $auth->logout();
            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1') || ! $mfa->hasPendingLoginChallenge()) {
                throw new RuntimeException('Second password sign-in did not require MFA.');
            }
            if ($mfa->completeLoginChallenge($validCode)) {
                throw new RuntimeException('A TOTP value already used for sign-in was replayed successfully.');
            }
            $nextStepCode = self::totp($setup['secret'], (int) floor(time() / 30) + 1);
            if (! $mfa->completeLoginChallenge($nextStepCode) || $auth->authenticatedUserId() !== $userId) {
                throw new RuntimeException('A fresh TOTP time step was not accepted.');
            }

            $auth->logout();
            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1') || ! $mfa->hasPendingLoginChallenge()) {
                throw new RuntimeException('Third password sign-in did not require MFA.');
            }
            if (! $mfa->completeLoginChallenge($recoveryCodes[0]) || $auth->authenticatedUserId() !== $userId) {
                throw new RuntimeException('A valid one-time recovery code was not accepted.');
            }

            $auth->logout();
            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1') || ! $mfa->hasPendingLoginChallenge()) {
                throw new RuntimeException('Fourth password sign-in did not require MFA.');
            }
            if ($mfa->completeLoginChallenge($recoveryCodes[0])) {
                throw new RuntimeException('A consumed recovery code was accepted a second time.');
            }
            if (! $mfa->completeLoginChallenge($recoveryCodes[1]) || $auth->authenticatedUserId() !== $userId) {
                throw new RuntimeException('A second valid one-time recovery code was not accepted.');
            }

            if (! $mfa->disable($userId, $recoveryCodes[2]) || $mfa->isEnabled($userId)) {
                throw new RuntimeException('MFA could not be disabled with a valid recovery code.');
            }
            CLI::write('Platform MFA smoke test passed: encrypted TOTP, challenge enforcement, replay protection and one-time recovery codes.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($userId > 0) {
                $db->table('platform_user_mfa_recovery_codes')->where('user_id', $userId)->delete();
                $db->table('platform_user_mfa')->where('user_id', $userId)->delete();
                $db->table('platform_user_sessions')->where('user_id', $userId)->delete();
                $db->table('user_email_verification_tokens')->where('user_id', $userId)->delete();
                $db->table('user_password_reset_tokens')->where('user_id', $userId)->delete();
                $db->table('platform_users')->where('id', $userId)->delete();
            }
            $db->table('auth_login_attempts')->where('email_normalized', $email)->delete();
            $_SESSION = [];
        }
    }

    private static function totp(string $secret, int $step): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin(strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $key .= chr(bindec($chunk));
            }
        }
        $counter = pack('N2', ($step >> 32) & 0xffffffff, $step & 0xffffffff);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
