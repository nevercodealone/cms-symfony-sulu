<?php

declare(strict_types=1);

namespace App\Sulu\Contact;

use JMS\Serializer\SerializationContext;
use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use Sulu\Component\Serializer\ArraySerializerInterface;
use Sulu\Content\Application\ResourceLoader\Loader\ResourceLoaderInterface;

/**
 * Hands contacts and accounts to the Twig templates as arrays, in the shape Sulu 2 gave them.
 *
 * Sulu 3 resolves contact selections to API objects. The templates read keys that only exist in the
 * serialized form (contactDetails.websites[].websiteType, socialMedia[].username, avatar.thumbnails),
 * so the selection is serialized here with the groups the Sulu 2 content type used.
 */
final class SerializedContactResourceLoader implements ResourceLoaderInterface
{
    public function __construct(
        private readonly ResourceLoaderInterface $inner,
        private readonly ArraySerializerInterface $serializer,
        private readonly string $key,
    ) {
    }

    public function load(array $ids, ?string $locale, array $params = []): array
    {
        $result = [];
        foreach ($this->inner->load($ids, $locale, $params) as $id => $resource) {
            $result[$id] = \is_object($resource) ? $this->serialize($resource) : $resource;
        }

        return $result;
    }

    public static function getKey(): string
    {
        // The key comes from the tag of the decorated service (contact or account).
        return 'contact';
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(object $resource): array
    {
        $groups = 'account' === $this->key || $resource instanceof AccountInterface
            ? ['fullAccount', 'partialContact', 'partialCategory']
            : ['fullContact', 'partialAccount', 'partialCategory'];

        return $this->serializer->serialize(
            $resource,
            SerializationContext::create()->setGroups($groups)->setSerializeNull(true),
        );
    }
}
