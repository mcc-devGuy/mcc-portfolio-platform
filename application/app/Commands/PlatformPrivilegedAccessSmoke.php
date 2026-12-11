<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\PlatformAccessDenied;
use App\Libraries\Platform\PlatformPrivilegedAccessService;
use App\Libraries\Platform\PlatformAdministrationService;
use App\Filters\PlatformPrivilegedMfaFilter;
use App\Filters\PlatformRoleAuthorizationFilter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Config\Filters as FiltersConfig;
use Throwable;

/** Exercises privileged role policy against disposable CI MySQL records. */
final class PlatformPrivilegedAccessSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:privileged-access-smoke';
    protected $description = 'Smoke-test MFA-gated platform role assignment, revocation and audit.';
    protected $usage = 'platform:privileged-access-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(8));
        $now = date('Y-m-d H:i:s');
        $ids = [];
        $roleIds = [];
        $tokens = [
            'verified' => bin2hex(random_bytes(32)),
            'password' => bin2hex(random_bytes(32)),
        ];
        $service = new PlatformPrivilegedAccessService($db);

        try {
            $filterConfig = config(FiltersConfig::class);
            $protected = $filterConfig->filters['platformPrivilegedMfa']['before'] ?? [];
            $roleProtected = $filterConfig->filters['platformRoleAuthorization']['before'] ?? [];
            if (($filterConfig->aliases['platformPrivilegedMfa'] ?? null) !== PlatformPrivilegedMfaFilter::class
                || ! in_array('platform-admin/*', $protected, true)
                || ! in_array('support/*', $protected, true)
                || ($filterConfig->aliases['platformRoleAuthorization'] ?? null) !== PlatformRoleAuthorizationFilter::class
                || ! in_array('platform-admin/*', $roleProtected, true)
                || ! in_array('support/*', $roleProtected, true)) {
                throw new RuntimeException('Future platform-admin and support routes are not registered with the MFA assurance filter.');
            }
            if (PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/roles', 'GET') !== 'platform.roles.manage'
                || PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/users', 'GET') !== 'platform.users.manage'
                || PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/organisations', 'GET') !== 'platform.organisations.view'
                || PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/audit', 'GET') !== 'platform.audit.view'
                || PlatformRoleAuthorizationFilter::resolvePermission('/platform-admin/roles/assign', 'POST') !== 'platform.roles.manage'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases', 'GET') !== 'support.cases.view'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/cases/42', 'POST') !== 'support.cases.manage'
                || PlatformRoleAuthorizationFilter::resolvePermission('/support/unknown', 'GET') !== null) {
                throw new RuntimeException('Privileged route permission mapping is not specific or default-deny.');
            }
            foreach (['admin', 'recipient'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'account_status' => 'active',
                    'email_verified_at' => $now,
                    'session_version' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $ids[$label] = (int) $db->insertID();
            }

            $adminRole = $db->table('access_roles')->where('role_key', 'platform_admin')
                ->where('scope_type', 'platform')->get()->getRowArray();
            $organisationRole = $db->table('access_roles')->where('role_key', 'organisation_owner')
                ->where('scope_type', 'organisation')->get()->getRowArray();
            if ($adminRole === null || $organisationRole === null) {
                throw new RuntimeException('The reference platform and organisation roles are missing.');
            }
            $roleIds['admin'] = (int) $adminRole['id'];
            $roleIds['organisation'] = (int) $organisationRole['id'];

            $supportRole = $db->table('access_roles')->where('role_key', 'support_agent')
                ->where('scope_type', 'platform')->get()->getRowArray();
            if ($supportRole === null) {
                throw new RuntimeException('The reference platform support-agent role is missing.');
            }
            $roleIds['support'] = (int) $supportRole['id'];

            $db->table('platform_user_mfa')->insert([
                'user_id' => $ids['admin'],
                'secret_ciphertext' => 'ci-only-placeholder',
                'enabled_at' => $now,
                'last_used_step' => null,
                'failed_attempts' => 0,
                'locked_until' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $db->table('platform_user_roles')->insert([
                'user_id' => $ids['admin'],
                'role_id' => $roleIds['admin'],
                'assignment_key' => bin2hex(random_bytes(16)),
                'assigned_by_user_id' => null,
                'assigned_at' => $now,
                'revoked_at' => null,
            ]);

            $recipientSessionToken = bin2hex(random_bytes(32));
            $db->table('platform_user_sessions')->insert([
                'user_id' => $ids['recipient'],
                'session_token_hash' => hash('sha256', $recipientSessionToken),
                'session_version' => 1,
                'auth_method' => 'password',
                'mfa_verified' => 0,
                'created_at' => $now,
                'last_seen_at' => $now,
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                'revoked_at' => null,
            ]);

            foreach (['verified' => 1, 'password' => 0] as $kind => $mfaVerified) {
                $db->table('platform_user_sessions')->insert([
                    'user_id' => $ids['admin'],
                    'session_token_hash' => hash('sha256', $tokens[$kind]),
                    'session_version' => 1,
                    'auth_method' => 'password',
                    'mfa_verified' => $mfaVerified,
                    'created_at' => $now,
                    'last_seen_at' => $now,
                    'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                    'revoked_at' => null,
                ]);
            }

            if (! $service->hasPrivilegedSession($ids['admin'], $tokens['verified'])
                || $service->hasPrivilegedSession($ids['admin'], $tokens['password'])) {
                throw new RuntimeException('Exact-session MFA assurance was not enforced.');
            }

            self::expectDenied(fn () => $service->assignRole(
                $ids['admin'], $tokens['password'], $ids['recipient'], $roleIds['support'],
            ), 'A password-only session assigned a privileged role.');

            self::expectDenied(fn () => $service->assignRole(
                $ids['admin'], $tokens['verified'], $ids['recipient'], $roleIds['support'],
            ), 'A recipient without MFA enrolment received a privileged role.');

            self::expectDenied(fn () => $service->assignRole(
                $ids['admin'], $tokens['verified'], $ids['admin'], $roleIds['support'],
            ), 'An administrator granted a platform role to themselves.');

            self::expectDenied(fn () => $service->assignRole(
                $ids['admin'], $tokens['verified'], $ids['recipient'], $roleIds['organisation'],
            ), 'An organisation-scoped role was accepted by platform role governance.');

            $db->table('platform_user_mfa')->insert([
                'user_id' => $ids['recipient'],
                'secret_ciphertext' => 'ci-only-placeholder',
                'enabled_at' => $now,
                'last_used_step' => null,
                'failed_attempts' => 0,
                'locked_until' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $service->assignRole($ids['admin'], $tokens['verified'], $ids['recipient'], $roleIds['support'], '127.0.0.1');
            if ($db->table('platform_user_roles')->where('user_id', $ids['recipient'])
                ->where('role_id', $roleIds['support'])->where('revoked_at', null)->countAllResults() !== 1) {
                throw new RuntimeException('A valid MFA-gated platform role assignment was not persisted.');
            }
            if ($db->table('platform_user_sessions')->where('user_id', $ids['recipient'])
                ->where('session_token_hash', hash('sha256', $recipientSessionToken))
                ->where('revoked_at', null)->countAllResults() !== 0) {
                throw new RuntimeException('A privileged role grant did not invalidate the recipient’s existing session.');
            }

            $recipient = $db->table('platform_users')->select('session_version')
                ->where('id', $ids['recipient'])->get()->getRowArray();
            $recipientMfaToken = bin2hex(random_bytes(32));
            $db->table('platform_user_sessions')->insert([
                'user_id' => $ids['recipient'],
                'session_token_hash' => hash('sha256', $recipientMfaToken),
                'session_version' => (int) $recipient['session_version'],
                'auth_method' => 'password',
                'mfa_verified' => 1,
                'created_at' => $now,
                'last_seen_at' => $now,
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                'revoked_at' => null,
            ]);

            $service->assertPlatformPermission($ids['recipient'], $recipientMfaToken, 'support.cases.view');
            $service->assertPlatformPermission($ids['recipient'], $recipientMfaToken, 'support.accounts.assist');
            self::expectDenied(fn () => $service->assertPlatformPermission(
                $ids['recipient'], $recipientMfaToken, 'platform.roles.manage',
            ), 'A support agent accessed platform role management.');
            self::expectDenied(fn () => $service->assertPlatformPermission(
                $ids['recipient'], $recipientMfaToken, 'platform.users.manage',
            ), 'A support agent accessed the platform administration console.');
            self::expectDenied(fn () => $service->assertPlatformPermission(
                $ids['recipient'], $recipientMfaToken, 'billing.manage',
            ), 'A support agent accessed organisation billing privileges.');
            $service->assertPlatformPermission($ids['admin'], $tokens['verified'], 'platform.roles.manage');
            self::expectDenied(fn () => $service->assertPlatformPermission(
                $ids['admin'], $tokens['password'], 'platform.roles.manage',
            ), 'A password-only administrator session passed platform permission checks.');

            self::expectDenied(fn () => $service->revokeRole(
                $ids['admin'], $tokens['verified'], $ids['admin'], $roleIds['admin'],
            ), 'The final platform administrator was allowed to revoke their own role.');

            $service->assignRole($ids['admin'], $tokens['verified'], $ids['recipient'], $roleIds['admin'], '127.0.0.1');
            $service->revokeRole($ids['admin'], $tokens['verified'], $ids['admin'], $roleIds['admin'], '127.0.0.1');
            if ($service->isPlatformAdministrator($ids['admin'])
                || ! $service->isPlatformAdministrator($ids['recipient'])) {
                throw new RuntimeException('Platform administrator succession or revocation failed.');
            }
            if ($db->table('platform_user_sessions')->where('user_id', $ids['admin'])
                ->where('session_token_hash', hash('sha256', $tokens['verified']))
                ->where('revoked_at', null)->countAllResults() !== 0) {
                throw new RuntimeException('A platform role revocation did not invalidate the former administrator’s sessions.');
            }

            $auditCount = $db->table('audit_events')
                ->like('event_key', 'platform.role.assigned.', 'after')
                ->whereIn('subject_id', [(string) $ids['admin'], (string) $ids['recipient']])
                ->countAllResults();
            $revocationCount = $db->table('audit_events')
                ->like('event_key', 'platform.role.revoked.', 'after')
                ->where('subject_id', (string) $ids['admin'])->countAllResults();
            if ($auditCount < 2 || $revocationCount !== 1) {
                throw new RuntimeException('Platform role assignment and revocation were not audited.');
            }

            $adminQueries = new PlatformAdministrationService($db);
            $userPage = $adminQueries->listUsers(1, 10, $suffix);
            if ($userPage['total'] !== 2 || count($userPage['items']) !== 2
                || ! array_key_exists('mfa_enrolled', $userPage['items'][0])
                || array_key_exists('password_hash', $userPage['items'][0])) {
                throw new RuntimeException('The administrative user directory returned incomplete or sensitive account fields.');
            }
            $roleList = $adminQueries->listPlatformRoles();
            if (! in_array('support_agent', array_column($roleList, 'role_key'), true)
                || ! in_array('platform_admin', array_column($roleList, 'role_key'), true)) {
                throw new RuntimeException('The platform role directory omitted expected platform roles.');
            }
            $assignments = $adminQueries->listRoleAssignments($ids['recipient']);
            if (count($assignments) !== 2
                || ! in_array('support_agent', array_column($assignments, 'role_key'), true)
                || ! in_array('platform_admin', array_column($assignments, 'role_key'), true)) {
                throw new RuntimeException('The platform role assignment history is incomplete.');
            }
            $auditPage = $adminQueries->listAuditEvents(1, 10, 'platform.role.assigned');
            if ($auditPage['total'] < 2 || ! isset($auditPage['items'][0]['actor_user_id'])
                || array_key_exists('ip_hash', $auditPage['items'][0])
                || array_key_exists('metadata_json', $auditPage['items'][0])) {
                throw new RuntimeException('The administrative audit reader exposed unexpected fields or omitted role events.');
            }

            $db->table('organisations')->insert([
                'organisation_type' => 'business',
                'legal_name' => 'CI Admin Test ' . $suffix,
                'display_name' => 'CI Admin Test ' . $suffix,
                'organisation_status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $orgId = (int) $db->insertID();
            $organisationPage = $adminQueries->listOrganisations(1, 10, $suffix);
            if ($organisationPage['total'] !== 1 || (int) $organisationPage['items'][0]['id'] !== $orgId) {
                throw new RuntimeException('The administrative organisation directory did not return the test organisation.');
            }

            CLI::write('Privileged access smoke test passed: MFA session assurance, role-specific permissions, support/admin separation, self-grant denial, last-admin protection and audit.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if (isset($orgId)) {
                $db->table('organisations')->where('id', $orgId)->delete();
            }
            if ($ids !== []) {
                $subjectIds = array_map('strval', array_values($ids));
                $db->table('audit_events')->where('subject_type', 'platform_user')->whereIn('subject_id', $subjectIds)->delete();
                $db->table('platform_user_roles')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_user_sessions')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_user_mfa_recovery_codes')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_user_mfa')->whereIn('user_id', array_values($ids))->delete();
                $db->table('platform_users')->whereIn('id', array_values($ids))->delete();
            }
        }
    }

    private static function expectDenied(callable $operation, string $failureMessage): void
    {
        try {
            $operation();
        } catch (PlatformAccessDenied) {
            return;
        }
        throw new RuntimeException($failureMessage);
    }
}
