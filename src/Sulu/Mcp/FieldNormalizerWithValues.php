<?php

declare(strict_types=1);

namespace App\Sulu\Mcp;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;

/**
 * Field normalization for the Sulu MCP (sulu://templates, sulu_get_context).
 *
 * Drop-in replacement for Sulu\Mcp\Application\Metadata\FieldNormalizer,
 * which is final and drops the allowed values of single_select and select
 * fields — an MCP client could not fill such a field without guessing (the
 * icon field of the hero_trust snippet, task 3.4 of
 * openspec/changes/add-excerpt-hero-layout). This normalizer additionally
 * emits a `values` list [{value, label}] on those fields. Remove it once the
 * bundle normalizer emits the values itself.
 */
final class FieldNormalizerWithValues
{
    /**
     * @return list<array<string, mixed>>
     */
    public function normalizeForm(FormMetadata $form, string $locale): array
    {
        $fields = [];
        foreach ($form->getFlatFieldMetadata() as $item) {
            $fields[] = $this->normalizeItem($item, $locale);
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeItem(FieldMetadata $item, string $locale): array
    {
        $field = [
            'name' => $item->getName(),
            'type' => $item->getType(),
            'label' => $item->getLabel($locale) ?? $item->getName(),
            'required' => $item->isRequired(),
        ];

        if ('block' === $item->getType()) {
            $types = [];
            foreach ($item->getTypes() as $typeName => $typeForm) {
                $globalBlockTag = $typeForm->getTagsByName('sulu.global_block')[0] ?? null;

                if (null !== $globalBlockTag) {
                    $types[$typeName] = [
                        'key' => $typeName,
                        'label' => $typeForm->getTitle($locale),
                        'globalBlock' => $globalBlockTag->getAttribute('global_block'),
                    ];

                    continue;
                }

                $types[$typeName] = [
                    'key' => $typeName,
                    'label' => $typeForm->getTitle($locale),
                    'fields' => $this->normalizeForm($typeForm, $locale),
                ];
            }
            $field['types'] = $types;
        }

        if (\in_array($item->getType(), ['single_select', 'select'], true)) {
            $values = $this->selectValues($item, $locale);
            if ([] !== $values) {
                $field['values'] = $values;
            }
        }

        return $field;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function selectValues(FieldMetadata $item, string $locale): array
    {
        $option = $item->getOptions()['values'] ?? null;
        if (!$option instanceof OptionMetadata) {
            return [];
        }

        $collection = $option->getValue();
        if (!\is_iterable($collection)) {
            return [];
        }

        $values = [];
        foreach ($collection as $valueOption) {
            if (!$valueOption instanceof OptionMetadata) {
                continue;
            }

            $value = $valueOption->getName();
            if (!\is_string($value) || '' === $value) {
                continue;
            }

            $values[] = [
                'value' => $value,
                'label' => $valueOption->getTitle($locale) ?? $value,
            ];
        }

        return $values;
    }
}
