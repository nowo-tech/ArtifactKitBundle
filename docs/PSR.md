# PSR compliance

Package: `nowo-tech/artifact-kit-bundle` (`symfony-bundle`)

| PSR | Status | Notes |
| --- | --- | --- |
| PSR-1 / PER Coding Style (PSR-12 successor) | **Adopted** | PHP-CS-Fixer (`@PER-CS` + `@PER-CS:risky`, `@Symfony`), `make cs-check` in CI |
| PSR-4 Autoloading | **Adopted** | `Nowo\ArtifactKitBundle\` maps to `src/`, `Nowo\ArtifactKitBundle\Tests\` to `tests/` |
| PSR-3 Logger | **Adopted** | Static messages with structured context; never a ticket, key, content, title or subject; `RedactTicketsProcessor` for Monolog removes tickets from the texts of a record (not from objects in the context, such as an exception) |
| PSR-14 Event dispatcher | **Adopted** | `ArtifactPublished` and the six state events are plain value objects dispatched after the commit, without title or content |
| PSR-20 Clock | **Adopted** | Ticket times, trash days, pruning, download places and maintenance read an injected clock (`MockClock` in tests) |
| PSR-11 Container | **N/A** | No service pulls the container; ports are injected |
| PSR-6 / PSR-16 Cache | **Indirect** | The content rate limit lives in a Symfony cache pool (`rate_limiter_pool`, default `cache.rate_limiter`); the bundle has no cache of its own ([FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md)) |
| PSR-7 / PSR-15 / PSR-17 | **N/A** | The pages and the content route use Symfony's HttpFoundation; no PSR-7 bridge, no middleware |
| PSR-18 HTTP client | **N/A** | The kit makes no outbound call in requests; `check-isolation` uses cURL directly from the console |
