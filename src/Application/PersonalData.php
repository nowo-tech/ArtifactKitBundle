<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application;

use Generator;
use Nowo\ArtifactKitBundle\Domain\Artifact\ExportedVersion;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactRepositoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\DownloadGateInterface;
use Nowo\ArtifactKitBundle\Domain\Port\WriteRunnerInterface;
use Throwable;

/**
 * Export and erasure of a person (contract 3.5). The export holds the title, dates, version numbers and the bytes of
 * each version the person published, one version at a time. The erasure removes the person's author, creator,
 * deleted-by, blocked-by and token-label values and their download rows; the artifacts stay (shown with "Unknown
 * person", owner decision O4). StorageKit keeps an uploader and a file name too: run its own export and eraser as well. Stateless.
 */
final readonly class PersonalData
{
    /** Versions read per database page. */
    private const PAGE = 100;

    /**
     * Dependencies.
     */
    public function __construct(
        private ArtifactRepositoryInterface $artifacts,
        private ArtifactContentStoreInterface $store,
        private DownloadGateInterface $gate,
        private WriteRunnerInterface $writes,
    ) {
    }

    /**
     * The person's versions with their bytes, oldest first.
     *
     * @throws StoreUnavailableException when the bytes of a version cannot be read
     *
     * @return Generator<int, ExportedVersion>
     */
    public function export(string $personKey): Generator
    {
        $after = 0;
        do {
            $rows = $this->artifacts->authoredBy($personKey, $after, self::PAGE);
            foreach ($rows as $row) {
                $artifact = $row['artifact'];
                $version  = $row['version'];
                $after    = $version->id;
                yield new ExportedVersion($artifact->publicId, $artifact->title, $version->number, $version->kind, $version->createdAt, $this->bytes($version->contentReference, $artifact->scopeKey, $artifact->publicId));
            }
        } while ($rows !== []);
    }

    /**
     * Erases the person. Returns the rows changed.
     */
    public function erase(string $personKey): int
    {
        $changed = $this->writes->write(fn (): int => $this->artifacts->erase($personKey));

        return $changed + $this->gate->forgetSubject(ArtifactSubject::PERSON, $personKey);
    }

    /**
     * The whole bytes of one reference.
     *
     * @throws StoreUnavailableException
     */
    private function bytes(string $reference, string $scopeKey, string $artifactId): string
    {
        try {
            $stream = $this->store->open($reference, $scopeKey, $artifactId);
        } catch (Throwable $failure) {
            throw $failure instanceof StoreUnavailableException ? $failure : new StoreUnavailableException($failure);
        }
        $bytes = '';
        try {
            while (($chunk = $stream->read(65536)) !== '') {
                $bytes .= $chunk;
            }
        } finally {
            $stream->close();
        }

        return $bytes;
    }
}
