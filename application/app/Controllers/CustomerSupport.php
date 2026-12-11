<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Platform\CustomerSupportService;
use App\Libraries\Platform\PlatformAuthenticationService;
use App\Libraries\Platform\PlatformNotificationService;
use App\Libraries\Platform\PlatformAccessDenied;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class CustomerSupport extends BaseController
{
    private function userId(): ?int
    {
        return (new PlatformAuthenticationService(db_connect(), service('session')))->authenticatedUserId();
    }

    private function service(): CustomerSupportService
    {
        return new CustomerSupportService(db_connect());
    }

    public function index()
    {
        $userId = $this->userId();
        if ($userId === null) {
            return redirect()->to('/login');
        }

        $data = [
            'workspaces' => $this->service()->listWorkspaces($userId),
            'requests' => $this->service()->listMyRequests($userId),
            'selectedRequest' => null,
            'messages' => [],
            'error' => null,
            'createdReference' => filter_var($this->request->getGet('created'), FILTER_VALIDATE_INT) ?: null,
            'locale' => $this->request->getLocale(),
            'notificationUnreadCount' => (new PlatformNotificationService(db_connect()))->listForUser($userId, 1)['unread_count'],
        ];

        $requestId = filter_var($this->request->getGet('request'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($requestId !== false) {
            try {
                $data['selectedRequest'] = $this->service()->getMyRequest($userId, (int) $requestId);
                $data['messages'] = $this->service()->listMyMessages($userId, (int) $requestId);
            } catch (RuntimeException) {
                return $this->response->setStatusCode(404)->setBody('Not found');
            }
        }

        return view('customer/support', $data);
    }

    public function reply(int $requestId)
    {
        $userId = $this->userId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        $body = $this->request->getPost('body');
        if (! is_string($body)) {
            return $this->response->setStatusCode(400)->setBody('Invalid message');
        }
        try {
            $this->service()->addMyMessage($userId, $requestId, $body, $this->request->getIPAddress());
            return redirect()->to('/account/support?request=' . $requestId . '#conversation');
        } catch (InvalidArgumentException) {
            return redirect()->to('/account/support?request=' . $requestId . '&message_error=1#conversation');
        } catch (PlatformAccessDenied) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        } catch (RuntimeException) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        } catch (Throwable $e) {
            log_message('error', 'Customer support message failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setBody('The message could not be sent.');
        }
    }

    public function create()
    {
        $userId = $this->userId();
        if ($userId === null) {
            return redirect()->to('/login');
        }
        $organisationId = filter_var($this->request->getPost('organisation_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $type = (string) $this->request->getPost('service_type');
        $description = (string) $this->request->getPost('description');

        try {
            if ($organisationId === false) {
                throw new InvalidArgumentException('Choose a workspace.');
            }
            $id = $this->service()->createRequest($userId, (int) $organisationId, $type, $description, $this->request->getIPAddress());
            return redirect()->to('/account/support?created=' . $id);
        } catch (InvalidArgumentException $e) {
            $data = [
                'workspaces' => $this->service()->listWorkspaces($userId),
                'requests' => $this->service()->listMyRequests($userId),
                'selectedRequest' => null,
                'messages' => [],
                'error' => $this->request->getLocale() === 'de'
                    ? 'Bitte prüfen Sie den Anfragetyp und die Beschreibung. Die Beschreibung muss zwischen 10 und 5.000 Zeichen enthalten.'
                    : 'Please check the request type and description. The description must contain between 10 and 5,000 characters.',
                'createdReference' => null,
                'locale' => $this->request->getLocale(),
                'notificationUnreadCount' => (new PlatformNotificationService(db_connect()))->listForUser($userId, 1)['unread_count'],
            ];
            return view('customer/support', $data);
        } catch (PlatformAccessDenied) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        } catch (Throwable $e) {
            log_message('error', 'Customer support request failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setBody('The request could not be submitted. Please try again later.');
        }
    }
}
