<?php

declare(strict_types=1);

namespace App\StructuredData;

interface PageFactsProviderInterface
{
    /**
     * Facts of the published page, or null when it does not exist in that locale.
     */
    public function find(string $uuid, string $locale): ?PageFacts;

    /**
     * Facts of the published page behind a URL without locale prefix (e.g. "/php-training").
     */
    public function findByUrl(string $url, string $locale): ?PageFacts;

    /**
     * Breadcrumb from the homepage down to the page, each item with "title" and "url".
     *
     * @return list<array{title: ?string, url: ?string}>
     */
    public function breadcrumb(string $uuid, string $locale, string $webspaceKey): array;
}
