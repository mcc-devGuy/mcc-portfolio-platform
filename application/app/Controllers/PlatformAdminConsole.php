<?php

declare(strict_types=1);

namespace App\Controllers;

final class PlatformAdminConsole extends BaseController
{
    public function index(): string
    {
        return view('platform_admin/console', [
            'csrfToken' => csrf_hash(),
        ]);
    }
}
