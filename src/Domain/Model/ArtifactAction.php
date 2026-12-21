<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Model;

/**
 * What an actor wants to do with an artifact or a scope (contract 5.1). Later releases add cases: an access policy
 * answers `false` for any case it does not know (never a `match` without a default arm).
 */
enum ArtifactAction: string
{
    /** Open the list, the viewer page, the content and the download. */
    case View = 'view';
    /** Publish a new artifact into a scope (the target has no artifact id). */
    case Publish = 'publish';
    /** Publish a new version over an artifact, or rename it. */
    case Edit = 'edit';
    /** Restore an older version as the new current one. */
    case Restore = 'restore';
    /** Move to the trash, take back out of it, purge. */
    case Delete = 'delete';
    /** Share outside the scope (0.4.0; never granted in 0.1.0 by the kit itself). */
    case Share = 'share';
    /** Block and unblock (an instance administrator). */
    case Block = 'block';
}
