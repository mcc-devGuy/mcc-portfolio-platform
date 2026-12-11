<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\CustomerSupportService;
use App\Libraries\Platform\PlatformAccessDenied;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Integration smoke test for customer-owned support requests. */
final class CustomerSupportSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:customer-support-smoke';
    protected $description = 'Verify customer support request ownership and tenant boundaries.';
    protected $usage = 'platform:customer-support-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(5));
        $now = date('Y-m-d H:i:s');
        $userIds = [];
        $orgIds = [];
        $requestIds = [];
        $messageIds = [];
        $service = new CustomerSupportService($db);

        try {
            foreach (['owner', 'other'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email, 'email_normalized' => $email,
                    'display_name' => ucfirst($label) . ' ' . $suffix,
                    'account_status' => 'active', 'email_verified_at' => $now,
                    'session_version' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $userIds[$label] = (int) $db->insertID();

                $db->table('organisations')->insert([
                    'organisation_type' => 'personal',
                    'legal_name' => ucfirst($label) . ' Customer Smoke ' . $suffix,
                    'display_name' => ucfirst($label) . ' Customer Smoke ' . $suffix,
                    'organisation_status' => 'active',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $orgIds[$label] = (int) $db->insertID();

                $db->table('organisation_memberships')->insert([
                    'organisation_id' => $orgIds[$label],
                    'user_id' => $userIds[$label],
                    'membership_status' => 'active',
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $id = $service->createRequest(
                $userIds['owner'],
                $orgIds['owner'],
                'general',
                'Please help with a customer support workflow test ' . $suffix,
                '127.0.0.1',
            );
            $requestIds[] = $id;

            $items = $service->listMyRequests($userIds['owner']);
            if (count($items) !== 1 || (int) $items[0]['id'] !== $id) {
                throw new RuntimeException('The customer request list did not return the owner’s request.');
            }
            $detail = $service->getMyRequest($userIds['owner'], $id);
            if ((int) $detail['id'] !== $id || ! str_contains((string) $detail['description'], $suffix)) {
                throw new RuntimeException('The customer could not retrieve their own request detail.');
            }


            $messageId = $service->addMyMessage($userIds['owner'], $id, 'A customer-visible follow-up ' . $suffix, '127.0.0.1');
            $messageIds[] = $messageId;
            $messages = $service->listMyMessages($userIds['owner'], $id);
            if (count($messages) !== 1 || (int) $messages[0]['id'] !== $messageId
                || $messages[0]['author_type'] !== 'customer'
                || ! str_contains((string) $messages[0]['body'], $suffix)) {
                throw new RuntimeException('The customer conversation did not return the owner’s public message.');
            }
            $db->table('support_case_internal_notes')->insert([
                'service_request_id' => $id,
                'organisation_id' => $orgIds['owner'],
                'author_user_id' => $userIds['owner'],
                'body' => 'PRIVATE INTERNAL NOTE MUST NOT APPEAR ' . $suffix,
                'created_at' => $now,
            ]);
            $messagesAfterInternalNote = $service->listMyMessages($userIds['owner'], $id);
            if (count($messagesAfterInternalNote) !== 1
                || str_contains((string) $messagesAfterInternalNote[0]['body'], 'PRIVATE INTERNAL NOTE')) {
                throw new RuntimeException('An internal note appeared in the customer-visible conversation.');
            }

            if ($service->getMyRequest($userIds['owner'], $id)['request_status'] !== 'open') {
                throw new RuntimeException('A customer reply did not reopen the pending-customer case to open.');
            }
            try {
                $service->listMyMessages($userIds['other'], $id);
                throw new RuntimeException('A different customer could read another customer’s conversation.');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== 'Support request not found.') {
                    throw $e;
                }
            }

            if ($service->listMyRequests($userIds['other']) !== []) {
                throw new RuntimeException('A different customer could see another customer’s support request.');
            }
            try {
                $service->getMyRequest($userIds['other'], $id);
                throw new RuntimeException('A different customer could retrieve another customer’s request by ID.');
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== 'Support request not found.') {
                    throw $e;
                }
            }

            try {
                $service->createRequest($userIds['owner'], $orgIds['other'], 'general', 'This should fail because membership is missing.');
                throw new RuntimeException('A customer could create a support request in an unrelated organisation.');
            } catch (PlatformAccessDenied) {
                // A user without active membership cannot submit into this workspace.
            }

            try {
                $service->createRequest($userIds['owner'], $orgIds['owner'], 'unsupported', 'This request type should be rejected.');
                throw new RuntimeException('An unsupported support request type was accepted.');
            } catch (\InvalidArgumentException) {
                // Unsupported request types are rejected.
            }

            CLI::write('Customer support smoke test passed: own-request listing/detail, public message creation and ownership, cross-customer denial, membership enforcement and input validation.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($requestIds !== []) {
                $db->table('audit_events')->where('subject_type', 'service_request')->whereIn('subject_id', array_map('strval', $requestIds))->delete();
                $db->table('support_case_messages')->whereIn('service_request_id', $requestIds)->delete();
                $db->table('service_requests')->whereIn('id', $requestIds)->delete();
            }
            foreach ($orgIds as $orgId) {
                $db->table('organisation_memberships')->where('organisation_id', $orgId)->delete();
                $db->table('organisations')->where('id', $orgId)->delete();
            }
            if ($userIds !== []) {
                $db->table('platform_users')->whereIn('id', array_values($userIds))->delete();
            }
        }
    }
}
