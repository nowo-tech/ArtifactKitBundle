<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;

/**
 * A rename carried a title that is not the current one: 409 `title_changed` (contract 3.3).
 */
final class TitleChangedException extends RuntimeException implements ArtifactKitException
{
    /**
     * The one message.
     */
    public function __construct()
    {
        parent::__construct('title_changed');
    }
}
