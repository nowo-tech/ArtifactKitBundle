<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactAction;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactTarget;

/**
 * The host's access policy (contract 5.1). Required: without it the container does not build.
 *
 * Rules:
 * 1. The subject is always the one in the call, never "the current user": on the content route there is no session
 *    and no security token (the kit removed them). Load the person from {@see ArtifactActor::$subject}.
 * 2. Fail closed. Answer `false` for any action, channel or subject kind you do not know: later releases add some.
 *    `false`, an exception, an unknown id, another scope and no permission all give the same 404.
 * 3. A view context ({@see ArtifactActor::$viewContext}, contract 4.1) names or narrows, never grants: read the stored
 *    grant it names (this person, this scope, open, not expired, still an administrator), apply "at most as a member"
 *    last, refuse unknown or damaged text; null means the person's own rights only, also for an administrator.
 * 4. A disabled or erased account is always refused.
 */
interface ArtifactAccessPolicyInterface
{
    /**
     * Whether the actor may do the action on the target.
     */
    public function allows(ArtifactActor $actor, ArtifactAction $action, ArtifactTarget $target): bool;

    /**
     * The artifact ids, among the targets, that the actor may view (the kit compares the answer byte for byte with the
     * ids it asked about).
     *
     * @param list<ArtifactTarget> $targets
     *
     * @return list<string>
     */
    public function visible(ArtifactActor $actor, array $targets): array;
}
