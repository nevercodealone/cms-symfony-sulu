<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\SecurityHeadersSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class SecurityHeadersSubscriberTest extends TestCase
{
    public function test_websiteGetsTheContentSecurityPolicyAndTheAdminDoesNot(): void
    {
        $website = $this->respond('/de/glossare/php-glossar/phpstan');
        $admin = $this->respond('/admin/');

        $policy = (string) $website->headers->get(SecurityHeadersSubscriber::CSP_HEADER);
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);

        $this->assertFalse($admin->headers->has('Content-Security-Policy'));
        $this->assertFalse($admin->headers->has('Content-Security-Policy-Report-Only'));

        // the headers that were there before stay on both
        foreach ([$website, $admin] as $response) {
            $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }
    }

    private function respond(string $path): Response
    {
        $response = new Response();
        (new SecurityHeadersSubscriber())->onResponse(new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            Request::create('https://nevercodealone.de' . $path),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        ));

        return $response;
    }
}
