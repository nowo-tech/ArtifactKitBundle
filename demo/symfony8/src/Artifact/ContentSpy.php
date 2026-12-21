<?php

declare(strict_types=1);

namespace App\Artifact;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function count;
use function file_put_contents;
use function implode;
use function str_starts_with;

use const FILE_APPEND;
use const LOCK_EX;

/**
 * Dev-only witness of contract test 8: when the access policy is asked on the content route itself, it looks, on purpose, at
 * the request's cookies, the session and the token storage, and appends what it found to a file (`clean`, or `dirty:`
 * with the findings). The e2e suite reads it through the harness (`/_harness/spy`): the kit must have removed them
 * all, also in a worker whose services were not reset. Never enabled outside `dev`.
 */
final readonly class ContentSpy
{
    public function __construct(
        private RequestStack $requests,
        private TokenStorageInterface $tokens,
        private string $file,
        private string $environment,
    ) {
    }

    /**
     * Records one content-route call.
     */
    public function record(): void
    {
        if ($this->environment !== 'dev') {
            return;
        }
        $request = $this->requests->getCurrentRequest();
        // Only the content route itself: the viewer page asks the same question (channel `content`) before it makes a
        // ticket, inside the person's own signed-in request.
        if ($request === null || !str_starts_with($request->getPathInfo(), '/artifacts/r/')) {
            return;
        }
        $found = [];
        if (count($request->cookies) > 0) {
            $found[] = 'cookies';
        }
        if ($request->headers->has('cookie')) {
            $found[] = 'cookie-header';
        }
        if ($request->hasSession() && $request->getSession()->isStarted()) {
            $found[] = 'session';
        }
        if ($this->tokens->getToken()?->getUser() instanceof UserInterface) {
            $found[] = 'user';
        }
        if ($_COOKIE !== []) {
            $found[] = '$_COOKIE';
        }
        file_put_contents($this->file, ($found === [] ? 'clean' : 'dirty:' . implode(',', $found)) . "\n", FILE_APPEND | LOCK_EX);
    }
}
