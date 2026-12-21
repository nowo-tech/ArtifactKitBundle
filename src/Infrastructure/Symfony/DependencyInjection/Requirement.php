<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection;

use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * A package or configuration requirement checked while the container is built.
 */
final class Requirement
{
    /**
     * Fails the container build with the message when the requirement is not met.
     *
     * @throws InvalidArgumentException
     */
    public static function check(bool $met, string $message): void
    {
        if (!$met) {
            throw new InvalidArgumentException($message);
        }
    }
}
