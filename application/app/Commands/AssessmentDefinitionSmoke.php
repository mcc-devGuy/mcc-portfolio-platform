<?php

declare(strict_types=1);

namespace App\\Commands;

use App\\Libraries\\Platform\\AssessmentDefinitionService;
use CodeIgniter\\CLI\\BaseCommand;
use CodeIgniter\\CLI\\CLI;
use RuntimeException;

/** Pure validation smoke test; no database or customer data is used. */
final class AssessmentDefinitionSmoke extends BaseCommand
{
    protected $group = 'Testing';
    protected $name = 'platform:assessment-definition-smoke';
    protected $description = 'Validate bilingual assessment definition contracts.';
    protected $usage = 'platform:assessment-definition-smoke';

    public function run(array $params)
    {
        $service = new AssessmentDefinitionService();
        $valid = [
            'schema_version' => 1,
            'questions' => [
                [
                    'key' => 'company_size',
                    'type' => 'single_choice',
                    'required' => true,
                    'label' => ['de' => 'Wie groß ist Ihr Unternehmen?', 'en' => 'How large is your organisation?'],
                    'choices' => [
                        ['key' => 'small', 'label' => ['de' => 'Klein', 'en' => 'Small']],
                        ['key' => 'large', 'label' => ['de' => 'Groß', 'en' => 'Large']],
                    ],
                ],
                [
                    'key' => 'employee_count',
                    'type' => 'number',
                    'label' => ['de' => 'Anzahl der Beschäftigten', 'en' => 'Number of employees'],
                    'minimum' => 0,
                    'maximum' => 1000000,
                ],
            ],
        ];

        $result = $service->validate($valid);
        if (! $result['valid']) {
            throw new RuntimeException('A valid bilingual definition was rejected: ' . implode('; ', $result['errors']));
        }

        $invalidCases = [];
        $duplicate = $valid;
        $duplicate['questions'][1]['key'] = 'company_size';
        $invalidCases[] = $duplicate;

        $missingTranslation = $valid;
        unset($missingTranslation['questions'][0]['label']['de']);
        $invalidCases[] = $missingTranslation;

        $invalidChoice = $valid;
        $invalidChoice['questions'][0]['choices'][1]['key'] = 'small';
        $invalidCases[] = $invalidChoice;

        $invalidRange = $valid;
        $invalidRange['questions'][1]['minimum'] = 100;
        $invalidRange['questions'][1]['maximum'] = 10;
        $invalidCases[] = $invalidRange;

        $invalidType = $valid;
        $invalidType['questions'][0]['type'] = 'html';
        $invalidCases[] = $invalidType;

        foreach ($invalidCases as $index => $definition) {
            if ($service->validate($definition)['valid']) {
                throw new RuntimeException('Invalid definition case ' . ($index + 1) . ' was accepted.');
            }
        }

        CLI::write('Assessment definition smoke test passed: bilingual labels, stable unique keys, supported question types, choice validation and numeric bounds.', 'green');
    }
}
