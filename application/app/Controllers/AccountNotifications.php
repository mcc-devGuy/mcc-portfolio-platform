<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\PlatformNotificationService;
use Throwable;

final class AccountNotifications extends BaseController
{
    private function userId(): ?int
    {
        return (new PlatformAuthenticationService(db_connect(), service('session')))->authenticatedUserId();
    }

    public function index()
    {
        $userId = $this->userId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        $page = max(1, (int) ($this->request->getGet('page') ?? 1));
        $service = new PlatformNotificationService(db_connect());

        return view('account/notifications', [
            'notifications' => $service->listForUser($userId, $page),
            'preferences' => $service->preferences($userId),
            'locale' => $this->request->getLocale(),
        ]);
    }

    public function preferences()
    {
        $userId = $this->userId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        $inApp = $this->request->getPost('support_replies_in_app') === '1';
        $email = $this->request->getPost('support_replies_email') === '1';
        try {
            (new PlatformNotificationService(db_connect()))->savePreferences($userId, $inApp, $email);
            return redirect()->to('/account/notifications?saved=1');
        } catch (Throwable $e) {
            log_message('error', 'Notification preferences update failed: {message}', ['message' => $e->getMessage()]);
            return redirect()->to('/account/notifications?error=1');
        }
    }

    public function read(int $notificationId)
    {
        $userId = $this->userId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        (new PlatformNotificationService(db_connect()))->markRead($userId, $notificationId);
        return redirect()->to('/account/notifications');
    }

    public function readAll()
    {
        $userId = $this->userId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        (new PlatformNotificationService(db_connect()))->markAllRead($userId);
        return redirect()->to('/account/notifications?read_all=1');
    }
}
