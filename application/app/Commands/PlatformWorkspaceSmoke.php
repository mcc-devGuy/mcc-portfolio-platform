<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\WorkspaceLifecycleService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;
use Throwable;

/** Runs only against the disposable MySQL database used by CI. */
final class PlatformWorkspaceSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:workspace-smoke';
    protected $description = 'Smoke-test personal/business onboarding and invitation acceptance.';
    protected $usage = 'platform:workspace-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $suffix = bin2hex(random_bytes(6));
        $now = date('Y-m-d H:i:s');
        $userIds = [];
        $organisationIds = [];

        try {
            foreach (['owner', 'invitee', 'wrong'] as $label) {
                $email = $label . '-' . $suffix . '@example.test';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'display_name' => ucfirst($label) . ' Smoke',
                    'account_status' => 'active',
                    'email_verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $userIds[$label] = (int) $db->insertID();
            }

            $lifecycle = new WorkspaceLifecycleService($db);
            $personalId = $lifecycle->ensurePersonalWorkspace($userIds['owner'], 'Personal Smoke ' . $suffix);
            $organisationIds['personal'] = $personalId;
            if ($lifecycle->ensurePersonalWorkspace($userIds['owner'], 'Ignored Duplicate') !== $personalId) {
                throw new RuntimeException('Personal workspace provisioning is not idempotent.');
            }

            $organisationIds['business'] = $lifecycle->createBusinessWorkspace(
                $userIds['owner'],
                'Business Smoke ' . $suffix,
                'Business Smoke ' . $suffix,
            );

            $token = $lifecycle->issueInvitation(
                $userIds['owner'],
                $organisationIds['business'],
                'invitee-' . $suffix . '@example.test',
                'organisation_member',
            );
            if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
                throw new RuntimeException('Invitation token was not generated securely.');
            }

            if ($lifecycle->acceptInvitation($userIds['wrong'], $token)) {
                throw new RuntimeException('An invitation was accepted by an account with the wrong email address.');
            }
            if (! $lifecycle->acceptInvitation($userIds['invitee'], $token)) {
                throw new RuntimeException('The invited user could not accept the invitation.');
            }
            if ($lifecycle->acceptInvitation($userIds['invitee'], $token)) {
                throw new RuntimeException('A single-use invitation was accepted more than once.');
            }

            $membership = $db->table('organisation_memberships')
                ->where('organisation_id', $organisationIds['business'])
                ->where('user_id', $userIds['invitee'])
                ->where('membership_status', 'active')
                ->get()->getRowArray();
            if ($membership === null) {
                throw new RuntimeException('Invitation acceptance did not create an active membership.');
            }

            $role = $db->table('membership_roles mr')
                ->join('access_roles r', 'r.id = mr.role_id')
                ->where('mr.membership_id', (int) $membership['id'])
                ->where('r.role_key', 'organisation_member')
                ->countAllResults();
            if ($role !== 1) {
                throw new RuntimeException('The invitation role was not assigned correctly.');
            }

            CLI::write('Workspace lifecycle smoke test passed.', 'green');
        } catch (Throwable $e) {
            CLI::error($e->getMessage());
            throw $e;
        } finally {
            if ($organisationIds !== []) {
                $db->table('organisation_invitations')->whereIn('organisation_id', array_values($organisationIds))->delete();
                $membershipRows = $db->table('organisation_memberships')->select('id')
                    ->whereIn('organisation_id', array_values($organisationIds))->get()->getResultArray();
                $membershipIds = array_map(static fn (array $row): int => (int) $row['id'], $membershipRows);
                if ($membershipIds !== []) {
                    $db->table('membership_roles')->whereIn('membership_id', $membershipIds)->delete();
                }
                $db->table('organisation_memberships')->whereIn('organisation_id', array_values($organisationIds))->delete();
                $db->table('organisations')->whereIn('id', array_values($organisationIds))->delete();
            }
            foreach ($userIds as $userId) {
                $db->table('platform_users')->where('id', $userId)->delete();
            }
        }
    }
}
