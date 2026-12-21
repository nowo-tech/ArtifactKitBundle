<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use Throwable;

/**
 * Marker of every exception the kit throws on purpose.
 */
interface ArtifactKitException extends Throwable
{
}
