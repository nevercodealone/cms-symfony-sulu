<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sulu\Service;

use App\Sulu\Service\ExcerptHeroResolver;
use PHPUnit\Framework\TestCase;

class ExcerptHeroResolverTest extends TestCase
{
    private ExcerptHeroResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new ExcerptHeroResolver();
    }

    /**
     * @return array<string, mixed> a complete block as the website resolver delivers it
     */
    private function completeBlock(): array
    {
        return [
            'type' => 'excerpt-image',
            'headline' => 'legacy headline, never rendered',
            'heroHeadline' => 'AI CMS: Website pflegen ohne Backend',
            'heroTrust' => [
                ['title' => '20+ Jahre', 'label' => '20+ Jahre', 'icon' => 'verified'],
                ['title' => 'Echte Profis', 'label' => 'Echte Profis', 'icon' => 'terminal'],
                ['title' => 'Hosting in Deutschland', 'label' => 'Hosting in Deutschland', 'icon' => 'shield_lock'],
            ],
            'heroUse' => 'Bestehende Websites 1:1 übernehmen und per Mail oder ChatGPT pflegen.',
            'heroWhy' => ['title' => 'Warum NCA', 'text' => 'Über 20 Jahre Entwickler-Praxis — direkt ohne Agentur-Floskeln.'],
            'heroPrimaryText' => 'Erstgespräch buchen',
            'heroPrimaryPage' => ['url' => '/kontakt'],
            'heroSecondaryText' => 'Praxisbeispiel ansehen',
            'heroSecondaryPage' => ['url' => '/ki-cms'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function excerptWithImage(): array
    {
        return ['image' => ['title' => 'AI CMS', 'thumbnails' => ['excerpt-hero.webp' => '/hero.webp']]];
    }

    public function testResolvesACompleteHero(): void
    {
        $result = $this->resolver->resolve($this->completeBlock(), $this->excerptWithImage());

        self::assertNotNull($result);
        self::assertSame('AI CMS: Website pflegen ohne Backend', $result['headline']);
        self::assertSame('Bestehende Websites 1:1 übernehmen und per Mail oder ChatGPT pflegen.', $result['use']);
        self::assertSame('Über 20 Jahre Entwickler-Praxis — direkt ohne Agentur-Floskeln.', $result['why']);
        self::assertSame('Erstgespräch buchen', $result['primaryText']);
        self::assertSame('/kontakt', $result['primaryUrl']);
        self::assertSame('Praxisbeispiel ansehen', $result['secondaryText']);
        self::assertSame('/ki-cms', $result['secondaryUrl']);
    }

    public function testKeepsTheTrustPointOrder(): void
    {
        $block = $this->completeBlock();
        $block['heroTrust'] = array_reverse($block['heroTrust']);

        $result = $this->resolver->resolve($block, $this->excerptWithImage());

        self::assertNotNull($result);
        self::assertSame(
            [
                ['label' => 'Hosting in Deutschland', 'icon' => 'shield_lock'],
                ['label' => 'Echte Profis', 'icon' => 'terminal'],
                ['label' => '20+ Jahre', 'icon' => 'verified'],
            ],
            $result['trust'],
        );
    }

    public function testTrimsSurroundingWhitespace(): void
    {
        $block = $this->completeBlock();
        $block['heroHeadline'] = '  AI CMS: Website pflegen ohne Backend  ';

        $result = $this->resolver->resolve($block, $this->excerptWithImage());

        self::assertNotNull($result);
        self::assertSame('AI CMS: Website pflegen ohne Backend', $result['headline']);
    }

    /**
     * @dataProvider provideMissingField
     *
     * @param array<string, mixed> $block
     */
    public function testReturnsNullWhenAFieldIsMissing(array $block, string $field): void
    {
        unset($block[$field]);

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideMissingField(): iterable
    {
        $fields = [
            'heroHeadline', 'heroUse', 'heroWhy',
            'heroPrimaryText', 'heroPrimaryPage', 'heroSecondaryText', 'heroSecondaryPage',
        ];

        foreach ($fields as $field) {
            $block = [
                'type' => 'excerpt-image',
                'heroHeadline' => 'AI CMS: Website pflegen ohne Backend',
                'heroTrust' => [
                    ['label' => '20+ Jahre', 'icon' => 'verified'],
                    ['label' => 'Echte Profis', 'icon' => 'terminal'],
                    ['label' => 'Hosting in Deutschland', 'icon' => 'shield_lock'],
                ],
                'heroUse' => 'Bestehende Websites übernehmen.',
                'heroWhy' => ['text' => 'Über 20 Jahre Entwickler-Praxis.'],
                'heroPrimaryText' => 'Erstgespräch buchen',
                'heroPrimaryPage' => ['url' => '/kontakt'],
                'heroSecondaryText' => 'Praxisbeispiel ansehen',
                'heroSecondaryPage' => ['url' => '/ki-cms'],
            ];
            unset($block[$field]);

            yield "missing $field" => [$block, $field];
        }
    }

    /**
     * @dataProvider provideEmptyText
     */
    public function testWhitespaceOnlyCountsAsEmpty(string $value): void
    {
        $block = $this->completeBlock();
        $block['heroHeadline'] = $value;

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEmptyText(): iterable
    {
        yield 'empty string' => [''];
        yield 'spaces' => ['   '];
        yield 'newlines and tabs' => [" \n\t "];
    }

    public function testReturnsNullWithoutExcerptImage(): void
    {
        self::assertNull($this->resolver->resolve($this->completeBlock(), null));
        self::assertNull($this->resolver->resolve($this->completeBlock(), []));
        self::assertNull($this->resolver->resolve($this->completeBlock(), ['image' => null]));
        self::assertNull($this->resolver->resolve($this->completeBlock(), ['image' => '']));
    }

    public function testAcceptsTheMediaObjectOfTheWebsiteView(): void
    {
        $image = new \stdClass();
        $image->thumbnails = ['excerpt-hero.webp' => '/media/excerpt-hero.webp'];

        $result = $this->resolver->resolve($this->completeBlock(), ['image' => $image]);

        self::assertNotNull($result);
        self::assertSame('AI CMS: Website pflegen ohne Backend', $result['headline']);
    }

    /**
     * @dataProvider provideWrongTrustCount
     */
    public function testReturnsNullWithTheWrongNumberOfTrustPoints(int $count): void
    {
        $block = $this->completeBlock();
        $block['heroTrust'] = array_slice($block['heroTrust'], 0, $count);
        if ($count > 3) {
            $block['heroTrust'][] = ['label' => 'KI Workshops', 'icon' => 'co_present'];
        }

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    /**
     * Two selected snippets mean one of the three is not published: the
     * website resolution drops it, the count check switches the hero off.
     */
    public function testUnpublishedTrustSnippetIsDroppedAndDisablesTheHero(): void
    {
        $block = $this->completeBlock();
        \array_pop($block['heroTrust']); // one of the three references is not published

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    public function testUnpublishedWhySnippetDisablesTheHero(): void
    {
        $block = $this->completeBlock();
        $block['heroWhy'] = null;

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    /**
     * An unpublished button page arrives as an empty selection.
     */
    public function testUnpublishedButtonPageDisablesTheHero(): void
    {
        $block = $this->completeBlock();
        $block['heroPrimaryPage'] = [];

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideWrongTrustCount(): iterable
    {
        yield 'no trust point' => [0];
        yield 'two trust points' => [2];
        yield 'four trust points' => [4];
    }

    public function testTrustPointWithoutLabelDisablesTheHero(): void
    {
        $block = $this->completeBlock();
        $block['heroTrust'][1] = ['title' => 'Echte Profis', 'label' => ' ', 'icon' => 'terminal'];

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    public function testWhySnippetWithWhitespaceTextDisablesTheHero(): void
    {
        $block = $this->completeBlock();
        $block['heroWhy'] = ['title' => 'Warum NCA', 'text' => ' '];

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }

    public function testLegacyBlockWithoutHeroFieldsReturnsNull(): void
    {
        $block = ['type' => 'excerpt-image', 'headline' => 'legacy headline'];
        // orphaned old data must not leak into the hero
        $block['items'] = [['type' => 'description', 'description' => '<p>old orphaned text</p>']];

        self::assertNull($this->resolver->resolve($block, $this->excerptWithImage()));
    }
}
