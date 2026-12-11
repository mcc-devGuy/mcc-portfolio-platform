<?php

declare(strict_types=1);

namespace App\Commands;

use App\Filters\PlatformRoleAuthorizationFilter;
use App\Libraries\Platform\PlatformAccessDenied;
use App\Libraries\Platform\SupportCaseService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Integration smoke test for support case permissions, assignment and lifecycle. */
final class SupportCaseSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:support-case-smoke';
    protected $description = 'Smoke-test permission-gated support case handling.';
    protected $usage = 'platform:support-case-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(5));
        $now = date('Y-m-d H:i:s');
        $ids = [];
        $orgId = 0;
        $caseId = 0;
        $otherOrgId = 0;
        $token = bin2hex(random_bytes(32));
        $viewerToken = bin2hex(random_bytes(32));
        $service = new SupportCaseService($db);

        try {
            if (PlatformRoleAuthorizationFilter::resolvePermission('/support/cases', 'GET') !== 'support.cases.view'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases/12', 'GET') !== 'support.cases.view'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases/12/status', 'POST') !== 'support.cases.manage'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases/12/notes', 'GET') !== 'support.cases.view'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases/12/notes', 'POST') !== 'support.cases.manage'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases/12/messages', 'GET') !== 'support.cases.view'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases/12/messages', 'POST') !== 'support.cases.manage'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/unknown', 'GET') !== null) {
                throw new RuntimeException('Support route permission mapping is not specific or default-deny.');
            }

            foreach (['agent', 'requester', 'viewer'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email, 'email_normalized' => $email,
                    'display_name' => ucfirst($label) . ' ' . $suffix,
                    'account_status' => 'active', 'email_verified_at' => $now,
                    'session_version' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $ids[$label] = (int) $db->insertID();
            }

            $db->table('organisations')->insert([
                'organisation_type' => 'business',
                'legal_name' => 'Support Smoke ' . $suffix,
                'display_name' => 'Support Smoke ' . $suffix,
                'organisation_status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $orgId = (int) $db->insertID();

            $db->table('organisation_memberships')->insert([
                'organisation_id' => $orgId, 'user_id' => $ids['requester'],
                'membership_status' => 'active', 'joined_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);

            $supportRole = $db->table('access_roles')->where('role_key', 'support_agent')
                ->where('scope_type', 'platform')->get()->getRowArray();
            if ($supportRole === null) {
                throw new RuntimeException('The platform support-agent role is missing.');
            }
            $db->table('platform_user_roles')->insert([
                'user_id' => $ids['agent'], 'role_id' => (int) $supportRole['id'],
                'assignment_key' => bin2hex(random_bytes(16)),
                'assigned_by_user_id' => null, 'assigned_at' => $now, 'revoked_at' => null,
            ]);
            $viewerRole = $db->table('access_roles')->where('role_key', 'support_viewer')
                ->where('scope_type', 'platform')->get()->getRowArray();
            if ($viewerRole === null) {
                throw new RuntimeException('The platform support-viewer role is missing.');
            }
            $db->table('platform_user_roles')->insert([
                'user_id' => $ids['viewer'], 'role_id' => (int) $viewerRole['id'],
                'assignment_key' => bin2hex(random_bytes(16)),
                'assigned_by_user_id' => null, 'assigned_at' => $now, 'revoked_at' => null,
            ]);
            foreach (['agent' => $token, 'viewer' => $viewerToken] as $userKey => $sessionToken) {
                $db->table('platform_user_mfa')->insert([
                    'user_id' => $ids[$userKey], 'secret_ciphertext' => 'ci-only-placeholder',
                    'enabled_at' => $now, 'last_used_step' => null, 'failed_attempts' => 0,
                    'locked_until' => null, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $db->table('platform_user_sessions')->insert([
                    'user_id' => $ids[$userKey], 'session_token_hash' => hash('sha256', $sessionToken),
                    'session_version' => 1, 'auth_method' => 'password', 'mfa_verified' => 1,
                    'created_at' => $now, 'last_seen_at' => $now,
                    'expires_at' => date('Y-m-d H:i:s', time() + 3600), 'revoked_at' => null,
                ]);
            }

            $db->table('service_requests')->insert([
                'organisation_id' => $orgId, 'requested_by_user_id' => $ids['requester'],
                'related_product_id' => null, 'related_assessment_id' => null,
                'service_type' => 'platform_access', 'request_status' => 'new',
                'description' => 'Support workflow test description ' . $suffix,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $caseId = (int) $db->insertID();

            $page = $service->listCases($ids['agent'], $token, 1, 10, 'new', $suffix);
            if ($page['total'] !== 1 || (int) $page['items'][0]['id'] !== $caseId
                || array_key_exists('description', $page['items'][0])) {
                throw new RuntimeException('The support queue returned unexpected fields or omitted the test case.');
            }
            $eligibleAgents = $service->listSupportAgents($ids['agent'], $token);
            if (count($eligibleAgents) !== 1 || (int) $eligibleAgents[0]['id'] !== $ids['agent']) {
                throw new RuntimeException('The support agent directory returned an ineligible account or omitted the enrolled support agent.');
            }

            $detail = $service->getCase($ids['agent'], $token, $caseId);
            if (! str_contains((string) $detail['description'], $suffix)) {
                throw new RuntimeException('The support case detail did not return the service-request description.');
            }

            $replyId = $service->addPublicReply($ids['agent'], $token, $caseId, 'Customer-visible support response ' . $suffix, '127.0.0.1');
            $messages = $service->listPublicMessages($ids['agent'], $token, $caseId);
            if (count($messages) !== 1 || (int) $messages[0]['id'] !== $replyId
                || $messages[0]['author_type'] !== 'support'
                || ! str_contains((string) $messages[0]['body'], $suffix)) {
                throw new RuntimeException('The support agent public reply was not returned in the customer conversation.');
            }
            if ($service->getCase($ids['agent'], $token, $caseId)['request_status'] !== 'pending_customer') {
                throw new RuntimeException('A support reply did not move the case to pending_customer.');
            }
            $viewerMessages = $service->listPublicMessages($ids['viewer'], $viewerToken, $caseId);
            if (count($viewerMessages) !== 1 || (int) $viewerMessages[0]['id'] !== $replyId) {
                throw new RuntimeException('A read-only support user could not read the public conversation.');
            }
            try {
                $service->addPublicReply($ids['viewer'], $viewerToken, $caseId, 'Viewer must not reply', '127.0.0.1');
                throw new RuntimeException('A read-only support user was allowed to send a customer-visible reply.');
            } catch (PlatformAccessDenied) {
                // View-only support permission is correctly denied for public replies.
            }

            $noteId = $service->addInternalNote($ids['agent'], $token, $caseId, 'Internal handover note ' . $suffix, '127.0.0.1');
            $notes = $service->listInternalNotes($ids['agent'], $token, $caseId);
            if (count($notes) !== 1 || (int) $notes[0]['id'] !== $noteId
                || ! str_contains((string) $notes[0]['body'], $suffix)
                || (int) $notes[0]['author_user_id'] !== $ids['agent']) {
                throw new RuntimeException('The internal support note was not stored and returned with its author metadata.');
            }
            if (array_key_exists('internal_notes', $detail) || array_key_exists('notes', $detail)) {
                throw new RuntimeException('Internal notes leaked into the ordinary case detail payload.');
            }

            $viewerNotes = $service->listInternalNotes($ids['viewer'], $viewerToken, $caseId);
            if (count($viewerNotes) !== 1 || (int) $viewerNotes[0]['id'] !== $noteId) {
                throw new RuntimeException('A view-only support user could not read internal notes.');
            }
            try {
                $service->addInternalNote($ids['viewer'], $viewerToken, $caseId, 'Viewer must not write', '127.0.0.1');
                throw new RuntimeException('A view-only support user was allowed to add an internal note.');
            } catch (PlatformAccessDenied) {
                // View-only support permission is correctly denied for note creation.
            }

            $db->table('organisations')->insert([
                'organisation_type' => 'business',
                'legal_name' => 'Other Support Smoke ' . $suffix,
                'display_name' => 'Other Support Smoke ' . $suffix,
                'organisation_status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $otherOrgId = (int) $db->insertID();

            $mismatchedNoteRejected = false;
            try {
                $inserted = $db->table('support_case_internal_notes')->insert([
                    'service_request_id' => $caseId, 'organisation_id' => $otherOrgId,
                    'author_user_id' => $ids['agent'], 'body' => 'cross-tenant integrity probe',
                    'created_at' => $now,
                ]);
                $mismatchedNoteRejected = $inserted === false;
            } catch (Throwable) {
                $mismatchedNoteRejected = true;
            }
            if (! $mismatchedNoteRejected) {
                $db->table('support_case_internal_notes')->where('service_request_id', $caseId)->where('organisation_id', $otherOrgId)->delete();
                throw new RuntimeException('The database accepted an internal note whose organisation differs from its case.');
            }

            $mismatchedMessageRejected = false;
            try {
                $inserted = $db->table('support_case_messages')->insert([
                    'service_request_id' => $caseId, 'organisation_id' => $otherOrgId,
                    'author_user_id' => $ids['agent'], 'author_type' => 'support',
                    'body' => 'cross-tenant public message probe', 'created_at' => $now,
                ]);
                $mismatchedMessageRejected = $inserted === false;
            } catch (Throwable) {
                $mismatchedMessageRejected = true;
            }
            if (! $mismatchedMessageRejected) {
                $db->table('support_case_messages')->where('service_request_id', $caseId)->where('organisation_id', $otherOrgId)->delete();
                throw new RuntimeException('The database accepted a public message whose organisation differs from its case.');
            }

            $mismatchedAssignmentRejected = false;
            try {
                $inserted = $db->table('support_case_assignments')->insert([
                    'service_request_id' => $caseId, 'organisation_id' => $otherOrgId,
                    'assigned_to_user_id' => $ids['agent'], 'assigned_by_user_id' => $ids['agent'],
                    'assigned_at' => $now, 'unassigned_at' => null,
                ]);
                $mismatchedAssignmentRejected = $inserted === false;
            } catch (Throwable) {
                $mismatchedAssignmentRejected = true;
            }
            if (! $mismatchedAssignmentRejected) {
                $db->table('support_case_assignments')->where('service_request_id', $caseId)->where('organisation_id', $otherOrgId)->delete();
                throw new RuntimeException('The database accepted an assignment whose organisation differs from its case.');
            }
            try {
                $service->addInternalNote($ids['agent'], $token, $caseId, '   ', '127.0.0.1');
                throw new RuntimeException('An empty internal note was accepted.');
            } catch (\InvalidArgumentException) {
                // Empty notes are rejected before a database write.
            }

            $service->assign($ids['agent'], $token, $caseId, $ids['agent'], '127.0.0.1');
            $activeAssignment = $db->table('support_case_assignments')
                ->where('service_request_id', $caseId)->where('unassigned_at', null)->get()->getRowArray();
            if ($activeAssignment === null || (int) $activeAssignment['assigned_to_user_id'] !== $ids['agent']) {
                throw new RuntimeException('The support case was not assigned to the support agent.');
            }

            $service->changeStatus($ids['agent'], $token, $caseId, 'open', '127.0.0.1');
            $service->changeStatus($ids['agent'], $token, $caseId, 'pending_customer', '127.0.0.1');
            $service->changeStatus($ids['agent'], $token, $caseId, 'resolved', '127.0.0.1');
            $service->changeStatus($ids['agent'], $token, $caseId, 'closed', '127.0.0.1');
            try {
                $service->changeStatus($ids['agent'], $token, $caseId, 'open', '127.0.0.1');
                throw new RuntimeException('A closed support case was reopened without an explicit lifecycle rule.');
            } catch (\InvalidArgumentException) {
                // Closed is terminal in this workflow.
            }

            $auditCount = $db->table('audit_events')->where('organisation_id', $orgId)
                ->where('subject_type', 'service_request')->where('subject_id', (string) $caseId)
                ->countAllResults();
            if ($auditCount !== 7) {
                throw new RuntimeException('Support replies, assignment and status changes were not all audited.');
            }

            CLI::write('Support case smoke test passed: MFA permission gate, scoped queue, assignment history, lifecycle transitions and audit.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($caseId > 0) {
                $db->table('support_case_internal_notes')->where('service_request_id', $caseId)->delete();
                $db->table('support_case_assignments')->where('service_request_id', $caseId)->delete();
                $db->table('audit_events')->where('subject_type', 'service_request')->where('subject_id', (string) $caseId)->delete();
                $db->table('service_requests')->where('id', $caseId)->delete();
            }
            if ($otherOrgId > 0) {
                $db->table('organisations')->where('id', $otherOrgId)->delete();
            }
            if ($orgId > 0) {
                $db->table('organisation_memberships')->where('organisation_id', $orgId)->delete();
                $db->table('organisations')->where('id', $orgId)->delete();
            }
            if ($ids !== []) {
                $db->table('platform_user_sessions')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_user_mfa_recovery_codes')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_user_mfa')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_user_roles')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_users')->whereIn('id', array_values($ids))->delete();
            }
        }
    }
}
