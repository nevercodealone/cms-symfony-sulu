<?php

declare(strict_types=1);

namespace App\Sulu\Service;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Page\Domain\Model\PageDimensionContentInterface;

/**
 * Returns the UUIDs of the most recently created published pages.
 *
 * The page repository cannot sort by creation date, so this is one query on the published
 * (live stage) localized page contents. The webspace root page is left out.
 */
class LatestArticlesService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return list<string> UUIDs sorted by created date DESC
     */
    public function findLatestArticleUuids(int $limit, string $locale): array
    {
        if ($limit < 1) {
            return [];
        }

        /** @var list<array{uuid: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('page.uuid AS uuid')
            ->from(PageDimensionContentInterface::class, 'content')
            ->innerJoin('content.page', 'page')
            ->where('content.stage = :stage')
            ->andWhere('content.version = :version')
            ->andWhere('content.locale = :locale')
            ->andWhere('content.workflowPlace = :place')
            ->andWhere("content.title IS NOT NULL AND content.title <> ''")
            ->andWhere('page.parent IS NOT NULL')
            ->orderBy('content.created', 'DESC')
            ->addOrderBy('page.uuid', 'ASC')
            ->setParameter('stage', DimensionContentInterface::STAGE_LIVE)
            ->setParameter('version', DimensionContentInterface::CURRENT_VERSION)
            ->setParameter('locale', $locale)
            ->setParameter('place', WorkflowInterface::WORKFLOW_PLACE_PUBLISHED)
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return \array_map(static fn (array $row): string => $row['uuid'], $rows);
    }
}
