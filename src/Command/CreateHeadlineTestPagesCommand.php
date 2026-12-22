<?php

declare(strict_types=1);

namespace App\Command;

use Sulu\Bundle\AdminBundle\Application\BlockIdGenerator\BlockIdGeneratorInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Mcp\Application\Content\ContentMetadataMapper;
use Sulu\Mcp\Application\Content\ContentTypeResolver;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Page\Application\Message\CreatePageMessage;
use Sulu\Page\Application\Message\RemovePageMessage;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Model\PageDimensionContentInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Creates the two local rehearsal pages for the headline-counting change
 * (openspec/changes/add-excerpt-hero-layout, D4): a complete excerpt hero
 * plus every headline-bearing tailwind block — hero first on one page,
 * hero last on the other. ExcerptHeroHeadlineCountingFunctionalTest runs
 * against them. Local-only helper: the hardcoded ids exist only in the
 * local ddev clone.
 */
#[AsCommand(
    name: 'app:headline-test-pages:create',
    description: 'Create and publish the two local headline-counting test pages (local ids, reproducible with --reset)',
)]
class CreateHeadlineTestPagesCommand extends Command
{
    use HandleTrait;

    private const PARENT_UUID = 'c5f0455b-09a3-495e-8daa-6d5c60c9187d';
    private const WEBSPACE = 'example';
    private const LOCALE = 'de';
    private const MEDIA_ID = 1140;

    private const HERO_TRUST = [
        '01a29b56-7d1e-79d1-8165-05e7703191a4',
        '01a29b56-7e78-7ce1-a3c2-6f81688d61b3',
        '01a29b56-8004-71a9-9eed-86c461487252',
    ];
    private const HERO_WHY = '01a29b56-826b-71cf-8dd5-e3fc1452d622';
    private const HERO_PRIMARY_PAGE = '9383ac20-c345-4e43-b146-f119602148f9';
    private const HERO_SECONDARY_PAGE = 'e89c79a6-aaf5-4a2e-831a-6b8a8c45197e';
    private const HERO_USE = 'Bestehende Websites 1:1 übernehmen und per Mail oder ChatGPT pflegen.';

    private const PAGES = [
        [
            'title' => 'Headline Counting Hero First',
            'url' => '/headline-counting-hero-first',
            'heroHeadline' => 'Zählung Excerpt Hero vorweg',
            'heroFirst' => true,
        ],
        [
            'title' => 'Headline Counting Hero Last',
            'url' => '/headline-counting-hero-last',
            'heroHeadline' => 'Zählung Excerpt Hero am Schluss',
            'heroFirst' => false,
        ],
    ];

    public function __construct(
        MessageBusInterface $messageBus,
        private readonly PageRepositoryInterface $pageRepository,
        private readonly BlockIdGeneratorInterface $blockIdGenerator,
        private readonly ContentMetadataMapper $contentMetadataMapper,
        private readonly ContentTypeResolver $contentTypeResolver,
    ) {
        $this->messageBus = $messageBus;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('reset', null, InputOption::VALUE_NONE, 'Remove existing test pages under the parent first');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('reset')) {
            $this->removeExistingPages($output);
        }

        foreach (self::PAGES as $pageConfig) {
            $blocks = $this->buildBlocks($pageConfig['heroHeadline'], $pageConfig['heroFirst']);
            $data = [
                'blocks' => $blocks,
                'locale' => self::LOCALE,
                'template' => 'tailwind',
                'title' => $pageConfig['title'],
                'url' => $pageConfig['url'],
            ];

            $data = $this->contentMetadataMapper->applyExcerpt($data, [
                'title' => $pageConfig['title'],
                'description' => 'Lokale Testseite für die H1-Zählung (headline counting).',
                'image' => ['id' => self::MEDIA_ID],
            ], self::LOCALE);
            if (isset($data['error'])) {
                $output->writeln('<error>Excerpt error: ' . $data['error'] . '</error>');

                return Command::FAILURE;
            }

            /** @var PageInterface $page */
            $page = $this->handle(new Envelope(
                new CreatePageMessage(self::WEBSPACE, self::PARENT_UUID, $data),
                [new EnableFlushStamp()],
            ));

            $uuid = $page->getUuid();
            $this->handle(new Envelope(
                $this->contentTypeResolver->createTransitionMessage('pages', $uuid, self::LOCALE, 'publish'),
                [new EnableFlushStamp()],
            ));

            $output->writeln(\sprintf('Created and published "%s" as %s', $pageConfig['title'], $uuid));
        }

