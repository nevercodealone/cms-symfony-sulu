<?php

declare(strict_types=1);

namespace App\StructuredData;

use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Page\Domain\Model\PageDimensionContentInterface;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\NavigationRepositoryInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;

/**
 * Reads page facts from the Sulu content storage (live stage).
 */
final class SuluPageFactsProvider implements PageFactsProviderInterface
{
    public function __construct(
        private readonly PageRepositoryInterface $pageRepository,
        private readonly ContentAggregatorInterface $contentAggregator,
        private readonly NavigationRepositoryInterface $navigationRepository,
        private readonly RouteRepositoryInterface $routeRepository,
    ) {
    }

    public function find(string $uuid, string $locale): ?PageFacts
    {
        $dimension = [
            'locale' => $locale,
            'stage' => DimensionContentInterface::STAGE_LIVE,
            'version' => DimensionContentInterface::CURRENT_VERSION,
        ];

        $page = $this->pageRepository->findOneBy(
            ['uuid' => $uuid] + $dimension,
            [
                PageRepositoryInterface::SELECT_PAGE_CONTENT => [
                    DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_WEBSITE => true,
                ],
            ],
        );
        if (null === $page) {
            return null;
        }

        try {
            $content = $this->contentAggregator->aggregate($page, $dimension);
        } catch (\Throwable) {
            return null;
        }

        if (!$content instanceof PageDimensionContentInterface) {
            return null;
        }

        return new PageFacts(
            $content->getTitle(),
            $content->getRoute()?->getSlug(),
            $content->getAuthor()?->getId(),
            $content->getCreated(),
            $content->getChanged(),
        );
    }

    public function findByUrl(string $url, string $locale): ?PageFacts
    {
        $route = $this->routeRepository->findOneBy([
            'slug' => $url,
            'locale' => $locale,
            'resourceKey' => PageInterface::RESOURCE_KEY,
        ]);

        return null === $route ? null : $this->find($route->getResourceId(), $locale);
    }

    public function breadcrumb(string $uuid, string $locale, string $webspaceKey): array
    {
        $items = $this->navigationRepository->getBreadcrumb($uuid, $locale, $webspaceKey, [
            'title' => 'title',
            'url' => 'url',
        ]);

        $breadcrumb = [];
        foreach ($items as $item) {
            $title = $item['title'] ?? null;
            $url = $item['url'] ?? null;
            $breadcrumb[] = [
                'title' => \is_string($title) && '' !== $title ? $title : null,
                'url' => \is_string($url) && '' !== $url ? $url : null,
            ];
        }

        return $breadcrumb;
    }
}
