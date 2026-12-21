<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Bridge\StorageKit;

/**
 * The security user of a person key, for StorageKit's upload (contract 5.2: StorageKit's upload needs a user object;
 * its adapter finds it by the key). Required by `store: storage_kit`.
 */
interface StorageKitUserResolverInterface
{
    /**
     * The user object of a person key, or null when there is none (the publish is refused with 503).
     */
    public function user(string $personKey): ?object;
}
