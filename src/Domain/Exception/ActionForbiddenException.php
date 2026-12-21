<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;

/**
 * The actor may view the artifact but not do the action: 403 (contract 5.1, rule 2).
 */
final class ActionForbiddenException extends RuntimeException implements ArtifactKitException
{
    /**
     * The one message.
     */
    public function __construct()
    {
        parent::__construct('Action forbidden.');
    }
}
