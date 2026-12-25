<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    /**
     * Report-Only first: the browser reports violations in its console and
     * blocks nothing. Switch to "Content-Security-Policy" once the page types
     * are clean.
     */
    public const CSP_HEADER = 'Content-Security-Policy-Report-Only';

    /**
     * 'unsafe-inline' is needed for the inline scripts and style attributes
     * of the layouts; a nonce is not possible, pages come from the HTTP cache.
     * Other hosts: Matomo, Google Maps (conference page), YouTube and Google
     * Maps embeds. Fonts and libraries are served from public/.
     */
    private const CSP = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' https://stats.nevercodealone.de https://maps.googleapis.com https://maps.gstatic.com",
        "style-src 'self' 'unsafe-inline'",
        "font-src 'self' data:",
        "img-src 'self' data: https:",
        'frame-src https://www.youtube.com https://www.youtube-nocookie.com https://www.google.com',
        "connect-src 'self' https://stats.nevercodealone.de https://maps.googleapis.com",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
    ];

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onResponse'];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // the Sulu admin and its preview have their own scripts and frames
        if (!\str_starts_with($event->getRequest()->getPathInfo(), '/admin')) {
            $response->headers->set(self::CSP_HEADER, \implode('; ', self::CSP));
        }
    }
}
