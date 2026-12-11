<?php

declare(strict_types=1);

namespace App\StructuredData;

/**
 * The few facts of a published page the JSON-LD graph needs.
 */
final readonly class PageFacts
{
    public function __construct(
        public ?string $title,
        public ?string $url,
        public ?int $authorId,
        public ?\DateTimeInterface $created,
        public ?\DateTimeInterface $changed,
    ) {
    }
}
