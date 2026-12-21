# Privacy (GDPR)

## Table of contents

- [Personal data the kit stores](#personal-data-the-kit-stores)
- [What the kit does not store](#what-the-kit-does-not-store)
- [Retention](#retention)
- [Export](#export)
- [Erasure](#erasure)
- [StorageKit](#storagekit)
- [Your duties as the controller](#your-duties-as-the-controller)

The kit stores artifacts that people publish and who did what with them. The host application is the controller; the
kit gives it the tools to export and erase a person (contract 3.5, owner decision O4).

## Personal data the kit stores

| Where | Data | Why |
| --- | --- | --- |
| `artifact_kit_artifact` | `creator_key`, `deleted_by`, `blocked_by` (person keys), with times | Who created, trashed and blocked an artifact |
| `artifact_kit_version` | `author_key`, `token_label` (0.2.0), with times; `channel`, `token_id` | Who published each version; the bar names the author |
| `artifact_kit_open_read` | Subject kind and key, artifact, ticket id, times | Exact download limits per person (4.6); the row goes once the ticket has ended and the place is free (`forget_at`) |
| The content store | The bytes of each version; the owner's person key in the store's metadata (StorageKit: the uploader and the file name `artifact`) | The artifact itself |
| The bytes and titles | Whatever the author put in them | The artifact itself; the kit never reads them for any other purpose |

Person keys are your application's stable ids. Display names come from your person directory at render time; the kit
does not copy them.

## What the kit does not store

No IP address, user agent, e-mail address, display name, session id or ticket address. Tickets live only in the frame's
address, for `ticket_seconds`. The kit's logs hold no content, title, ticket or key (`RedactTicketsProcessor` removes
tickets from the texts of every Monolog record; it does not look inside objects, such as the exception of an error).

## Retention

| Data | Kept until |
| --- | --- |
| Artifacts and versions | Purged by a person, or 30 days (`trash_days`) after trashing; older versions per the pruning rule (contract 3.3) |
| Bytes of a removed version | Expired after the commit when no version uses them; the daily command (`maintain`) expires unused bytes older than 24 hours |
| Download rows | `forget_at`: the later of the end of the ticket and the end of the load's place (`downloads.seconds` + 30 s); the daily command deletes older rows |
| Blocked artifacts | Until unblocked and purged (a blocked artifact cannot be purged) |

## Export

```bash
php bin/console nowo:artifact-kit:personal-data export <personKey> > export.jsonl
```

One JSON line per version the person published, oldest first: artifact id, title, version, kind, creation time and the
bytes (base64). Versions are read one at a time from the store. Run it where its output is protected.

## Erasure

```bash
php bin/console nowo:artifact-kit:personal-data erase <personKey> --force
```

Sets to null the person's `author_key` and `token_label` on versions, and `creator_key`, `deleted_by`, `blocked_by` on
artifacts, and deletes the person's download rows; prints the number of records changed. **The artifacts stay** (owner
decision O4): they may belong to a scope and other people may rely on them. Pages then show "Unknown person" where the
name was. If the artifacts themselves must go, purge them first.

## StorageKit

With the StorageKit adapter, StorageKit keeps its own uploader and file name for each stored version. Run StorageKit's
own export and eraser for the same person as well. Its orphan clean-up must keep objects at least 48 hours
(`purge.retention_days` >= 2).

## Your duties as the controller

- Tell people that artifacts may run code made by others and what the warning means (SC-001 in your specification).
- Keep the content path out of access logs, HTTP logs, error reporters and analytics.
- Decide how long trashed artifacts stay (`trash_days`) and document it in your privacy notice.
- Call the export and the erasure from your own data-subject request process; erasing a person in your application
  does not erase them in the kit.
