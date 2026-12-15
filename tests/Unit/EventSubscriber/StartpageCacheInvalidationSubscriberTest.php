<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\StartpageCacheInvalidationSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\HttpCacheBundle\Cache\CacheManagerInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Sulu\Page\Domain\Event\PageWorkflowTransitionAppliedEvent;
use Sulu\Page\Domain\Model\PageInterface;

class StartpageCacheInvalidationSubscriberTest extends TestCase
{
    private CacheManagerInterface&MockObject $cacheManager;

    private EntityManagerInterface&MockObject $entityManager;

    private StartpageCacheInvalidationSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->cacheManager = $this->createMock(CacheManagerInterface::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->subscriber = new StartpageCacheInvalidationSubscriber(
            $this->cacheManager,
            $this->entityManager,
        );
    }

    public function test_publishTransitionInvalidatesTagOfEveryStartpage(): void
    {
        $this->mockStartpageUuids('f676c633-5556-4d1b-88ce-0652dc8126e8', 'another-root-uuid');

        $invalidatedTags = [];
        $this->cacheManager->method('invalidateTag')
            ->willReturnCallback(static function (string $tag) use (&$invalidatedTags): void {
                $invalidatedTags[] = $tag;
            });

        $this->subscriber->onWorkflowTransition($this->createEvent(WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH));

        $this->assertSame(
            ['f676c633-5556-4d1b-88ce-0652dc8126e8', 'another-root-uuid'],
            $invalidatedTags,
        );
    }

    public function test_unpublishTransitionInvalidatesStartpageTag(): void
    {
        $this->mockStartpageUuids('f676c633-5556-4d1b-88ce-0652dc8126e8');

        $this->cacheManager->expects($this->once())
            ->method('invalidateTag')
            ->with('f676c633-5556-4d1b-88ce-0652dc8126e8');

        $this->subscriber->onWorkflowTransition($this->createEvent(WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH));
    }

    public function test_nonPublishTransitionNeitherInvalidatesNorQueries(): void
    {
        $this->cacheManager->expects($this->never())->method('invalidateTag');
        $this->entityManager->expects($this->never())->method('createQueryBuilder');

        $this->subscriber->onWorkflowTransition($this->createEvent(WorkflowInterface::WORKFLOW_TRANSITION_CREATE_DRAFT));
    }

    public function test_missingCacheManagerIsIgnored(): void
    {
        $this->entityManager->expects($this->never())->method('createQueryBuilder');

        $subscriber = new StartpageCacheInvalidationSubscriber(null, $this->entityManager);

        $subscriber->onWorkflowTransition($this->createEvent(WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH));
    }

    public function test_subscribesToPageWorkflowTransitionEvent(): void
    {
        $this->assertSame(
            [PageWorkflowTransitionAppliedEvent::class => 'onWorkflowTransition'],
            StartpageCacheInvalidationSubscriber::getSubscribedEvents(),
        );
    }

    private function createEvent(string $transitionName): PageWorkflowTransitionAppliedEvent
    {
        return new PageWorkflowTransitionAppliedEvent(
            $this->createMock(PageInterface::class),
            $transitionName,
            'de',
        );
    }

    /**
     * @param string ...$uuids
     */
    private function mockStartpageUuids(string ...$uuids): void
    {
        $query = $this->createMock(Query::class);
        $query->method('getSingleColumnResult')->willReturn(\array_values($uuids));

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);

        $this->entityManager->method('createQueryBuilder')->willReturn($queryBuilder);
    }
}
