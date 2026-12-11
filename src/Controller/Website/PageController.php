<?php

declare(strict_types=1);

namespace App\Controller\Website;

use App\Service\WordpressService;
use App\Service\YouTubeService;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Bundle\HeadlessBundle\Controller\HeadlessWebsiteController;
use Sulu\Content\Domain\Model\AuditableInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controller of every page template.
 *
 * Adds the template variables the Twig templates were written against on Sulu 2 (id, uuid, urls,
 * created, changed, published) to the Sulu 3 parameters, plus the data of the special pages.
 *
 * @template T of DimensionContentInterface
 *
 * @extends HeadlessWebsiteController<T>
 */
class PageController extends HeadlessWebsiteController
{
    private const TRAINING_PLAYLIST = 'PLKrKzhBjw2Y88YH-UCWs6irEQfiGdzD2X';

    /**
     * Parameters of the running action, merged into the template parameters.
     *
     * @var array<string, mixed>
     */
    private array $additionalParameters = [];

    /**
     * @param T $object
     */
    public function trainingOverview(
        Request $request,
        DimensionContentInterface $object,
        string $view,
        YouTubeService $youTubeService,
        bool $preview = false,
        bool $partial = false,
    ): Response {
        return $this->renderWith(
            ['videoList' => $youTubeService->getItemsFromChannel(self::TRAINING_PLAYLIST)],
            $request,
            $object,
            $view,
            $preview,
            $partial,
        );
    }

    /**
     * @param T $object
     */
    public function conferencePage(
        Request $request,
        DimensionContentInterface $object,
        string $view,
        bool $preview = false,
        bool $partial = false,
    ): Response {
        return $this->renderWith(
            ['sourceParam' => $this->getSourceParam($request)],
            $request,
            $object,
            $view,
            $preview,
            $partial,
        );
    }

    /**
     * @param T $object
     */
    public function homepage(
        Request $request,
        DimensionContentInterface $object,
        string $view,
        WordpressService $wordpressService,
        bool $preview = false,
        bool $partial = false,
    ): Response {
        return $this->renderWith(
            ['blogList' => $wordpressService->getItemsFromBlog()],
            $request,
            $object,
            $view,
            $preview,
            $partial,
        );
    }

    /**
     * @param T $object
     *
     * @return array<string, mixed>
     */
    protected function resolveSuluParameters(DimensionContentInterface $object, string $webspaceKey, bool $normalize): array
    {
        $parameters = parent::resolveSuluParameters($object, $webspaceKey, $normalize);

        return \array_merge(
            $parameters,
            $this->legacyParameters($object, $parameters),
            $this->additionalParameters,
        );
    }

    /**
     * @param T $object
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed>
     */
    private function legacyParameters(DimensionContentInterface $object, array $parameters): array
    {
        $id = (string) $object->getResource()->getId();

        $urls = [];
        $localizations = $parameters['localizations'] ?? [];
        if (\is_array($localizations)) {
            foreach ($localizations as $locale => $localization) {
                if (\is_array($localization) && \is_string($localization['url'] ?? null)) {
                    $urls[(string) $locale] = $localization['url'];
                }
            }
        }

        return [
            'id' => $id,
            'uuid' => $id,
            'urls' => $urls,
            'created' => $object instanceof AuditableInterface ? $object->getCreated() : null,
            'changed' => $object instanceof AuditableInterface ? $object->getChanged() : null,
            'published' => $object instanceof WorkflowInterface ? $object->getWorkflowPublished() : null,
        ];
    }

    protected function getSourceParam(Request $request): string
    {
        $aff = 'website';

        $queryGet = $request->query->get('aff');
        if (null !== $queryGet && '' !== $queryGet) {
            $aff = $queryGet;
        }

        return '?aff=' . $aff;
    }

    /**
     * @param array<string, mixed> $additionalParameters
     * @param T $object
     */
    private function renderWith(
        array $additionalParameters,
        Request $request,
        DimensionContentInterface $object,
        string $view,
        bool $preview,
        bool $partial,
    ): Response {
        $this->additionalParameters = $additionalParameters;

        try {
            return $this->indexAction($request, $object, $view, $preview, $partial);
        } finally {
            $this->additionalParameters = [];
        }
    }
}
