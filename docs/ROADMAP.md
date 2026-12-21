# Roadmap

## Table of contents

- [Releases](#releases)
- [0.2.0: client API, MCP and idempotency](#020-client-api-mcp-and-idempotency)
- [0.3.0: card and embed page](#030-card-and-embed-page)
- [0.4.0: links for people outside](#040-links-for-people-outside)
- [Later](#later)
- [Road to 1.0.0](#road-to-100)

The kit is built release by release from the contract (section 9.2, [CONTRACT.md](CONTRACT.md)). Every 0.x tag waits
for its security audit (REQ-SEC-004). Open questions: [OPEN-POINTS.md](OPEN-POINTS.md).

## Releases

| Release | Contains | Host application first | Status |
| --- | --- | --- | --- |
| **0.1.0** | Contract sections 3 to 6, the screens, the StorageKit adapter, the hostile fixture | Access policy and view context; a store that streams; plan; keys; the write limit of 4.6; paths outside the firewall, the logs and the service worker | Built; hostile fixture and browser tests with the demo; waiting for the audit |
| 0.2.0 | Client API, operations for MCP, idempotency | Token module, tools, messages of 3.6 | Not started |
| 0.3.0 | Card and embed page | Which pages have no editor | Not started |
| 0.4.0 | Links for people outside (O3), with its own contract | Separate domain; switch per organisation, off | Not started |

## 0.2.0: client API, MCP and idempotency

- `<prefix>/artifacts/v1`, stateless, bearer token (ApiToken module `artifacts` with `read` and `publish`), OpenAPI file;
  `webUrl` in every answer; no ticket address in any answer, event, message or log.
- The `artifact_kit_request` table and `Idempotency-Key` (24 hours, per person).
- MCP operations calling the same operations, with the fixed limits (737,280 bytes base64, 163,840 bytes text;
  `mcp.max_content_bytes` can only lower them) and `artifact_get` in parts.
- Limits: requests 120/min per token, publishing 10/min and 100/day per person over all tokens, counted apart from the
  web; content reads 60/min and 300 MB/h.
- The API content route gets the same web server write limit.
- The owner confirms the pruning rule with tokens before (OP-5).

## 0.3.0: card and embed page

- A card (title, author, "Open") inside other pages; the embed page (bar, warning, content frame, second policy with
  `frame-ancestors 'self'`) loads only after a click (O2); never in a page with an editor or a comment field.

## 0.4.0: links for people outside

- Its own contract; a separate content domain is required (O3), the subject kind `link`.

## Later

- The web server sends the file ("sendfile", internal redirect) only after it is measured, with its own port
  (contract 4.6).
- An adapter test kit for content stores (contract 5.2).

## Road to 1.0.0

1.0.0 is tagged after the first host runs on 0.x, `bundle-req-audit` reaches 100 % of the applicable REQs, the
REQ-SEC-004 audits pass and the open points needed before 1.0 are closed.
