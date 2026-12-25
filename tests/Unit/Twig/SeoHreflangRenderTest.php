<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Service\WordpressService;
use App\Service\YouTubeService;
use App\Sulu\Service\LatestArticlesService;
use App\Twig\NcaTwigExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class SeoHreflangRenderTest extends TestCase
{
    public function test_hreflangAndXDefaultRenderTheSameAbsoluteUrlAsTheCanonical(): void
    {
        $path = '/de/glossare/php-glossar/phpstan';
        $expected = 'https://nevercodealone.de' . $path;

        // a preview host, to prove the live domain is forced
        $request = Request::create('https://preview.example.test' . $path);
        $request->setLocale('de');
        $request->attributes->set('structure', true);

        $twig = new Environment(
            new FilesystemLoader(\dirname(__DIR__, 3) . '/templates/bundles/SuluWebsiteBundle/Extension'),
            ['strict_variables' => true],
        );
        $twig->addExtension(new NcaTwigExtension(
            $this->createMock(YouTubeService::class),
            $this->createMock(WordpressService::class),
            $this->createMock(LatestArticlesService::class),
            $this->createMock(RequestStack::class),
        ));
        // only parsed, never called: the deprecated "urls" branch of the template
        $twig->addFunction(new TwigFunction('sulu_content_path', static fn (string $url): string => $url));
        $twig->addGlobal('app', ['request' => $request]);

        $html = $twig->render('seo.html.twig', [
            'content' => ['title' => 'PHPStan'],
            'seo' => [],
            'shadowBaseLocale' => null,
            'localizations' => ['de' => ['locale' => 'de', 'url' => $path]],
        ]);

        $this->assertSame($expected, $this->href($html, 'hreflang="de"'));
        $this->assertSame($expected, $this->href($html, 'hreflang="x-default"'));
        $this->assertSame($expected, $this->href($html, 'rel="canonical"'));
    }

    private function href(string $html, string $attribute): ?string
    {
        foreach (\explode('<link ', $html) as $tag) {
            if (\str_contains($tag, $attribute) && 1 === \preg_match('/href="([^"]*)"/', $tag, $match)) {
                return $match[1];
            }
        }

        return null;
    }
}
