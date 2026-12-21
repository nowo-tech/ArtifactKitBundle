<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;

/**
 * Unknown, other scope, no access, trashed or blocked: always the same 404 (contract 5.1, rule 2). It says nothing
 * about which of these it was.
 */
final class ArtifactNotFoundException extends RuntimeException implements ArtifactKitException
{
    /**
     * The one message.
     */
    public function __construct()
    {
        parent::__construct('Not found.');
    }
}
