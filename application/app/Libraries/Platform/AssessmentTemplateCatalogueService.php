<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Platform-admin application service for a global, product-scoped template catalogue.
 * Published version rows are immutable; edits are represented by new draft versions.
 */
final class AssessmentTemplateCatalogueService
{
    private AssessmentDefinitionService $validator;

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
        $this->validator = new AssessmentDefinitionService();
    }

    public function createTemplate(int $productId, string $templateKey, array $title, ?array $description, array $definition, ?int $actorUserId = null): int
    {
        $this->assertKey($templateKey, 100);
        $this->assertTranslations($title, 'title');
        if ($description !== null) {
            $this->assertTranslations($description, 'description');
        }
        $this->assertDefinition($definition);

        $this->db->transBegin();
        try {
            $product = $this->db->query('SELECT id FROM products WHERE id = ? FOR UPDATE', [$productId])->getRowArray();
            if ($product === null) {
                throw new InvalidArgumentException('Product does not exist.');
            }

            $now = date('Y-m-d H:i:s');
            $this->db->table('platform_assessment_templates')->insert([
                'product_id' => $productId,
                'template_key' => $templateKey,
                'status' => 'draft',
                'created_by_user_id' => $actorUserId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $templateId = (int) $this->db->insertID();
            $this->insertVersion($templateId, 1, $title, $description, $definition, $actorUserId, $now);
            $this->assertTransaction();
            return $templateId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function createDraftVersion(int $templateId, array $title, ?array $description, array $definition, ?int $actorUserId = null): int
    {
        $this->assertTranslations($title, 'title');
        if ($description !== null) {
            $this->assertTranslations($description, 'description');
        }
        $this->assertDefinition($definition);

        $this->db->transBegin();
        try {
            $template = $this->db->query('SELECT id, status FROM platform_assessment_templates WHERE id = ? FOR UPDATE', [$templateId])->getRowArray();
            if ($template === null || $template['status'] === 'retired') {
                throw new DomainException('Template does not exist or is retired.');
            }
            $row = $this->db->query('SELECT COALESCE(MAX(version_number), 0) AS max_version FROM platform_assessment_template_versions WHERE template_id = ?', [$templateId])->getRowArray();
            $version = ((int) ($row['max_version'] ?? 0)) + 1;
            $id = $this->insertVersion($templateId, $version, $title, $description, $definition, $actorUserId, date('Y-m-d H:i:s'));
            $this->assertTransaction();
            return $id;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function publishVersion(int $templateId, int $versionId, ?int $actorUserId): void
    {
        $this->db->transBegin();
        try {
            $template = $this->db->query('SELECT id, status FROM platform_assessment_templates WHERE id = ? FOR UPDATE', [$templateId])->getRowArray();
            $version = $this->db->query('SELECT * FROM platform_assessment_template_versions WHERE id = ? AND template_id = ? FOR UPDATE', [$versionId, $templateId])->getRowArray();
            if ($template === null || $template['status'] === 'retired' || $version === null) {
                throw new DomainException('Template version is unavailable.');
            }
            if ($version['status'] !== 'draft') {
                throw new DomainException('Only draft versions can be published.');
            }
            $definition = json_decode((string) $version['definition_json'], true, 512, JSON_THROW_ON_ERROR);
            $this->assertDefinition($definition);
            if (! hash_equals((string) $version['content_sha256'], hash('sha256', $this->canonicalJson($definition)))) {
                throw new DomainException('Definition integrity check failed.');
            }

            $this->db->table('platform_assessment_template_versions')->where('id', $versionId)->where('template_id', $templateId)->update([
                'status' => 'published',
                'published_by_user_id' => $actorUserId,
                'published_at' => date('Y-m-d H:i:s'),
            ]);
            $this->db->table('platform_assessment_templates')->where('id', $templateId)->update([
                'status' => 'published',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->assertTransaction();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function retireTemplate(int $templateId): void
    {
        $this->db->transBegin();
        try {
            $template = $this->db->query('SELECT id FROM platform_assessment_templates WHERE id = ? FOR UPDATE', [$templateId])->getRowArray();
            if ($template === null) {
                throw new DomainException('Template does not exist.');
            }
            $this->db->table('platform_assessment_templates')->where('id', $templateId)->update([
                'status' => 'retired',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            // Published versions remain published as immutable historical records.
            $this->assertTransaction();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function insertVersion(int $templateId, int $version, array $title, ?array $description, array $definition, ?int $actorUserId, string $now): int
    {
        $definitionJson = $this->canonicalJson($definition);
        $this->db->table('platform_assessment_template_versions')->insert([
            'template_id' => $templateId,
            'version_number' => $version,
            'schema_version' => (int) $definition['schema_version'],
            'title_json' => json_encode($title, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'description_json' => $description === null ? null : json_encode($description, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'definition_json' => $definitionJson,
            'content_sha256' => hash('sha256', $definitionJson),
            'status' => 'draft',
            'created_by_user_id' => $actorUserId,
            'created_at' => $now,
        ]);
        return (int) $this->db->insertID();
    }

    /**
     * MySQL normalises JSON storage, so hash a deterministic semantic encoding
     * rather than the original input byte sequence.
     */
    private function canonicalJson(array $value): string
    {
        $normalise = static function (array $items) use (&$normalise): array {
            foreach ($items as $key => $item) {
                if (is_array($item)) {
                    $items[$key] = $normalise($item);
                }
            }
            if (! array_is_list($items)) {
                ksort($items, SORT_STRING);
            }
            return $items;
        };

        return json_encode($normalise($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function assertDefinition(array $definition): void
    {
        $result = $this->validator->validate($definition);
        if (! $result['valid']) {
            throw new InvalidArgumentException('Invalid assessment definition: ' . implode('; ', $result['errors']));
        }
    }

    private function assertTranslations(array $translations, string $field): void
    {
        foreach (['de', 'en'] as $locale) {
            if (! isset($translations[$locale]) || ! is_string($translations[$locale]) || trim($translations[$locale]) === '') {
                throw new InvalidArgumentException($field . ' requires non-empty German and English values.');
            }
        }
        if (count($translations) !== 2) {
            throw new InvalidArgumentException($field . ' currently accepts exactly de and en.');
        }
    }

    private function assertKey(string $key, int $maxLength): void
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,' . ($maxLength - 1) . '}$/', $key) !== 1) {
            throw new InvalidArgumentException('Template key must be a stable lowercase identifier.');
        }
    }

    private function assertTransaction(): void
    {
        if ($this->db->transStatus() === false) {
            // Capture the driver error before rollback: rollback may clear the
            // connection's last-error state and hide the original failed query.
            $error = $this->db->error();
            $detail = is_array($error) ? trim((string) ($error['message'] ?? '')) : '';
            $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
            $this->db->transRollback();
            throw new RuntimeException(
                'Assessment template catalogue transaction failed.'
                . ($code !== 0 ? ' Driver code: ' . $code . '.' : '')
                . ($detail !== '' ? ' Database: ' . $detail : ' Database driver returned no error detail.')
            );
        }
        $this->db->transCommit();
    }
}
