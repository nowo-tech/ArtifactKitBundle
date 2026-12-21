<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Access;

use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactRecord;
use Nowo\ArtifactKitBundle\Domain\Exception\ActionForbiddenException;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactAction;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactTarget;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactAccessPolicyInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function in_array;
use function is_string;

/**
 * Asks the host's access policy (contract 5.1) and turns the answers into the kit's rules: only `true` allows; an
 * exception is a refusal (logged without the subject), except {@see StoreUnavailableException}, which is a 503;
 * `visible()` is compared byte for byte with the ids asked about (REQ-SEC-006). Stateless.
 */
final readonly class AccessGuard
{
    /**
     * @param ArtifactAccessPolicyInterface $policy the host's policy
     * @param LoggerInterface|null $logger where a failing policy is reported
     */
    public function __construct(private ArtifactAccessPolicyInterface $policy, private ?LoggerInterface $logger = null)
    {
    }

    /**
     * Whether the policy answered exactly `true`.
     *
     * @throws StoreUnavailableException when the policy says it cannot answer now
     */
    public function allows(ArtifactActor $actor, ArtifactAction $action, ArtifactTarget $target): bool
    {
        try {
            return $this->policy->allows($actor, $action, $target) === true;
        } catch (StoreUnavailableException $unavailable) {
            throw $unavailable;
        } catch (Throwable $failure) {
            $this->logger?->warning('Artifact kit: the access policy threw {class}; the action is refused.', ['class' => $failure::class]);

            return false;
        }
    }

    /**
     * Requires the action on the artifact: 404 when the actor may not even view it, 403 when it may view but not act.
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws StoreUnavailableException
     */
    public function require(ArtifactActor $actor, ArtifactAction $action, ArtifactRecord $artifact): void
    {
        $target = $artifact->target();
        if ($this->allows($actor, $action, $target)) {
            return;
        }
        if ($action !== ArtifactAction::View && $this->allows($actor, ArtifactAction::View, $target)) {
            throw new ActionForbiddenException();
        }

        throw new ArtifactNotFoundException();
    }

    /**
     * Requires an action on the scope itself (list, publish new): 404 without view on the scope, else 403.
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws StoreUnavailableException
     */
    public function requireScope(ArtifactActor $actor, ArtifactAction $action, string $scopeKey): void
    {
        $target = new ArtifactTarget($scopeKey);
        if ($this->allows($actor, $action, $target)) {
            return;
        }
        if ($action !== ArtifactAction::View && $this->allows($actor, ArtifactAction::View, $target)) {
            throw new ActionForbiddenException();
        }

        throw new ArtifactNotFoundException();
    }

    /**
     * The artifacts among `$artifacts` the actor may view, in their order. A failing policy shows none.
     *
     * @param list<ArtifactRecord> $artifacts
     *
     * @throws StoreUnavailableException
     *
     * @return list<ArtifactRecord>
     */
    public function visible(ArtifactActor $actor, array $artifacts): array
    {
        if ($artifacts === []) {
            return [];
        }
        $targets = [];
        foreach ($artifacts as $artifact) {
            $targets[] = $artifact->target();
        }
        try {
            $answer = $this->policy->visible($actor, $targets);
        } catch (StoreUnavailableException $unavailable) {
            throw $unavailable;
        } catch (Throwable $failure) {
            $this->logger?->warning('Artifact kit: the access policy threw {class} on a list; nothing is shown.', ['class' => $failure::class]);

            return [];
        }
        $ids = [];
        foreach ($answer as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }
        $shown = [];
        foreach ($artifacts as $artifact) {
            // in_array strict: byte for byte, so 'A' never matches 'a' and 'x ' never matches 'x'.
            if (in_array($artifact->publicId, $ids, true)) {
                $shown[] = $artifact;
            }
        }

        return $shown;
    }
}
