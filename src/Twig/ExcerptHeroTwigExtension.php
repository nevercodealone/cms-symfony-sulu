<?php

declare(strict_types=1);

namespace App\Twig;

use App\Sulu\Service\ExcerptHeroResolver;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions for the excerpt-hero (openspec/changes/add-excerpt-hero-layout).
 */
class ExcerptHeroTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly ExcerptHeroResolver $resolver,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'excerpt_hero',
                $this->resolveHero(...),
            ),
        ];
    }

    /**
     * Resolve the hero of an excerpt-image block. Returns the hero data,
     * or null when the hero is incomplete (the template then shows the
     * fallback).
     *
     * @param array<string, mixed> $block website-resolved excerpt-image block content
     * @param array<string, mixed>|null $excerpt page excerpt extension data
     *
     * @return array<string, mixed>|null
     */
    public function resolveHero(array $block, ?array $excerpt): ?array
    {
        return $this->resolver->resolve($block, $excerpt);
    }
}
