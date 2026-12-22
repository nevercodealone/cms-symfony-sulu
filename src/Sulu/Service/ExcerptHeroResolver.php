<?php

declare(strict_types=1);

namespace App\Sulu\Service;

/**
 * Decides whether the hero of an excerpt-image block is active and resolves
 * its data (openspec/changes/add-excerpt-hero-layout).
 *
 * The input is the website-resolved block content: snippet and page
 * selections arrive as content arrays, and references that are not
 * published are already dropped by the content type resolution, which
 * switches the hero off. The excerpt comes from the page extension.
 * Whitespace-only values count as empty. Nothing is ever partially
 * resolved: any missing piece returns null, and the caller shows the
 * fallback.
 */
final class ExcerptHeroResolver
{
    private const TRUST_COUNT = 3;

    /**
     * @param array<string, mixed> $block website-resolved excerpt-image block content
     * @param array<string, mixed>|null $excerpt page excerpt extension data
     *
     * @return array<string, mixed>|null resolved hero data, null when the hero is incomplete
     */
    public function resolve(array $block, ?array $excerpt): ?array
    {
        $headline = $this->text($block, 'heroHeadline');
        $use = $this->text($block, 'heroUse');
        $primaryText = $this->text($block, 'heroPrimaryText');
        $secondaryText = $this->text($block, 'heroSecondaryText');

        if ($headline === null || $use === null || $primaryText === null || $secondaryText === null) {
            return null;
        }

        // The excerpt image reaches the website view as a media object
        // (not iterable, json_encodes to {}), never as a bare id. Arrays
        // cover the resolver tests and other render contexts. Anything
        // falsy or scalar means: no excerpt image, no hero.
        $image = $excerpt['image'] ?? null;
        if ($image === null || $image === '' || $image === []) {
            return null;
        }
        if (!\is_object($image) && !\is_array($image)) {
            return null;
        }

        $trust = $block['heroTrust'] ?? null;
        if (!\is_array($trust) || \count($trust) !== self::TRUST_COUNT) {
            return null;
        }

        $trustPoints = [];
        foreach ($trust as $snippet) {
            if (!\is_array($snippet)) {
                return null;
            }

            $label = $this->text($snippet, 'label');
            $icon = $this->text($snippet, 'icon');
            if ($label === null || $icon === null) {
                return null;
            }

            $trustPoints[] = ['label' => $label, 'icon' => $icon];
        }

        $why = $block['heroWhy'] ?? null;
        if (!\is_array($why)) {
            return null;
        }

        $whyText = $this->text($why, 'text');
        if ($whyText === null) {
            return null;
        }

        $primaryUrl = $this->pageUrl($block, 'heroPrimaryPage');
        $secondaryUrl = $this->pageUrl($block, 'heroSecondaryPage');
        if ($primaryUrl === null || $secondaryUrl === null) {
            return null;
        }

        return [
            'headline' => $headline,
            'trust' => $trustPoints,
            'use' => $use,
            'why' => $whyText,
            'primaryText' => $primaryText,
            'primaryUrl' => $primaryUrl,
            'secondaryText' => $secondaryText,
            'secondaryUrl' => $secondaryUrl,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if (!\is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * A page selection resolves to the page array; missing or unpublished
     * pages arrive empty. sulu_content_path() in Twig turns the resource
     * locator into the routed path.
     *
     * @param array<string, mixed> $block
     */
    private function pageUrl(array $block, string $key): ?string
    {
        $page = $block[$key] ?? null;
        if (!\is_array($page)) {
            return null;
        }

        return $this->text($page, 'url');
    }
}
