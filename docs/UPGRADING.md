# Upgrading

## Table of contents

- [Unreleased](#unreleased)
- [To 0.1.0](#to-010)
  - [First release](#first-release)
  - [Tables](#tables)
  - [Environment and configuration](#environment-and-configuration)
  - [Before production](#before-production)
  - [Breaking changes](#breaking-changes)
- [Planned: to 0.2.0](#planned-to-020)

## Unreleased

Run `php bin/console assets:install`: the page script changed. The `console.warn` about a text field on a viewer page is
now off by default. To find that field while you develop, set `<html data-nowo-console="debug">` in your layout
([USAGE.md](USAGE.md#browser-console)).

## To 0.1.0

### First release

0.1.0 is the first release of `nowo-tech/artifact-kit-bundle`: there is nothing to upgrade from. Follow
[INSTALLATION.md](INSTALLATION.md).

### Tables

Create `<prefix>artifact_kit_artifact`, `<prefix>artifact_kit_version`, `<prefix>artifact_kit_open_read` and
`<prefix>artifact_kit_gate` (default prefix `nowo_`) with your migrations or the Doctrine schema tool on the entity
manager of `doctrine.entity_manager`. The bundle ships no migrations, and the one gate row is created on first use.

### Environment and configuration

Set `ARTIFACT_KIT_TICKET_KEY`, `ARTIFACT_KIT_DOWNLOADS_WORKERS` and `ARTIFACT_KIT_DOWNLOADS_TOTAL`; every
configuration key is optional ([CONFIGURATION.md](CONFIGURATION.md)). Scripts in HTML artifacts stay off until
`ARTIFACT_KIT_SCRIPTS=1`.

### Before production

The web server's write limit on the content and download paths, the firewall rule for the content path, the log and
service-worker exclusions, and a passing `nowo:artifact-kit:check-isolation`
([INSTALLATION.md](INSTALLATION.md#production-checklist)).

### Breaking changes

None (first release). The public API is the set of ports, value objects, events, enums and exceptions under
`Nowo\ArtifactKitBundle\Domain`, `ArtifactOperations`, `ContentGateway`, `Maintenance`, `PersonalData`,
`ArtifactKitSettingsProviderInterface`, `StorageKitUserResolverInterface`, the configuration tree, the environment
variables, the route names, the Twig function and the console commands. 0.x minors may still change it; every change
will be listed here with the steps to follow.

## Planned: to 0.2.0

0.2.0 adds the client API (`<prefix>/artifacts/v1`), the MCP operations and idempotency, with a new table
`artifact_kit_request` (person, key hash, request fingerprint, artifact, version, expiry). Add the API content route to
the web server's write limit then. This section is completed with the 0.2.0 release.
