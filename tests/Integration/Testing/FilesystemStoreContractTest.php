<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Testing;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Store\FilesystemContentStore;
use Nowo\ArtifactKitBundle\Testing\ArtifactContentStoreContractTestCase;
use Symfony\Component\Filesystem\Filesystem;

use function bin2hex;
use function random_bytes;
use function sys_get_temp_dir;

/**
 * The kit's filesystem store keeps the adapter contract (contract 5.2).
 */
final class FilesystemStoreContractTest extends ArtifactContentStoreContractTestCase
{
    private string $dir = '';

    protected function createStore(): ArtifactContentStoreInterface
    {
        $this->dir = sys_get_temp_dir() . '/nowo-artifact-kit-store-' . bin2hex(random_bytes(6));

        return new FilesystemContentStore($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }
}
