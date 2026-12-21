# Concurrency (REQ-RUNTIME-003)

## Table of contents

- [Write paths](#write-paths)
- [The write runner](#the-write-runner)
- [How a publish runs](#how-a-publish-runs)
- [Row locks and re-checks](#row-locks-and-re-checks)
- [The download gate](#the-download-gate)
- [Conflict codes](#conflict-codes)
- [Version conflicts](#version-conflicts)
- [Rules applied](#rules-applied)
- [Tests and the Databases job](#tests-and-the-databases-job)
- [Residual risk](#residual-risk)

## Write paths

| Path | Transaction | Lock |
| --- | --- | --- |
| Publish a new artifact | One write unit | Inserts only (unique public id) |
| Publish a version, restore, rename | One write unit | The artifact's row (`SELECT … FOR UPDATE`) |
| Trash, restore from the trash, purge, block, unblock | One write unit | The artifact's row |
| Trash timer (daily command) | One write unit per artifact | The artifact's row, read again under the lock |
| Erasure of a person | One write unit, then the gate rows | Row updates by key |
| A content or download load | One short transaction on the gate | The one gate row (`UPDATE`), 1 second wait |
| End of a load | One `UPDATE` of its own row | — |
| `keep()`, `expire()`, `put()` | Outside every transaction | The store's own |

The kit holds no lock while it talks to the content store: bytes are stored before the transaction and expired after
it.

## The write runner

`Infrastructure/Dbal/DbalWriteRunner.php` (port `WriteRunnerInterface`):

- a `nowo-tech/transaction-doctrine` `WriteUnit` (replays after a deadlock or lock wait timeout, full jitter,
  `transaction.max_replays`, default 2) around `DoctrineTransactionRunner::forConnection()` on the kit's connection
  (savepoint-aware nesting and the lost-savepoint pattern: roll back to the entry level, close the connection if that
  rollback fails, rethrow the original exception);
- every row lock waits at most `transaction.lock_seconds` (default 5): `innodb_lock_wait_timeout` on MySQL and MariaDB
  (restored afterwards), `SET LOCAL lock_timeout` on PostgreSQL; SQLite serialises its write transactions;
- the work re-reads everything it needs on each attempt and receives the attempt number;
- a conflict that survives the replays becomes `Domain/Exception/LockConflictException` with `CONFLICT_001` or
  `CONFLICT_002`; the kit's own exceptions pass unchanged. When transaction-doctrine's bundle is installed its commit
  ledger is passed to the unit, so an attempt that already committed is never replayed.

## How a publish runs

1. Check the title, the scope permission and, for a version, the base version (a plain read, a fast refusal).
2. Read and check the bytes (UTF-8, kind, SVG rules, size, the host's storage limit).
3. `put()` the bytes into the content store, **outside any transaction and lock**.
4. One write unit: lock the artifact's row, check again scope, deleted, blocked and permission, compare the base
   version (`409 version_conflict` if it moved), insert the version, mark the previous one replaced, set the current
   version, prune, and read under the lock what the event needs (previous author, content author, first by this
   token).
5. After the commit: `keep()` the new reference, `expire()` the references of pruned versions that no version uses any
   more (read again under the row lock), dispatch `ArtifactPublished`.
6. If the unit fails: `expire()` only what this request stored. With `CONFLICT_002` (outcome unknown) nothing is
   expired; the daily command expires it later if no version uses it.

Restore is the same unit without steps 2 and 3: the new version points at the old content reference, which is why a
reference may belong to several versions and is expired only when unused.

## Row locks and re-checks

Every write checks **scope, deleted, blocked and permission again under the row lock** (contract 3.4): a publish that
began before a block does not finish after it, a purge loses a race with a restore from the trash, and the trash timer
reads the artifact again under the lock (taken out of the trash or blocked meanwhile: skipped).

## The download gate

`Infrastructure/Dbal/DbalDownloadGate.php` keeps the exact limits of contract 4.6 in the database:

- the one gate row (`<prefix>artifact_kit_gate`, created on first use by a duplicate-safe insert) is the lock: every
  load of every server runs one short transaction that updates it (row lock on MySQL, MariaDB and PostgreSQL, the write
  lock on SQLite) and waits at most 1 second, otherwise the load is refused as "busy" (503);
- under that lock it deletes ended rows, counts the ticket's starts again (the plain read before the gate is only a
  shortcut), the person's open loads, the artifact's and all of them, then writes the place;
- the place is freed by an `UPDATE … SET open_until = NULL` when the download ends (in a `finally`, also when the
  reader goes away or the store fails); after a crash it expires `downloads.seconds` + 30 seconds after it started;
- a rollback that fails closes the connection (lost-savepoint pattern).

## Conflict codes

| Code | Meaning | Web | Safe to retry |
| --- | --- | --- | --- |
| `CONFLICT_001` | A lock conflict (deadlock, lock wait timeout) survived the replays and nothing was committed | 409 with `X-Conflict-Code: CONFLICT_001` | Yes |
| `CONFLICT_002` | The outcome is unknown (a lost savepoint or commit) | 409 with `X-Conflict-Code: CONFLICT_002` | Check first: the write may have happened |

Where the 409 comes from:

- **Publish and rename forms** (`FormController`): the form again with an error message, status 409 and
  `X-Conflict-Code`.
- **POST actions** (restore, trash, restore from the trash, purge, block, unblock; `ActionController`): a flash
  message, then `HttpException(409)` with `X-Conflict-Code`, rendered by the host's error page.
- **Any other kit page** (`PageExceptionSubscriber`): `LockConflictException` becomes 409 with `X-Conflict-Code`.
- A call to `ArtifactOperations` from your own code throws `LockConflictException` (`conflictCode`); map it the same
  way.

## Version conflicts

`version_conflict` is a business conflict, not a lock conflict, and **never** carries `X-Conflict-Code`:

- publish a version: 409; with JavaScript (`X-Nowo-Artifact-Kit: fetch`) a JSON answer with the current version and
  the three choices (open the new version, publish over it, save as a new artifact) while the chosen file is kept;
  without JavaScript the form, with the new base version, asks for the file again;
- rename: 409 when the title that was read changed (`TitleChangedException`);
- restore from the viewer: a redirect (303) back to the viewer with a warning message (see
  [CONTRACT.md](CONTRACT.md#deviations-from-the-contract), D14).

## Rules applied

- One short transaction per write; nothing remote (store, policy calls that leave the process) runs inside it except
  the host's access policy re-check, which must stay fast.
- Events (`ArtifactPublished`, `ArtifactRenamed`, `ArtifactTrashed`, `ArtifactRestoredFromTrash`, `ArtifactBlocked`,
  `ArtifactUnblocked`, `ArtifactPurged`) are dispatched after the commit, never inside a unit.
- The kit never persists, flushes, clears or resets an entity manager: DBAL only.
- Keys compare exactly (binary NO PAD, `===` in PHP).
- Every lock has a time limit.

## Tests and the Databases job

`tests/Integration/Database` runs on SQLite by default and on a server with `NOWO_TEST_DATABASE_URL`
(`make test-with-db`); CI's **Databases** job runs it on SQLite, MySQL 8.4, MySQL 9.7, MariaDB 11.4 and PostgreSQL 17.

- `OperationsTest::versionsConflictRestoreAndAuthors`: base version conflicts, restore, authors of the event.
- `OperationsTest::aFailedStoreOrWriteLeavesNothing`: a failed write expires only what it stored.
- `EdgeCasesTest::lockConflictsAroundAStoredFile`: `CONFLICT_001` expires the stored bytes, `CONFLICT_002` keeps them.
- `EdgeCasesTest::theDailyPurgeLosesARaceWithUntrash`: the trash timer re-reads under the lock.
- `GateTest::eachLimitRefusesWithItsReason`: every limit of the gate.
- `PlatformBranchesTest`: lock time limits per platform (and the session value restored), the gate's "busy", a racing
  gate row and a broken rollback, a deadlock becoming a lock conflict.
- `PagesTest::lockConflictsAnswer409WithTheCode`: the 409 and `X-Conflict-Code` on the pages.

## Residual risk

- The conflict paths are tested by injecting the failure (a switchable write runner, a racing gate row, a deadlock
  exception) on one connection; there is no test with two real connections publishing on the same base or with 30
  connections on the gate (contract 9.1 tests 9 and 13).
- `CONFLICT_002` after `put()` leaves bytes that no version may use until the daily command runs.
- The host's access policy runs inside the write unit (the re-check under the lock): a slow policy holds the row lock
  longer.
