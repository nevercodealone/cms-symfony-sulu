<?php

declare(strict_types=1);

namespace App\Sulu\Mcp;

use Mcp\Capability\Attribute\McpResource;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderInterface;
use Sulu\Mcp\Application\Content\ContentTypeResolver;
use Sulu\Mcp\Application\Metadata\MetadataLocaleResolver;
use Sulu\Mcp\UserInterface\Mcp\Resource\TemplatesResource;

/**
 * Replaces the service Sulu\Mcp\UserInterface\Mcp\Resource\TemplatesResource
 * (see config/services.yaml) so that sulu://templates and sulu_get_context
 * also list the allowed values of single_select and select fields — the
 * bundle's FieldNormalizer drops them (task 3.4 of
 * openspec/changes/add-excerpt-hero-layout). The logic is the bundle's own
 * TemplatesResource with normalizeForm swapped for
 * FieldNormalizerWithValues::normalizeForm. Remove once the bundle emits
 * the values itself.
 */
class TemplatesResourceWithSelectValues extends TemplatesResource
{
    public function __construct(
        private readonly MetadataProviderInterface $formMetadataProvider,
        private readonly FieldNormalizerWithValues $fieldNormalizer,
        private readonly MetadataLocaleResolver $localeResolver,
        private readonly ContentTypeResolver $contentTypeResolver,
    ) {
    }

    /** @return array<string, array<string, mixed>> */
    #[McpResource(
        uri: 'sulu://templates',
        name: 'sulu_templates',
        description: 'Available Sulu templates grouped by resourceKey. Top-level keys are the resource keys {resourceKeys} (plural, formerly "page", "article", "snippet"). Any resource key with no templates installed is omitted. Each entry maps a template key to its field schema. Use the template key when creating or updating content of that type. Block fields list their allowed types with fields inlined, except types referencing a global block, which carry `globalBlock: <name>`; their field definitions are listed once in sulu://global_blocks. Fields of type single_select or select additionally carry a `values` list of the allowed options (value and label).',
        mimeType: 'application/json',
    )]
    public function getTemplates(): array
    {
        $locale = $this->localeResolver->resolve();

        $result = [];
        foreach ($this->contentTypeResolver->all() as $extension) {
            $templates = $this->loadTemplatesByType($extension->getTemplateType(), $locale);
            if ([] !== $templates) {
                $result[$extension->getResourceKey()] = $templates;
            }
        }

        return $result;
    }

    /** @return array<string, array<string, mixed>> */
    private function loadTemplatesByType(string $contentType, string $locale): array
    {
        try {
            $typedMetadata = $this->formMetadataProvider->getMetadata($contentType, $locale, []);
        } catch (\Throwable) {
            return [];
        }

        if (!$typedMetadata instanceof TypedFormMetadata) {
            return [];
        }

        $result = [];
        $forms = $typedMetadata->getForms();
        /** @var array<string, FormMetadata> $forms */
        foreach ($forms as $key => $formMetadata) {
            $result[$key] = [
                'key' => $formMetadata->getKey(),
                'fields' => $this->fieldNormalizer->normalizeForm($formMetadata, $locale),
            ];
        }

        return $result;
    }
}
