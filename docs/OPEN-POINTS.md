# Open points

## Table of contents

- [From the contract (section 11)](#from-the-contract-section-11)
- [From the first host's deployment](#from-the-first-hosts-deployment)
- [From the 0.1.0 build](#from-the-010-build)

These points are **open**: the kit does not resolve them. Each has an owner and the moment it is needed by. When one is
answered, record the answer and move it to [CHANGELOG.md](CHANGELOG.md) or [CONTRACT.md](CONTRACT.md).

## From the contract (section 11)

| # | Point | Owner | Needed before | Status |
| --- | --- | --- | --- | --- |
| OP-1 | The new SC-001 (what an artifact can and cannot do, with its known exceptions) in the host's specification, with the owner's yes to O2 | Host team | 0.1.0 | Open |
| OP-2 | The web server's write limit of 4.6; the number of workers; what the outer proxy does with headers, `%2f` and slow readers; HTTP/2 and HTTP/3 | Host team | Production | Open (facts so far: [INSTALLATION.md](INSTALLATION.md#deployment-notes-from-the-first-host)) |
| OP-3 | 1 MB as the first size (4.6); the host's text said 10 MB | Host team | 0.1.0 | Open (the kit defaults to 1 MB) |
| OP-4 | A store that streams: the host's reader today copies the object to a temporary file | Host team | 0.1.0 | Open (the kit's StorageKit adapter streams; a host store of its own must too) |
| OP-5 | The pruning rule of 3.3 with tokens: a version current for a time *t* can be lost about 50 × *t* after it was replaced; whether to add a security e-mail when one token publishes more than 10 versions of one artifact in 24 hours | Owner | 0.2.0 | Open |
| OP-6 | Host scripts that listen to `message` (they must check `event.source` and never accept origin `null`) | Host team | 0.3.0 | Open |
| OP-7 | Its own window, with the hostile fixture | Client team | That window | Open |
| OP-8 | Safari, iPhone, iPad, Android, touch with the focus guard, password managers | Builder, on real devices | 0.1.0 | Open |
| OP-9 | The warning in the other languages: `en` and `es` are the contract's texts; `de`, `fr`, `it`, `pt`, `nl`, `ca`, `eu` and `gl` need a reviewer per language | A reviewer per language | Showing it in that language | Open. Owner decision of 2026-12-21: 0.1.0 shows the English text there. The unreviewed translations are in the git history (commit `57cdbd1` of pull request 1, `src/Resources/translations/`) |

## From the first host's deployment

Part of OP-2, for the host application's DEVOPS team:

| # | Point | Owner | Needed before |
| --- | --- | --- | --- |
| OP-2a | What Traefik (in front of Caddy `:80`) does with the content route's response headers (does it add, merge or drop any?) | Host team (DEVOPS) | Production |
| OP-2b | Whether Traefik decodes or normalises `%2f`, `%5c` and `..` before Caddy, and whether it refuses them | Host team (DEVOPS) | Production |
| OP-2c | How Traefik handles a slow reader (its own write timeouts and buffering), and whether the worker is freed within `downloads.seconds` + 30 through it | Host team (DEVOPS) | Production |
| OP-2d | The web server rules of [INSTALLATION.md](INSTALLATION.md#path-tricks-under-the-content-path) (decoded content path, `/index.php`) in the host's own configuration, and `check-isolation --http=1.1,2` passing through Traefik on Compose and through the Ingress on Kubernetes (where Caddy speaks h2c) | Host team (DEVOPS) | Production |

## From the 0.1.0 build

| # | Point | Owner | Needed before |
| --- | --- | --- | --- |
| OP-10 | Browser isolation tests with the hostile fixture (`demo/symfony8/e2e/fixtures/`) green in Chromium, Firefox and WebKit (contract 9.1 tests 1-4) | Builder (demo Playwright suite, `make test-e2e`) | **Done** for 0.1.0 |
| OP-11 | A gate load test with 30 parallel connections (contract 9.1 test 13); the two-connection races and the 1,000-request flat-memory test are in the suite | Builder / DEVOPS (load test against a staging host) | 0.1.0 tag |
| OP-12 | The REQ-SEC-004 audit of the code (contract 9.2), repeating the list of appendix ZOG and the changes of ZOG-v | Auditor | **Done** (2026-12-21): audit ZOI |
| OP-13 | The changes made after the audit ZOI (findings M1-M3, L1-L6, I1-I5), checked by an auditor on those parts only | Auditor | **Done** (2026-12-21): audit ZOJ, verdict ship |
| OP-14 | HTTP/2 with a stalled reader: `check-isolation --http=2` needs TLS, which the demo does not have; only HTTP/1.1 was measured there | Host team (DEVOPS), on the first https installation | Production |
| OP-15 | `RedactTicketsProcessor` has no tag priority, so a processor that runs after it can add a ticket address again: give it a low one and say so in INSTALLATION (audit ZOJ-I4) | Builder | 0.1.1 |
| OP-16 | A host listener that calls `setCallback()` on the kit's streamed answer sends its own body under the kit's policy, and the place stays taken for `downloads.seconds` + 30 s: document or detect (ZOJ-I5) | Builder | 0.1.1 |
| OP-17 | The CI jobs named "Symfony 8.1" install 8.2 (`^8.1`); 8.1 runs only in the demo: pin or rename them (ZOJ-I7) | Builder | 0.1.1 |
| OP-18 | The stalled-reader check keeps a CPU core busy while it waits: a short sleep in `CurlHttpProbe::stall()` (ZOJ-I8) | Builder | 0.1.1 |
