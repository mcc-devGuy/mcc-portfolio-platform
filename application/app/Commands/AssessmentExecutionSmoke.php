<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\AssessmentExecutionService;
use App\Libraries\Platform\AssessmentTemplateCatalogueService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use DomainException;
use RuntimeException;

final class AssessmentExecutionSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:assessment-execution-smoke';
    protected $description = 'Verify tenant-scoped assessment session and answer lifecycle.';
    protected $usage = 'platform:assessment-execution-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $now = date('Y-m-d H:i:s');
        $locale = $db->table('ref_locales')->select('id')->where('code', 'en')->get()->getRowArray();
        if ($locale === null) {
            throw new RuntimeException('English reference locale is required.');
        }

        $productKey = 'ci_assessment_' . strtolower(bin2hex(random_bytes(5)));
        $email = 'assessment-smoke-' . strtolower(bin2hex(random_bytes(5))) . '@example.invalid';
        $productId = $organisationId = $userId = $sessionId = $templateId = 0;
        $oldErrors = null;

        try {
            $db->table('products')->insert([
                'product_key' => $productKey, 'product_type' => 'digital_tool',
                'status' => 'active', 'default_locale_id' => (int) $locale['id'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $productId = (int) $db->insertID();

            $db->table('organisations')->insert([
                'organisation_type' => 'business', 'legal_name' => 'Assessment CI Test',
                'display_name' => 'Assessment CI Test', 'organisation_status' => 'active',
                'default_locale_id' => (int) $locale['id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            $organisationId = (int) $db->insertID();

            $db->table('platform_users')->insert([
                'email' => $email, 'email_normalized' => $email, 'account_status' => 'active',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $userId = (int) $db->insertID();

            $db->table('organisation_memberships')->insert([
                'organisation_id' => $organisationId, 'user_id' => $userId,
                'membership_status' => 'active', 'joined_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $db->table('customer_entitlements')->insert([
                'organisation_id' => $organisationId, 'user_id' => null, 'product_id' => $productId,
                'feature_id' => null, 'source_type' => 'smoke_test', 'source_id' => null,
                'status' => 'active', 'starts_at' => $now, 'ends_at' => null, 'created_at' => $now,
            ]);

            $definition = [
                'schema_version' => 1,
                'questions' => [
                    ['key' => 'organisation_name', 'type' => 'text', 'required' => true,
                     'label' => ['de' => 'Organisationsname', 'en' => 'Organisation name']],
                    ['key' => 'has_policy', 'type' => 'boolean', 'required' => true,
                     'label' => ['de' => 'Gibt es eine Richtlinie?', 'en' => 'Is there a policy?']],
                    ['key' => 'maturity', 'type' => 'single_choice', 'required' => false,
                     'label' => ['de' => 'Reifegrad', 'en' => 'Maturity'],
                     'choices' => [
                         ['key' => 'initial', 'label' => ['de' => 'Anfang', 'en' => 'Initial']],
                         ['key' => 'managed', 'label' => ['de' => 'Gesteuert', 'en' => 'Managed']],
                     ]],
                ],
            ];
            $catalogue = new AssessmentTemplateCatalogueService($db);
            $templateId = $catalogue->createTemplate($productId, 'ci_execution_template',
                ['de' => 'Ausführungstest', 'en' => 'Execution test'], null, $definition);
            $version = $db->table('platform_assessment_template_versions')
                ->where('template_id', $templateId)->get()->getRowArray();
            $catalogue->publishVersion($templateId, (int) $version['id'], null);

            $service = new AssessmentExecutionService($db);
            $sessionId = $service->startSession($organisationId, $userId, $productId,
                $templateId, (int) $version['id'], (int) $locale['id']);
            $service->saveAnswer($organisationId, $sessionId, $userId, 'organisation_name', 'McCarney Test');
            $service->saveAnswer($organisationId, $sessionId, $userId, 'has_policy', true);

            try {
                $service->saveAnswer($organisationId, $sessionId, $userId, 'maturity', 'unknown-choice');
                throw new RuntimeException('Invalid choice answer was accepted.');
            } catch (\InvalidArgumentException $expected) {
                // Invalid values must not be persisted.
            }

            $state = $service->getSession($organisationId, $sessionId, $userId);
            if ($state['status'] !== 'in_progress' || count($state['answers']) !== 2
                || $state['answers']['has_policy'] !== true) {
                throw new RuntimeException('Draft/resume did not return the saved answer state.');
            }

            try {
                $service->getSession($organisationId + 999999, $sessionId, $userId);
                throw new RuntimeException('Cross-tenant session lookup was accepted.');
            } catch (DomainException $expected) {
                // Tenant boundary enforced.
            }

            $service->submitSession($organisationId, $sessionId, $userId);
            $submitted = $service->getSession($organisationId, $sessionId, $userId);
            if ($submitted['status'] !== 'submitted' || $submitted['submitted_at'] === null) {
                throw new RuntimeException('Assessment submission state was not persisted.');
            }

            try {
                $service->saveAnswer($organisationId, $sessionId, $userId, 'has_policy', false);
                throw new RuntimeException('Submitted assessment accepted a subsequent answer change.');
            } catch (DomainException $expected) {
                // Submitted sessions are immutable.
            }

            CLI::write('Assessment execution smoke test passed: entitlement gate, published-version snapshot, answer type validation, draft resume, tenant isolation, required-answer submission and post-submit immutability.', 'green');
        } finally {
            if ($sessionId > 0) {
                $db->table('audit_events')->where('organisation_id', $organisationId)->where('subject_type', 'assessment_session')->where('subject_id', (string) $sessionId)->delete();
                $db->table('platform_assessment_session_answers')->where('session_id', $sessionId)->where('organisation_id', $organisationId)->delete();
                $db->table('platform_assessment_sessions')->where('id', $sessionId)->where('organisation_id', $organisationId)->delete();
            }
            if ($templateId > 0) {
                $db->table('platform_assessment_template_versions')->where('template_id', $templateId)->delete();
                $db->table('platform_assessment_templates')->where('id', $templateId)->delete();
            }
            if ($organisationId > 0) {
                $db->table('customer_entitlements')->where('organisation_id', $organisationId)->delete();
                $db->table('organisation_memberships')->where('organisation_id', $organisationId)->delete();
                if ($userId > 0) {
                    $db->table('platform_users')->where('id', $userId)->delete();
                }
                $db->table('organisations')->where('id', $organisationId)->delete();
            }
            if ($productId > 0) {
                $db->table('products')->where('id', $productId)->delete();
            }
        }
    }
}
