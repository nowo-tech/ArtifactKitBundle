<?php

declare(strict_types=1);

namespace App\Artifact;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactAction;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactTarget;
use Nowo\ArtifactKitBundle\Domain\Model\Channel;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactAccessPolicyInterface;

use function in_array;

/**
 * The demo's access policy (contract 5.1). Roles per team from {@see Teams}; the instance administrator blocks and
 * unblocks on the web only. Fails closed: `false` for any action, channel or subject kind it does not know. The
 * subject is always the one in the call, never "the current user". On the content route it only allows `view`, and
 * (dev only) the {@see ContentSpy} records whether the kit let a cookie, a session or a user reach it.
 */
final readonly class DemoAccessPolicy implements ArtifactAccessPolicyInterface
{
    public function __construct(private ContentSpy $spy)
    {
    }

    public function allows(ArtifactActor $actor, ArtifactAction $action, ArtifactTarget $target): bool
    {
        if ($actor->channel === Channel::CONTENT) {
            $this->spy->record();
        }
        if ($actor->subject->kind !== ArtifactSubject::PERSON || !in_array($actor->channel, [Channel::WEB, Channel::CONTENT], true)) {
            return false;
        }
        $person = $actor->subject->key;
        if ($action === ArtifactAction::Block) {
            return $actor->channel === Channel::WEB && in_array($person, Teams::INSTANCE_ADMINS, true);
        }
        $role = Teams::role($target->scopeKey, $person);
        if ($role === null) {
            return false;
        }
        if ($actor->channel === Channel::CONTENT) {
            return $action === ArtifactAction::View;
        }

        return match ($action) {
            ArtifactAction::View                                                     => true,
            ArtifactAction::Publish, ArtifactAction::Restore, ArtifactAction::Edit   => in_array($role, ['editor', 'manager'], true),
            ArtifactAction::Delete                                                   => $role === 'manager' || ($role === 'editor' && $target->creatorKey === $person),
            default                                                                  => false,
        };
    }

    public function visible(ArtifactActor $actor, array $targets): array
    {
        $ids = [];
        foreach ($targets as $target) {
            if ($target->artifactId !== null && $this->allows($actor, ArtifactAction::View, $target)) {
                $ids[] = $target->artifactId;
            }
        }

        return $ids;
    }
}
