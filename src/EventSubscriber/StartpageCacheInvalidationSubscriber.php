<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Page\Domain\Event\PageWorkflowTransitionAppliedEvent;
use Sulu\Page\Domain\Model\PageInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Purges the startpage from the HTTP cache whenever a page is published or unpublished.
 *
 * The latest-articles block on the startpage lists the most recently created published
 * pages, but Sulu only tags a cached response with the uuids it actually rendered (the
 * six listed articles and the startpage itself). Publishing a new page therefore purges
 * nothing on the startpage, and the 7 day cache lifetime of the tailwind template keeps
 * the stale article list. Invalidating the tag of the startpage page purges every cached
 * startpage response (all localizations), because each response carries its own page uuid.
 */
final class StartpageCacheInvalidationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ?CacheManagerInterface $cacheManager,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PageWorkflowTransitionAppliedEvent::class => 'onWorkflowTransition',
        ];
    }

    public function onWorkflowTransition(PageWorkflowTransitionAppliedEvent $event): void
    {
        if (null === $this->cacheManager) {
            return; // no proxy client configured (dev/test), nothing to purge
        }

        if (!\in_array($event->getWorkflowTransitionName(), [
            WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH,
            WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH,
        ], true)) {
            // only transitions that change the set of published pages can change the list
            return;
        }

        foreach ($this->findStartpageUuids() as $uuid) {
            $this->cacheManager->invalidateTag($uuid);
        }
    }

    /**
     * The webspace startpages are the pages without a parent page.
     *
     * @return list<string>
     */
    private function findStartpageUuids(): array
    {
        /** @var list<string> $uuids */
        $uuids = $this->entityManager->createQueryBuilder()
            ->select('page.uuid')
            ->from(PageInterface::class, 'page')
            ->where('page.parent IS NULL')
            ->getQuery()
            ->getSingleColumnResult();

        return $uuids;
    }
}
