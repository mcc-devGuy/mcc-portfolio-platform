<?php

declare(strict_types=1);

namespace App\Commands;

use App\Filters\PlatformAuthFilter;
use App\Filters\PlatformSecurityHeaders;
use App\Libraries\Platform\PlatformAuthenticationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Filters as FiltersConfig;
use RuntimeException;
use Throwable;

final class PlatformAuthFilterSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:auth-filter-smoke';
    protected $description = 'Verify central authentication enforcement for protected routes.';
    protected $usage = 'platform:auth-filter-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $session = service('session');
        $auth = new PlatformAuthenticationService($db, $session);
        $filter = new PlatformAuthFilter();
        $email = 'auth-filter-' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = 0;

        try {
            $guestResult = $filter->before(service('request'));
            if (! $guestResult instanceof RedirectResponse
                || $guestResult->getHeaderLine('Location') === '') {
                throw new RuntimeException('An unauthenticated request was not redirected to sign-in.');
            }

            $filterConfig = config(FiltersConfig::class);
            $protectedPatterns = $filterConfig->filters['platformAuth']['before'] ?? [];
            if (($filterConfig->aliases['platformAuth'] ?? null) !== PlatformAuthFilter::class
                || ($filterConfig->aliases['platformSecurityHeaders'] ?? null) !== PlatformSecurityHeaders::class
                || ! in_array('account/*', $protectedPatterns, true)
                || ! in_array('workspace/*', $protectedPatterns, true)) {
                throw new RuntimeException('The central platform filters or protected URI patterns are not registered.');
            }

            $headerFilter = new PlatformSecurityHeaders();
            $headerResponse = $headerFilter->after(service('request'), service('response'));
            $requiredHeaders = [
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'DENY',
                'Referrer-Policy' => 'strict-origin-when-cross-origin',
                'Content-Security-Policy-Report-Only' => "default-src 'self'",
            ];
            foreach ($requiredHeaders as $name => $expected) {
                if (! str_contains($headerResponse->getHeaderLine($name), $expected)) {
                    throw new RuntimeException('Missing or incorrect security response header: ' . $name);
                }
            }

            $token = $auth->register($email, 'Auth Filter Smoke Test', 'Correct-Horse-Battery-42!');
            if ($token === '' || ! $auth->verifyEmail($token)) {
                throw new RuntimeException('The test account could not be registered and verified.');
            }

            $user = $db->table('platform_users')->select('id')
                ->where('email_normalized', $email)->get()->getRowArray();
            if ($user === null) {
                throw new RuntimeException('The verified test account was not found.');
            }
            $userId = (int) $user['id'];

            if (! $auth->login($email, 'Correct-Horse-Battery-42!', '127.0.0.1')) {
                throw new RuntimeException('The test account could not sign in.');
            }
            if ($filter->before(service('request')) !== null) {
                throw new RuntimeException('A valid authenticated session was rejected.');
            }

            $auth->logout();
            if ($filter->before(service('request')) === null) {
                throw new RuntimeException('A logged-out session was accepted.');
            }

            CLI::write('Central platform authentication filter smoke test passed.', 'green');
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
