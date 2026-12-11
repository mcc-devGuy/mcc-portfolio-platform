<?php

declare(strict_types=1);

namespace App\Commands;

use App\Filters\PlatformRoleAuthorizationFilter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Filters as FiltersConfig;
use RuntimeException;

/** Verifies the administration console remains behind the privileged policy. */
final class PlatformAdminConsoleSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:admin-console-smoke';
    protected $description = 'Smoke-test platform administration console route and assets.';
    protected $usage = 'platform:admin-console-smoke';

    public function run(array $params)
    {
        $filters = config(FiltersConfig::class);
        $auth = $filters->filters['platformAuth']['before'] ?? [];
        $mfa = $filters->filters['platformPrivilegedMfa']['before'] ?? [];
        $permissions = $filters->filters['platformRoleAuthorization']['before'] ?? [];

        if (! in_array('platform-admin/*', $auth, true)
            || ! in_array('platform-admin/*', $mfa, true)
            || ! in_array('platform-admin/*', $permissions, true)) {
            throw new RuntimeException('Platform administration routes are not covered by all required filters.');
        }

        if (PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/console', 'GET') !== 'platform.users.manage'
            || PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/unknown', 'GET') !== null) {
            throw new RuntimeException('The console permission mapping or default-deny behaviour is incorrect.');
        }

        $routes = file_get_contents(APPPATH . 'Config/Routes.php');
        if (! is_string($routes) || ! str_contains($routes, "'platform-admin/console', 'PlatformAdminConsole::index'")) {
            throw new RuntimeException('The administration console route is not registered.');
        }

        foreach ([
            APPPATH . 'Controllers/PlatformAdminConsole.php',
            APPPATH . 'Views/platform_admin/console.php',
            FCPATH . 'assets/css/platform-admin.css',
            FCPATH . 'assets/js/platform-admin.js',
        ] as $path) {
            if (! is_file($path) || filesize($path) === 0) {
                throw new RuntimeException('A required administration console component is missing: ' . $path);
            }
        }

        CLI::write('Administration console smoke test passed: route, authentication, MFA, permission gate and static assets.', 'green');
    }
}
