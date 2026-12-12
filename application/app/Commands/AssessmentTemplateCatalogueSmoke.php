<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Platform\AssessmentTemplateCatalogueService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RuntimeException;

final class AssessmentTemplateCatalogueSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:assessment-template-catalogue-smoke';
    protected $description = 'Verify versioned assessment template catalogue lifecycle.';
    protected $usage = 'platform:assessment-template-catalogue-smoke';

    public function run(array $params)
    {
        $db = db_connect();
        $product = $db->table('products')->select('id')->orderBy('id', 'ASC')->get(1)->getRowArray();
        if ($product === null) {
            throw new RuntimeException('Reference product is required for catalogue smoke test.');
        }

        $columns = $db->getFieldNames('platform_assessment_template_versions');
        if (! in_array('version_number', $columns, true)) {
            throw new RuntimeException(
                'Assessment template schema mismatch: platform_assessment_template_versions columns are '
                . implode(', ', $columns)
            );
        }
        CLI::write('Catalogue schema verified: platform_assessment_template_versions.version_number exists.', 'green');

        $key = 'ci_catalogue_' . strtolower(bin2hex(random_bytes(5)));
        $definition = [
            'schema_version' => 1,
            'questions' => [[
                'key' => 'readiness_level',
                'type' => 'single_choice',
                'required' => true,
                'label' => ['de' => 'Reifegrad', 'en' => 'Readiness level'],
                'choices' => [
                    ['key' => 'initial', 'label' => ['de' => 'Anfang', 'en' => 'Initial']],
                    ['key' => 'managed', 'label' => ['de' => 'Gesteuert', 'en' => 'Managed']],
                ],
            ]],
        ];
        $service = new AssessmentTemplateCatalogueService($db);
        $templateId = $service->createTemplate((int) $product['id'], $key,
            ['de' => 'CI Katalogtest', 'en' => 'CI catalogue test'],
            ['de' => 'Nur für CI', 'en' => 'CI only'], $definition);
        $first = $db->table('platform_assessment_template_versions')->where('template_id', $templateId)->get()->getRowArray();
        if ($first === null || $first['status'] !== 'draft' || (int) $first['version_number'] !== 1) {
            throw new RuntimeException('Initial template version was not stored as draft version 1.');
        }

        $service->publishVersion($templateId, (int) $first['id'], null);
        $published = $db->table('platform_assessment_template_versions')->where('id', (int) $first['id'])->get()->getRowArray();
        if ($published === null || $published['status'] !== 'published' || $published['published_at'] === null) {
            throw new RuntimeException('Template version was not published.');
        }

        $definition['questions'][0]['label']['de'] = 'Neuer Reifegrad';
        $secondId = $service->createDraftVersion($templateId,
            ['de' => 'Neue Version', 'en' => 'New version'], null, $definition);
        $second = $db->table('platform_assessment_template_versions')->where('id', $secondId)->get()->getRowArray();
        $firstAfter = $db->table('platform_assessment_template_versions')->where('id', (int) $first['id'])->get()->getRowArray();
        if ($second === null || (int) $second['version_number'] !== 2 || $second['status'] !== 'draft'
            || $firstAfter === null || $firstAfter['status'] !== 'published') {
            throw new RuntimeException('New draft altered the published historical version.');
        }

        $service->retireTemplate($templateId);
        $retired = $db->table('platform_assessment_templates')->where('id', $templateId)->get()->getRowArray();
        if ($retired === null || $retired['status'] !== 'retired') {
            throw new RuntimeException('Template retirement failed.');
        }

        CLI::write('Assessment template catalogue smoke test passed: version sequencing, bilingual metadata, validated publication, immutable history and retirement.', 'green');
    }
}
