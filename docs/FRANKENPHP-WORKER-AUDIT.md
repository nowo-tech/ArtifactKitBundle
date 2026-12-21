# FrankenPHP worker audit (`resetKernel = false`)

## Table of contents

- [Scope](#scope)
- [Findings](#findings)
- [State that exists, and its reset](#state-that-exists-and-its-reset)
- [The content route and the previous request](#the-content-route-and-the-previous-request)
- [No memo](#no-memo)
- [Tests](#tests)
- [Static analysis](#static-analysis)
- [Host rules](#host-rules)

Audited revision: 0.1.0 (pre-release, `[Unreleased]`).

## Scope

FrankenPHP worker mode with the kernel booted once, kept alive and **not reset** between requests (the
`services_resetter` is not relied on), REQ-RUNTIME-003. Every kit service must give the same answer to the next
request, the next person and the next scope.

## Findings

| Area | Finding | Status |
| --- | --- | --- |
| Services | `final readonly` services hold configuration and other services only (settings provider, table names, prefix, ports, clock, logger) | Ok |
| Settings | Read through `ArtifactKitSettingsProviderInterface` on every use; the kit keeps no copy | Ok |
| Ticket keys | `TicketKeyring` holds the decoded keys from the environment (configuration, the same for every request) | Ok |
| Subject and scope | Read from the token storage and the route on every call (`WebContext`); never kept | Ok |
| Tickets, deliveries, streams | Created per call; a stream is closed in a `finally` and the place freed | Ok |
| Rate limiter | A factory per call; the state lives in the cache pool | Ok |
| Write units | One unit per write; nothing survives the closure | Ok |
| Entity managers | Never persisted, flushed, cleared or reset by the kit (DBAL only) | Ok |
| SVG checker | libxml's error mode is restored after each check | Ok |
| Twig | The frame extension reads the current request on every call | Ok |
| StorageKit file context | A per-call write flag; `ResetInterface`-style `reset()` tagged `kernel.reset` | Ok |
| `$_COOKIE` | Emptied on purpose on the content route | Ok (see below) |
| `exit` / `die` / `sleep` in requests | None; the only `sleep()` is in the `check-isolation` console command | Ok |

## State that exists, and its reset

One service holds state between two calls of the same request: `Bridge/StorageKit/ArtifactFileContext.php`. StorageKit
asks its file contexts whether a write is allowed; the kit opens the context only around its own `put()` (in a
`try` / `finally`) so that StorageKit's own upload endpoint is refused. The flag is cleared in the `finally` and by
`reset()`, which the service is tagged for (`kernel.reset`), so even a request that dies inside the upload leaves
nothing for the next one.

## The content route and the previous request

In a worker whose services were not reset, the person of the **previous request** was still in the token storage
(contract 4.1, measured), and the browser sends the session cookie with the first load of the frame. So
`ContentIsolationSubscriber` (priority 4096, before any other listener) removes the request's cookies, the `Cookie`
header and `HTTP_COOKIE`, **empties the `$_COOKIE` superglobal**, and sets the security token to null; at the end of
the request (response -4096 and finish request) the token is null again. A session started during the request makes
the answer a plain 500.

The listener recognises the route by the **decoded** path, and by the matched controller when the routes were imported
under a prefix. What it keeps between the first and the last response listener (the answer and its policy, the download
place to free) lives in the request's attributes, not in the service, so nothing passes to the next request.

Writing `$_COOKIE` is deliberate: PHP's own session reads the superglobal, not Symfony's request. FrankenPHP fills it
again for each request, so emptying it does not leak into the next one. The line carries `@igor-ignore` and a PHPStan
ignore of `frankenphp.worker.noSuperglobalAccess`, each with that reason.

## No memo

The kit keeps no cache, memo or static property: nothing accumulates between requests. The settings provider is asked
on every use (a host that serves settings from a database must not memoise them per worker either).

## Tests

- `Integration/Web/ContentRouteTest::cookiesAndTheSessionNeverReachTheContent` and
  `Integration/Web/HostMistakesTest::aSecondPolicyOrASessionOnTheContentIs500`: a host policy that reads the session and
  the current user on purpose (`tests/Fixtures/Host/HostPolicy.php`) finds nothing on the content route, with a
  signed-in session before; a started session is a 500; no answer sets a cookie.
- `Unit/Bridge/BridgesTest::theFileContextAnswersNobodyAndResets`: the StorageKit context's flag and its reset.
- The test kernel serves many requests in one kernel per test class (the browser keeps the kernel between requests).

- `Web/WorkerMemoryTest`: one kernel, never reset, serves 1,000 requests of two people in turn (content route and
  viewer page); each answer is its own person's, no cookie crosses the content route, and memory growth after
  warm-up stays under 4 MB.

## Static analysis

- PHPStan level max with the `nowo-tech/phpstan-frankenphp` classic and worker rulesets (`make phpstan`, CI job
  "PHPStan"): clean.
- Igor (`composer igor`, `make igor`): clean. The writes Igor sees carry an `@igor-ignore` with their reason: the
  closures handed to the write runner and the write unit (called inside one unit, nothing kept), the repository and
  gate writes (database, no service state), `DateTimeImmutable` modifications (a new object), and the deliberate
  `$_COOKIE` emptying above.

## Host rules

- Your ports are services of your application: keep them stateless. The access policy in particular must never read
  the session or "the current user"; load the person from the subject in the call.
- Do not memoise a policy answer, a view context or the settings in a property between requests.
- If your application bypasses the services resetter, clearing your own entity managers between requests stays your
  job; the kit never touches them.
- Run `nowo:artifact-kit:maintain` and `check-isolation` from the console, not from a worker request.
