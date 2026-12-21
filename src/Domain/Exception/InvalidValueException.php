<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value object refused its input. The message names the field only, never the value.
 */
final class InvalidValueException extends InvalidArgumentException implements ArtifactKitException
{
    /**
     * @param string $field the field that was refused
     */
    public function __construct(public readonly string $field)
    {
        parent::__construct('Invalid ' . $field . '.');
    }
}
