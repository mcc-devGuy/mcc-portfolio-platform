<?php

declare(strict_types=1);

namespace App\Controllers;

final class SupportConsole extends BaseController
{
    public function index(): string
    {
        return view('support/console', [
            'csrfToken' => csrf_hash(),
        ]);
    }
}
