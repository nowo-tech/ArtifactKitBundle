<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Testing;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Testing\ArtifactContentStoreContractTestCase;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\MemoryStore;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * The contract test case run against a store that lists nothing (StorageKit's way), and its refusal check failing
 * on stores that open what they must not.
 */
final class ContractTestCaseTest extends ArtifactContentStoreContractTestCase
{
    protected function createStore(): ArtifactContentStoreInterface
    {
        return new class(new MemoryStore()) implements ArtifactContentStoreInterface {
            public function __construct(private readonly MemoryStore $inner)
            {
            }

            public function put(ArtifactContentSource $source, ArtifactContentOwner $owner): string
            {
                return $this->inner->put($source, $owner);
            }

            public function keep(array $references): void
            {
                $this->inner->keep($references);
            }

            public function open(string $reference, string $scopeKey, string $artifactId): ArtifactContentStream
            {
                return $this->inner->open($reference, $scopeKey, $artifactId);
            }

            public function expire(array $references): void
            {
                $this->inner->expire($references);
            }

            public function olderThan(DateTimeImmutable $before, ?string $after): array
            {
                return [];
            }
        };
    }

    protected function listsOwnObjects(): bool
    {
        return false;
    }

    #[Test]
    public function theRefusalCheckFailsOnAStoreThatOpensAnything(): void
    {
        $open = new MemoryStore();
        $ref  = $open->put($this->source('<p>x</p>'), self::owner('s', 'a', '<p>x</p>'));
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('must refuse');
        self::assertRefused($open, $ref, 's', 'a');
    }

    #[Test]
    public function theRefusalCheckFailsOnTheWrongException(): void
    {
        $throwing = $this->createStub(ArtifactContentStoreInterface::class);
        $throwing->method('open')->willThrowException(new RuntimeException('boom'));
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('not ' . RuntimeException::class);
        self::assertRefused($throwing, 'any', 's', 'a');
    }
}
