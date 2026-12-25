<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Html\NoopenerLinkRewriter;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class NoopenerLinkSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly NoopenerLinkRewriter $rewriter,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // after the Sulu MarkupListener (-10), which turns sulu-link tags into anchors
        return [KernelEvents::RESPONSE => ['onResponse', -20]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || \str_starts_with($event->getRequest()->getPathInfo(), '/admin')) {
            return;
        }

        $response = $event->getResponse();
        $content = $response->getContent();

        if (!\is_string($content) || !\str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return;
        }

        $response->setContent($this->rewriter->rewrite($content));
    }
}
