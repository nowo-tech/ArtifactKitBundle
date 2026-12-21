<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Support;

use Nowo\ArtifactKitBundle\Domain\Port\ContentRateLimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

use function hash;

/**
 * The content route's rate on symfony/rate-limiter (sliding window of one minute). The key is a hash of the subject,
 * so the cache never holds a person key. A factory is made per call with the limit in force (stateless).
 */
final readonly class SymfonyContentRateLimiter implements ContentRateLimiterInterface
{
    /**
     * @param StorageInterface $storage the limiter state (a shared cache pool across servers)
     */
    public function __construct(private StorageInterface $storage)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function consume(string $subjectKind, string $subjectKey, int $perMinute): bool
    {
        $factory = new RateLimiterFactory(['id' => 'nowo_artifact_kit_content', 'policy' => 'sliding_window', 'limit' => $perMinute, 'interval' => '1 minute'], $this->storage);

        return $factory->create(hash('sha256', $subjectKind . "\0" . $subjectKey))->consume()->isAccepted();
    }
}
