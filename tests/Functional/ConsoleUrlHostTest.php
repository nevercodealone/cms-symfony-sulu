<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Kernel;
use Sulu\Component\HttpKernel\SuluKernel;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Page URLs built without an HTTP request (console commands, MCP page publish)
 * must use the host of APP_URL. The AI search index stores these URLs, so the
 * Symfony default would put http://localhost into the result links.
 */
class ConsoleUrlHostTest extends KernelTestCase
{
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel(
            $options['environment'] ?? 'test',
            (bool) ($options['debug'] ?? true),
            SuluKernel::CONTEXT_WEBSITE,
        );
    }

    public function testPageUrlWithoutRequestUsesAppUrlHost(): void
    {
        $kernel = self::bootKernel();
        $container = self::getContainer();

        $appUrl = rtrim((string) ($_SERVER['APP_URL'] ?? $_ENV['APP_URL'] ?? ''), '/');
        self::assertNotSame('', $appUrl, 'APP_URL must be set');

        /** @var WebspaceManagerInterface $webspaceManager */
        $webspaceManager = $container->get('sulu_core.webspace.webspace_manager');

        $url = $webspaceManager->findUrlByResourceLocator(
            '/glossare',
            $kernel->getEnvironment(),
            'de',
            'example',
        );

        self::assertSame($appUrl . '/de/glossare', $url);
    }
}