        return Command::SUCCESS;
    }

    /**
     * @return array<array<string, mixed>>
     */
    private function buildBlocks(string $heroHeadline, bool $heroFirst): array
    {
        $excerptImage = [
            'type' => 'excerpt-image',
            'headline' => '',
            'heroHeadline' => $heroHeadline,
            'heroTrust' => self::HERO_TRUST,
            'heroWhy' => self::HERO_WHY,
            'heroPrimaryText' => 'Erstgespräch buchen',
            'heroPrimaryPage' => self::HERO_PRIMARY_PAGE,
            'heroSecondaryText' => 'Praxisbeispiel ansehen',
            'heroSecondaryPage' => self::HERO_SECONDARY_PAGE,
            'heroUse' => self::HERO_USE,
        ];

        $blocks = [
            [
                'type' => 'hero',
                'image' => ['ids' => [self::MEDIA_ID]],
                'headline' => 'Zählung Hero Block',
                'description' => '<p>Zählungstext Hero Block.</p>',
                'buttonText' => 'Mehr erfahren',
                'url' => 'https://nevercodealive.de',
            ],
            [
                'type' => 'image-with-flags',
                'headline' => 'Zählung Bild mit Flaggen',
                'image' => ['ids' => [self::MEDIA_ID]],
            ],
            [
                'type' => 'list',
                'subline' => 'Zählung Subline Liste',
                'headline' => 'Zählung Liste',
                'description' => '<p>Zählungstext Liste.</p>',
                'items' => [
                    ['type' => 'item', 'headline' => 'Zählung Listenpunkt', 'description' => '<p>Zählungstext Listenpunkt.</p>'],
                ],
            ],
            [
                'type' => 'kudos',
                'subline' => 'Zählung Subline Kudos',
                'headline' => 'Zählung Kudos',
                'kudos' => [
                    ['type' => 'kudo', 'person' => 'Zählungsperson', 'text' => 'Zählungstext Kudo.'],
                ],
            ],
            [
                'type' => 'joboffer',
                'subline' => 'Zählung Subline Joboffer',
                'headline' => 'Zählung Joboffer',
                'description' => '<p>Zählungstext Joboffer.</p>',
                'jobtype' => 'remote',
                'applicationUrl' => 'https://nevercodealone.de/karriere',
                'applicationButton' => 'Jetzt bewerben',
            ],
            [
                'type' => 'listwithimages',
                'subline' => 'Zählung Subline Liste mit Bildern',
                'headline' => 'Zählung Liste mit Bildern',
                'description' => '<p>Zählungstext Liste mit Bildern.</p>',
                'items' => [
                    [
                        'type' => 'item',
                        'image' => ['ids' => [self::MEDIA_ID]],
                        'imageAlt' => 'Zählungsbild',
                        'headline' => 'Zählung Listenelement',
                        'description' => '<p>Zählungstext Listenelement.</p>',
                    ],
                ],
            ],
            [
                'type' => 'pricing',
                'subline' => 'Zählung Subline Pricing',
                'headline' => 'Zählung Pricing',
                'description' => '<p>Zählungstext Pricing.</p>',
                'plans' => [
                    [
                        'type' => 'plan',
                        'name' => 'Zählungstarif',
                        'price' => 'auf Anfrage',
                        'description' => 'Zählungstext Tarif',
                        'popular' => false,
                        'url' => 'https://nevercodealive.de',
                        'buttonText' => 'Anfragen',
                        'features' => [
                            ['type' => 'feature', 'text' => 'Zählungsfeature'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'overview-table',
                'subline' => 'Zählung Subline Übersichtstabelle',
                'headline' => 'Zählung Übersichtstabelle',
                'description' => '<p>Zählungstext Übersichtstabelle.</p>',
                'headers' => [
                    ['type' => 'header', 'text' => 'Zählungsspalte 1'],
                    ['type' => 'header', 'text' => 'Zählungsspalte 2'],
                ],
                'rows' => [
                    [
                        'type' => 'row',
                        'cells' => [
                            ['type' => 'cell', 'text' => 'Zählungszelle 1'],
                            ['type' => 'cell', 'text' => 'Zählungszelle 2'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'heroslider',
                'headline' => 'Zählung Heroslider',
                'description' => '<p>Zählungstext Heroslider.</p>',
                'images' => ['ids' => [self::MEDIA_ID]],
            ],
            [
                'type' => 'hero-startpage',
                'image' => ['ids' => [self::MEDIA_ID]],
                'textone' => 'Zählung',
                'texttwo' => 'Startpage',
                'description' => '<p>Zählungstext Startpage.</p>',
            ],
            [
                'type' => 'hero-default',
                'subline' => 'Zählung Subline Hero Default',
                'headline' => 'Zählung Hero Default',
                'description' => '<p>Zählungstext Hero Default.</p>',
                'actionText' => 'Mehr erfahren',
                'url' => 'https://nevercodealive.de',
            ],
        ];

        $blocks = $heroFirst ? array_merge([$excerptImage], $blocks) : array_merge($blocks, [$excerptImage]);

        return \array_map(
            fn (array $block) => $this->assignBlockIds($block),
            $blocks,
        );
    }

    /**
     * @param array<array-key, mixed> $block
     *
     * @return array<array-key, mixed>
     */
    private function assignBlockIds(array $block): array
    {
        if (isset($block['type']) && \is_string($block['type']) && !isset($block['_id'])) {
            $block['_id'] = $this->blockIdGenerator->generateId();
        }

        foreach ($block as $key => $value) {
            if (!\is_array($value) || !\array_is_list($value) || [] === $value) {
                continue;
            }
            $block[$key] = \array_map(
                fn (mixed $item) => \is_array($item) ? $this->assignBlockIds($item) : $item,
                $value,
            );
        }

        return $block;
    }

    private function removeExistingPages(OutputInterface $output): void
    {
        $pages = $this->pageRepository->findBy(
            [
                'parentId' => self::PARENT_UUID,
                'locale' => self::LOCALE,
                'stage' => DimensionContentInterface::STAGE_DRAFT,
            ],
            [],
            [PageRepositoryInterface::GROUP_SELECT_PAGE_ADMIN => true],
        );

        $titles = \array_column(self::PAGES, 'title');

        foreach ($pages as $page) {
            // read the title from the eager-loaded draft dimension content:
            // resolving through the ContentManager would attach aggregated
            // entities that break the flush of the removal message
            $title = null;
            foreach ($page->getDimensionContents() as $dimensionContent) {
                if ($dimensionContent instanceof PageDimensionContentInterface
                    && self::LOCALE === $dimensionContent->getLocale()
                    && DimensionContentInterface::STAGE_DRAFT === $dimensionContent->getStage()) {
                    $title = $dimensionContent->getTitle();

                    break;
                }
            }

            if (null === $title || !\in_array($title, $titles, true)) {
                continue;
            }

            $this->handle(new Envelope(
                new RemovePageMessage(['uuid' => $page->getUuid()], self::LOCALE),
                [new EnableFlushStamp()],
            ));
            $output->writeln(\sprintf(
                'Removed existing page "%s" (%s)',
                $title,
                $page->getUuid(),
            ));
        }
    }
}
