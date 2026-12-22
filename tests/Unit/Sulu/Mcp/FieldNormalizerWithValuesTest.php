<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sulu\Mcp;

use App\Sulu\Mcp\FieldNormalizerWithValues;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;

class FieldNormalizerWithValuesTest extends TestCase
{
    private static function form(string $key, FieldMetadata ...$fields): FormMetadata
    {
        $form = new FormMetadata();
        $form->setKey($key);
        $form->setItems($fields);

        return $form;
    }

    public function testEmitsNameTypeLabelRequiredAsTheBundleDoes(): void
    {
        $field = new FieldMetadata('text');
        $field->setType('text_line');
        $field->setRequired(true);
        $field->setLabel('Text', 'de');
        $form = self::form('hero_why', $field);

        $result = (new FieldNormalizerWithValues())->normalizeForm($form, 'de');

        self::assertSame([
            [
                'name' => 'text',
                'type' => 'text_line',
                'label' => 'Text',
                'required' => true,
            ],
        ], $result);
    }

    public function testEmitsTheAllowedValuesOfSingleSelectFields(): void
    {
        $field = new FieldMetadata('icon');
        $field->setType('single_select');

        $values = new OptionMetadata();
        $values->setName('values');
        $values->setType('collection');
        $values->setValue([
            self::valueOption('verified', 'Verified', 'de'),
            self::valueOption('shield_lock', 'Shield Lock', 'de'),
        ]);
        $field->addOption($values);
        $form = self::form('hero_trust', $field);

        $result = (new FieldNormalizerWithValues())->normalizeForm($form, 'de');

        self::assertSame([
            [
                'name' => 'icon',
                'type' => 'single_select',
                'label' => 'icon',
                'required' => false,
                'values' => [
                    ['value' => 'verified', 'label' => 'Verified'],
                    ['value' => 'shield_lock', 'label' => 'Shield Lock'],
                ],
            ],
        ], $result);
    }

    public function testLeavesFieldsWithoutValuesUnchanged(): void
    {
        $field = new FieldMetadata('icon');
        $field->setType('single_select');
        $form = self::form('hero_trust', $field);

        $result = (new FieldNormalizerWithValues())->normalizeForm($form, 'de');

        self::assertArrayNotHasKey('values', $result[0]);
    }

    private static function valueOption(string $value, string $title, string $locale): OptionMetadata
    {
        $option = new OptionMetadata();
        $option->setName($value);
        $option->setTitle($title, $locale);

        return $option;
    }
}
