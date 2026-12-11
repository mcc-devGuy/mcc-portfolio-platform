<?php

declare(strict_types=1);

namespace App\\Libraries\\Platform;

/**
 * Validates versioned assessment definitions before they can be stored or
 * published. This class deliberately does not evaluate regulatory outcomes.
 */
final class AssessmentDefinitionService
{
    private const LOCALES = ['de', 'en'];
    private const QUESTION_TYPES = ['text', 'textarea', 'boolean', 'single_choice', 'multi_choice', 'number', 'date'];

    /**
     * @return array{valid: bool, errors: list<string>}
     */
    public function validate(array $definition): array
    {
        $errors = [];

        if (($definition['schema_version'] ?? null) !== 1) {
            $errors[] = 'schema_version must be the integer 1.';
        }

        $questions = $definition['questions'] ?? null;
        if (! is_array($questions) || ! array_is_list($questions) || $questions === []) {
            $errors[] = 'questions must be a non-empty list.';
            return ['valid' => false, 'errors' => $errors];
        }

        if (count($questions) > 100) {
            $errors[] = 'questions must not contain more than 100 entries.';
        }

        $seenKeys = [];
        foreach ($questions as $index => $question) {
            $path = 'questions[' . $index . ']';
            if (! is_array($question)) {
                $errors[] = $path . ' must be an object.';
                continue;
            }

            $key = $question['key'] ?? null;
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{1,119}$/', $key) !== 1) {
                $errors[] = $path . '.key must be a stable lowercase identifier.';
            } elseif (isset($seenKeys[$key])) {
                $errors[] = $path . '.key is duplicated.';
            } else {
                $seenKeys[$key] = true;
            }

            $type = $question['type'] ?? null;
            if (! is_string($type) || ! in_array($type, self::QUESTION_TYPES, true)) {
                $errors[] = $path . '.type is not supported.';
            }

            if (! $this->hasBilingualText($question['label'] ?? null)) {
                $errors[] = $path . '.label must contain non-empty de and en values.';
            }

            if (isset($question['help']) && ! $this->hasBilingualText($question['help'])) {
                $errors[] = $path . '.help must contain non-empty de and en values when supplied.';
            }

            if (isset($question['required']) && ! is_bool($question['required'])) {
                $errors[] = $path . '.required must be boolean.';
            }

            if (in_array($type, ['single_choice', 'multi_choice'], true)) {
                $this->validateChoices($question['choices'] ?? null, $path, $errors);
            } elseif (isset($question['choices'])) {
                $errors[] = $path . '.choices is only valid for choice questions.';
            }

            if ($type === 'number') {
                foreach (['minimum', 'maximum'] as $bound) {
                    if (isset($question[$bound]) && ! is_numeric($question[$bound])) {
                        $errors[] = $path . '.' . $bound . ' must be numeric.';
                    }
                }
                if (isset($question['minimum'], $question['maximum'])
                    && is_numeric($question['minimum']) && is_numeric($question['maximum'])
                    && (float) $question['minimum'] > (float) $question['maximum']) {
                    $errors[] = $path . '.minimum must not exceed maximum.';
                }
            } elseif (isset($question['minimum']) || isset($question['maximum'])) {
                $errors[] = $path . ' numeric bounds are only valid for number questions.';
            }
        }

        return ['valid' => $errors === [], 'errors' => $errors];
    }

    private function hasBilingualText(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach (self::LOCALES as $locale) {
            if (! isset($value[$locale]) || ! is_string($value[$locale]) || trim($value[$locale]) === '') {
                return false;
            }
        }

        return true;
    }

    private function validateChoices(mixed $choices, string $path, array &$errors): void
    {
        if (! is_array($choices) || ! array_is_list($choices) || count($choices) < 2 || count($choices) > 30) {
            $errors[] = $path . '.choices must be a list containing between 2 and 30 choices.';
            return;
        }

        $seen = [];
        foreach ($choices as $index => $choice) {
            $choicePath = $path . '.choices[' . $index . ']';
            if (! is_array($choice)) {
                $errors[] = $choicePath . ' must be an object.';
                continue;
            }

            $key = $choice['key'] ?? null;
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,79}$/', $key) !== 1) {
                $errors[] = $choicePath . '.key must be a stable lowercase identifier.';
            } elseif (isset($seen[$key])) {
                $errors[] = $choicePath . '.key is duplicated.';
            } else {
                $seen[$key] = true;
            }

            if (! $this->hasBilingualText($choice['label'] ?? null)) {
                $errors[] = $choicePath . '.label must contain non-empty de and en values.';
            }
        }
    }
}
