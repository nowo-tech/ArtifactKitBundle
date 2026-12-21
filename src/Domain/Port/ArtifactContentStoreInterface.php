<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Testing\ArtifactContentStoreContractTestCase;

/**
 * Where the bytes live (contract 5.2). Required: without it the container does not build; StorageKit is optional
 * (`store: storage_kit`).
 *
 * - `put()` is called **before** the transaction, outside any lock. If the transaction fails the kit expires only what
 *   that request stored.
 * - `keep()` is called after each commit and, by the daily command, for every reference in use before it expires
 *   anything: a store that cleans unreferenced objects by itself must wait at least 48 hours.
 * - A reference of another scope or artifact opens nothing. No method returns an address for a browser, and a local
 *   path never leaves the server.
 * - `open()` returns a stream before the object has arrived; nobody holds it whole, in memory or in a temporary file.
 *
 * Adapter test kit: {@see ArtifactContentStoreContractTestCase}.
 */
interface ArtifactContentStoreInterface
{
    /**
     * Reads the source to its end; returns its own reference (at most 255 characters).
     */
    public function put(ArtifactContentSource $source, ArtifactContentOwner $owner): string;

    /**
     * Marks references as in use from now on; after the commit; may be repeated.
     *
     * @param list<string> $references
     */
    public function keep(array $references): void;

    /**
     * Opens the bytes of a reference of this scope and artifact.
     *
     * @throws StoreUnavailableException when the reference is unknown, of another scope or artifact, or the store fails
     */
    public function open(string $reference, string $scopeKey, string $artifactId): ArtifactContentStream;

    /**
     * References gone at once for `open()`; deleted now or later; may be repeated.
     *
     * @param list<string> $references
     */
    public function expire(array $references): void;

    /**
     * A page of references that THIS installation wrote before `$before`, after `$after` (exclusive; null = from the
     * first), in a stable order. An empty list ends the walk.
     *
     * @return list<string>
     */
    public function olderThan(DateTimeImmutable $before, ?string $after): array;
}
