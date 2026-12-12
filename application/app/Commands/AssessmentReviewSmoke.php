<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\AssessmentExecutionService;
use App\Libraries\Platform\AssessmentReviewService;
use App\Libraries\Platform\AssessmentTemplateCatalogueService;
use App\Libraries\Platform\PlatformAccessDenied;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DomainException;
use RuntimeException;

final class AssessmentReviewSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:assessment-review-smoke';
    protected $description = 'Verify tenant-scoped assessment reviewer assignment and immutable result snapshots.';
    protected $usage = 'platform:assessment-review-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $now = date('Y-m-d H:i:s');
        $locale = $db->table('ref_locales')->select('id')->where('code', 'en')->get()->getRowArray();
        if ($locale === null) {
            throw new RuntimeException('English reference locale is required.');
        }

        $suffix = strtolower(bin2hex(random_bytes(5)));
        $productId = $organisationId = $templateId = $sessionId = $assignmentId = 0;
        $userIds = [];
        $membershipIds = [];

        try {
            $db->table('products')->insert([
                'product_key' => 'ci_review_' . $suffix,
                'product_type' => 'digital_tool',
                'status' => 'active',
                'default_locale_id' => (int) $locale['id'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $productId = (int) $db->insertID();

            $db->table('organisations')->insert([
                'organisation_type' => 'business',
                'legal_name' => 'Assessment review CI test',
                'display_name' => 'Assessment review CI test',
                'organisation_status' => 'active',
                'default_locale_id' => (int) $locale['id'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $organisationId = (int) $db->insertID();

            $roleIds = [];
            foreach (['organisation_member', 'organisation_admin'] as $roleKey) {
                $role = $db->table('access_roles')->select('id')->where('role_key', $roleKey)->get()->getRowArray();
                if ($role === null) {
                    throw new RuntimeException('Reference role is missing: ' . $roleKey);
                }
                $roleIds[$roleKey] = (int) $role['id'];
            }

            foreach (['creator' => 'organisation_member', 'assigner' => 'organisation_admin', 'reviewer' => 'organisation_admin'] as $label => $roleKey) {
                $email = 'assessment-review-' . $label . '-' . $suffix . '@example.invalid';
                $db->table('platform_users')->insert([
                    'email' => $email,
                    'email_normalized' => $email,
                    'account_status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $userId = (int) $db->insertID();
                $userIds[$label] = $userId;

                $db->table('organisation_memberships')->insert([
                    'organisation_id' => $organisationId,
                    'user_id' => $userId,
                    'membership_status' => 'active',
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $membershipId = (int) $db->insertID();
                $membershipIds[] = $membershipId;
                $db->table('membership_roles')->insert([
                    'membership_id' => $membershipId,
                    'role_id' => $roleIds[$roleKey],
                    'created_at' => $now,
                ]);
            }

            $db->table('customer_entitlements')->insert([
                'organisation_id' => $organisationId,
                'user_id' => null,
                'product_id' => $productId,
                'feature_id' => null,
                'source_type' => 'smoke_test',
                'source_id' => null,
                'status' => 'active',
                'starts_at' => $now,
                'ends_at' => null,
                'created_at' => $now,
            ]);

            $definition = [
                'schema_version' => 1,
                'questions' => [[
                    'key' => 'policy_exists',
                    'type' => 'boolean',
                    'required' => true,
                    'label' => ['de' => 'Gibt es eine Richtlinie?', 'en' => 'Is there a policy?'],
                ]],
            ];
            $catalogue = new AssessmentTemplateCatalogueService($db);
            $templateId = $catalogue->createTemplate(
                $productId,
                'ci_review_template_' . $suffix,
                ['de' => 'Prüfungsreview', 'en' => 'Assessment review'],
                null,
                $definition
            );
            $version = $db->table('platform_assessment_template_versions')
                ->where('template_id', $templateId)->get()->getRowArray();
            $catalogue->publishVersion($templateId, (int) $version['id'], null);

            $execution = new AssessmentExecutionService($db);
            $sessionId = $execution->startSession(
                $organisationId, $userIds['creator'], $productId, $templateId,
                (int) $version['id'], (int) $locale['id']
            );
            $execution->saveAnswer($organisationId, $sessionId, $userIds['creator'], 'policy_exists', true);
            $execution->submitSession($organisationId, $sessionId, $userIds['creator']);

            $review = new AssessmentReviewService($db);

            try {
                $review->assignReviewer($organisationId, $sessionId, $userIds['assigner'], $userIds['creator']);
                throw new RuntimeException('A member without review permission was assigned as reviewer.');
            } catch (PlatformAccessDenied $expected) {
                // A normal member cannot receive reviewer authority.
            }

            $assignmentId = $review->assignReviewer(
                $organisationId, $sessionId, $userIds['assigner'], $userIds['reviewer']
            );
            $queue = $review->listMyAssignments($organisationId, $userIds['reviewer']);
            if (count($queue) !== 1 || (int) $queue[0]['id'] !== $assignmentId) {
                throw new RuntimeException('Assigned reviewer queue did not return the expected assignment.');
            }

            try {
                $review->getReviewPackage($organisationId, $assignmentId, $userIds['assigner']);
                throw new RuntimeException('A non-assigned organisation administrator read the review package.');
            } catch (DomainException $expected) {
                // Only the assigned reviewer can retrieve the package.
            }

            $package = $review->getReviewPackage($organisationId, $assignmentId, $userIds['reviewer']);
            if (($package['answers']['policy_exists'] ?? null) !== true) {
                throw new RuntimeException('Reviewer package did not include the submitted answer.');
            }

            $review->startReview($organisationId, $assignmentId, $userIds['reviewer']);
            $resultId = $review->completeReview(
                $organisationId,
                $assignmentId,
                $userIds['reviewer'],
                'changes_requested',
                'The documented policy should be linked to the control owner.',
                [[
                    'key' => 'policy_evidence',
                    'severity' => 'medium',
                    'observation' => 'The submitted response should be supported by a current policy reference.',
                ]],
                'This human review is not a legal or regulatory determination.'
            );

            $result = $db->table('platform_assessment_review_snapshots')
                ->where('id', $resultId)->where('organisation_id', $organisationId)->get()->getRowArray();
            if ($result === null || (int) $result['result_version'] !== 1
                || $result['outcome'] !== 'changes_requested'
                || ! preg_match('/^[a-f0-9]{64}$/', (string) $result['submitted_answers_sha256'])) {
                throw new RuntimeException('Immutable result snapshot was not stored correctly.');
            }

            try {
                $review->completeReview(
                    $organisationId, $assignmentId, $userIds['reviewer'], 'accepted', 'Changed outcome.', []
                );
                throw new RuntimeException('A completed review was modified or submitted twice.');
            } catch (DomainException $expected) {
                // Completed review assignments cannot be completed again.
            }

            $history = $review->listResultSnapshots($organisationId, $sessionId, $userIds['assigner']);
            if (count($history) !== 1 || (int) $history[0]['id'] !== $resultId) {
                throw new RuntimeException('Tenant-scoped result history did not return the immutable snapshot.');
            }

            $nextAssignmentId = $review->assignReviewer(
                $organisationId, $sessionId, $userIds['assigner'], $userIds['reviewer']
            );
            $nextAssignment = $db->table('platform_assessment_review_assignments')
                ->where('id', $nextAssignmentId)->where('organisation_id', $organisationId)->get()->getRowArray();
            if ($nextAssignment === null || (int) $nextAssignment['review_round'] !== 2) {
                throw new RuntimeException('A subsequent review did not receive the next review round.');
            }
            $review->cancelAssignment($organisationId, $nextAssignmentId, $userIds['assigner']);
            $cancelled = $db->table('platform_assessment_review_assignments')
                ->where('id', $nextAssignmentId)->where('organisation_id', $organisationId)->get()->getRowArray();
            if ($cancelled === null || $cancelled['status'] !== 'cancelled' || $cancelled['cancelled_at'] === null) {
                throw new RuntimeException('An open review assignment could not be cancelled.');
            }

            CLI::write('Assessment review smoke test passed: permission-gated reviewer assignment, assigned-reviewer-only answer access, review lifecycle, immutable versioned result snapshot and tenant-scoped history.', 'green');
        } finally {
            if ($sessionId > 0) {
                $db->table('audit_events')->where('organisation_id', $organisationId)
                    ->where('subject_type', 'assessment_session')->where('subject_id', (string) $sessionId)->delete();
                $db->table('platform_assessment_review_snapshots')->where('organisation_id', $organisationId)->where('session_id', $sessionId)->delete();
                $db->table('platform_assessment_review_assignments')->where('organisation_id', $organisationId)->where('session_id', $sessionId)->delete();
                $db->table('platform_assessment_session_answers')->where('organisation_id', $organisationId)->where('session_id', $sessionId)->delete();
                $db->table('platform_assessment_sessions')->where('organisation_id', $organisationId)->where('id', $sessionId)->delete();
            }
            if ($templateId > 0) {
                $db->table('platform_assessment_template_versions')->where('template_id', $templateId)->delete();
                $db->table('platform_assessment_templates')->where('id', $templateId)->delete();
            }
            if ($organisationId > 0) {
                $db->table('customer_entitlements')->where('organisation_id', $organisationId)->delete();
                if ($membershipIds !== []) {
                    $db->table('membership_roles')->whereIn('membership_id', $membershipIds)->delete();
                }
                $db->table('organisation_memberships')->where('organisation_id', $organisationId)->delete();
                if ($userIds !== []) {
                    $db->table('platform_users')->whereIn('id', array_values($userIds))->delete();
                }
                $db->table('organisations')->where('id', $organisationId)->delete();
            }
            if ($productId > 0) {
                $db->table('products')->where('id', $productId)->delete();
            }
        }
    }
}
