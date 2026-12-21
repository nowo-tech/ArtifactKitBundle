<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactAction;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactTarget;
use Nowo\ArtifactKitBundle\Domain\Model\Channel;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactAccessPolicyInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;
use function str_starts_with;
use function substr;

/**
 * A host access policy for the tests (contract 5.1): roles per scope (viewer, editor, manager), instance administrators
 * (block), disabled people, stored temporary grants named by the view context (`grant:<id>`, contract 4.1) and
 * "at most as a member" (`member`). Fails closed for every unknown action, channel, subject kind or context.
 * `$mode`: `normal`, `throw` (a broken policy), `unavailable` (503), `spy` (it also reads the session and the current
 * user, on purpose, and records what it found: test 8).
 */
final class HostPolicy implements ArtifactAccessPolicyInterface
{
    /** @var array<string, array<string, string>> scope => person => role */
    public array $roles = [];

    /** @var list<string> */
    public array $instanceAdmins = [];

    /** @var list<string> */
    public array $disabled = [];

    /** @var array<string, array{0: string, 1: string, 2: bool}> grant id => [person, scope, open] */
    public array $grants = [];

    public string $mode = 'normal';

    /** No right on the content channel (a host that gives none there). */
    public bool $denyContent = false;

    /** @var int|null after this many more calls, every answer is "no" (a right lost during a request) */
    public ?int $allowCalls = null;

    /** @var list<string> what `spy` found in the session / token storage */
    public array $found = [];

    /** @var list<array{0: string, 1: string, 2: string}> channel, action, person */
    public array $calls = [];

    public function __construct(private readonly ?RequestStack $requests = null, private readonly ?TokenStorageInterface $tokens = null)
    {
    }

    /**
     * Resets the world between tests.
     */
    public function reset(): void
    {
        $this->roles          = [];
        $this->instanceAdmins = [];
        $this->disabled       = [];
        $this->grants         = [];
        $this->mode           = 'normal';
        $this->allowCalls     = null;
        $this->denyContent    = false;
        $this->found          = [];
        $this->calls          = [];
    }

    public function allows(ArtifactActor $actor, ArtifactAction $action, ArtifactTarget $target): bool
    {
        $this->calls[] = [$actor->channel, $action->value, $actor->subject->key];
        $this->misbehave();
        if ($this->allowCalls !== null && $this->allowCalls-- <= 0) {
            return false;
        }
        if ($actor->subject->kind !== ArtifactSubject::PERSON || !in_array($actor->channel, [Channel::WEB, Channel::API, Channel::CONTENT], true) || in_array($actor->subject->key, $this->disabled, true)) {
            return false;
        }
        if ($action === ArtifactAction::Block) {
            return $actor->channel === Channel::WEB && in_array($actor->subject->key, $this->instanceAdmins, true);
        }
        $role = $this->role($actor, $target->scopeKey);
        if ($role === null) {
            return false;
        }
        if ($actor->channel === Channel::CONTENT) {
            return !$this->denyContent && $action === ArtifactAction::View;
        }

        return match ($action) {
            ArtifactAction::View                             => true,
            ArtifactAction::Publish, ArtifactAction::Restore => in_array($role, ['editor', 'manager'], true),
            ArtifactAction::Edit                             => in_array($role, ['editor', 'manager'], true),
            ArtifactAction::Delete                           => $role === 'manager' || ($role === 'editor' && $target->creatorKey !== null && $target->creatorKey === $actor->subject->key),
            default                                          => false,
        };
    }

    public function visible(ArtifactActor $actor, array $targets): array
    {
        if ($this->mode === 'visible_throw') {
            throw new RuntimeException('list failed');
        }
        if ($this->mode === 'visible_unavailable') {
            throw new StoreUnavailableException();
        }
        $ids = [];
        foreach ($targets as $target) {
            if ($target->artifactId !== null && $this->allows($actor, ArtifactAction::View, $target)) {
                $ids[] = $target->artifactId;
            }
        }

        return $ids;
    }

    /**
     * The role of the actor in the scope, with the view context of 4.1.
     */
    private function role(ArtifactActor $actor, string $scope): ?string
    {
        $person  = $actor->subject->key;
        $role    = $this->roles[$scope][$person] ?? null;
        $context = $actor->viewContext;
        if ($context === null) {
            return $role;
        }
        if ($context === 'member') {
            return $role === null ? null : 'viewer';
        }
        if (str_starts_with($context, 'grant:')) {
            $grant = $this->grants[substr($context, 6)] ?? null;
            // The grant belongs to this person and scope, is open, and the person is still an administrator.
            if ($grant === null || $grant[0] !== $person || $grant[1] !== $scope || !$grant[2] || !in_array($person, $this->instanceAdmins, true)) {
                return null;
            }

            return 'manager';
        }

        return null;
    }

    /**
     * The broken, unavailable and spying modes.
     */
    private function misbehave(): void
    {
        if ($this->mode === 'throw') {
            throw new RuntimeException('policy failed');
        }
        if ($this->mode === 'unavailable') {
            throw new StoreUnavailableException();
        }
        if ($this->mode === 'spy') {
            $user = $this->tokens?->getToken()?->getUser();
            if ($user instanceof UserInterface) {
                $this->found[] = 'user:' . $user->getUserIdentifier();
            }
            $request = $this->requests?->getCurrentRequest();
            if ($request instanceof Request && $request->hasSession() && $request->getSession()->isStarted()) {
                $this->found[] = 'session';
            }
            if ($request instanceof Request && $request->cookies->count() > 0) {
                $this->found[] = 'cookies';
            }
        }
    }
}
