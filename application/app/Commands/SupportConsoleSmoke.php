<?php

declare(strict_types=1);

namespace App\Commands;

use App\Filters\PlatformRoleAuthorizationFilter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Filters as FiltersConfig;
use RuntimeException;

/** Verifies the support console stays inside the support-only security boundary. */
final class SupportConsoleSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:support-console-smoke';
    protected $description = 'Smoke-test support agent console route and assets.';
    protected $usage = 'platform:support-console-smoke';

    public function run(array $params)
    {
        $filters = config(FiltersConfig::class);
        foreach (['platformAuth', 'platformPrivilegedMfa', 'platformRoleAuthorization'] as $alias) {
            $before = $filters->filters[$alias]['before'] ?? [];
            if (! in_array('support/*', $before, true)) {
                throw new RuntimeException('Support routes are missing the required ' . $alias . ' filter.');
            }
        }

        $expected = [
            '/support/console' => 'support.cases.view',
            '/support/cases' => 'support.cases.view',
            '/support/cases/42' => 'support.cases.view',
            '/support/cases/42/status' => 'support.cases.manage',
            '/support/cases/42/notes' => 'support.cases.view',
            '/support/agents' => 'support.cases.manage',
            '/support/unknown' => null,
        ];
        foreach ($expected as $path => $permission) {
            if (PlatformRoleAuthorizationFilter::resolvePermission($path, str_contains($path, '/status') ? 'POST' : 'GET') !== $permission) {
                throw new RuntimeException('Unexpected support permission mapping for ' . $path);
            }
        }
        if (PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/console', 'GET') !== 'platform.users.manage') {
            throw new RuntimeException('The support console changed the platform-admin permission boundary.');
        }

        $routes = file_get_contents(APPPATH . 'Config/Routes.php');
        if (! is_string($routes)
            || ! str_contains($routes, "'support/console', 'SupportConsole::index'")
            || ! str_contains($routes, "'support/agents', 'SupportCases::agents'")
            || ! str_contains($routes, "'support/cases/(:num)/notes', 'SupportCases::notes/$1'")
            || ! str_contains($routes, "'support/cases/(:num)/notes', 'SupportCases::addNote/$1'")) {
            throw new RuntimeException('Support console or eligible-agent route is not registered.');
        }

        foreach ([
            APPPATH . 'Controllers/SupportConsole.php',
            APPPATH . 'Views/support/console.php',
            FCPATH . 'assets/css/support-console.css',
            FCPATH . 'assets/js/support-console.js',
        ] as $path) {
            if (! is_file($path) || filesize($path) === 0) {
                throw new RuntimeException('A required support console component is missing: ' . $path);
            }
        }

        $view = file_get_contents(APPPATH . 'Views/support/console.php');
        if (! is_string($view)
            || ! str_contains($view, 'support-description')
            || ! str_contains($view, 'support-assignment-history')
            || ! str_contains($view, 'support-notes-list')
            || ! str_contains($view, 'support-note-form')
            || ! str_contains($view, 'INTERNAL ONLY')
            || str_contains($view, 'assessment-answer')
            || str_contains($view, 'evidence-content')) {
            throw new RuntimeException('The support console content boundary is not as expected.');
        }

        $script = file_get_contents(FCPATH . 'assets/js/support-console.js');
        if (! is_string($script)
            || ! str_contains($script, "request('/cases/'+caseId+'/notes')")
            || ! str_contains($script, "mutate('/cases/'+currentCase.id+'/notes'")
            || ! str_contains($script, 'textContent')
            || str_contains($script, 'innerHTML')) {
            throw new RuntimeException('The internal-notes UI must use the protected API and safe text rendering.');
        }

        CLI::write('Support console smoke test passed: auth/MFA filters, support-only permissions, internal-note timeline, safe rendering, routes and assets.', 'green');
    }
}
