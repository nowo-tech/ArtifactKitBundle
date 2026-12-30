# Contract map (ArtifactKitBundle 0.1.0)

## Table of contents

- [Source](#source)
- [How to read the map](#how-to-read-the-map)
- [Map: contract section to code and tests](#map-contract-section-to-code-and-tests)
  - [1-2 Purpose and scope](#1-2-purpose-and-scope)
  - [3 Data model and rules](#3-data-model-and-rules)
  - [4 The content route](#4-the-content-route)
  - [5 Host ports](#5-host-ports)
  - [6 Threats and the warning](#6-threats-and-the-warning)
  - [7 Client API](#7-client-api)
  - [8 Screens](#8-screens)
  - [9 Tests, releases, audit](#9-tests-releases-audit)
  - [10-11 Owner decisions and open points](#10-11-owner-decisions-and-open-points)
- [Test index](#test-index)
- [Deviations from the contract](#deviations-from-the-contract)
- [Gaps against the contract's test plan](#gaps-against-the-contracts-test-plan)

## Source

The design source of truth is **"ArtifactKitBundle: contract and threat model, draft 4"** (2026-12-21), with the owner
decisions O1 to O4 accepted, the design audit **ZOG** (fix-then-build, REQ-SEC-004) and its check **ZOG-v**; every
ZOG-v finding is in draft 4. The contract text and the audit appendices live in the maintainers' coordination folder,
not in this repository; this document maps each section to the code that implements it and the tests that prove it.
Section numbers below are the contract's.

## How to read the map

Paths are relative to the repository root. Classes are under `src/`; `Unit/…` and `Integration/…` are under `tests/`;
`*.test.ts` are the Vitest files under `src/Resources/assets/src/`. "0.2.0", "0.3.0" and "0.4.0" mark parts that the
contract itself places in a later release (9.2).

## Map: contract section to code and tests

### 1-2 Purpose and scope

| Section | Code | Tests |
| --- | --- | --- |
| 1 One audited implementation; rule to keep it small (O1: no editor, compiler, multi-file artifacts, data store or bridge to the host page) | The whole package; no bridge: `Resources/assets/src/artifact-kit-lib.ts` (`stopFrameMessages`) | `artifact-kit-lib.test.ts` (`stopFrameMessages`) |
| 2 One file per artifact, HTML / SVG / Markdown, 1 MB (10 MB option); versions, restore, conflict; list, view, trash; content route; export and erasure | `Application/ArtifactOperations.php`, `Application/Content/KindDetector.php`, `Application/Settings/ArtifactKitSettings.php` (`DEFAULT_MAX_BYTES`, `LIMIT_MAX_BYTES`) | `Integration/Database/OperationsTest.php`, `Unit/ContentRulesTest.php` |

### 3 Data model and rules

| Section | Code | Tests |
| --- | --- | --- |
| 3.1 Tables, prefix, own entity manager, byte-for-byte keys (binary NO PAD, `===` also on `visible()`) | `Infrastructure/Doctrine/Entity/{Artifact,ArtifactVersion,ArtifactOpenRead,ArtifactGate}.php`, `Resources/config/doctrine/*.orm.xml`, `Infrastructure/Doctrine/SchemaMetadataListener.php`, `Infrastructure/Dbal/TableNames.php`, `Infrastructure/Dbal/DbalArtifactRepository.php`, `Application/Access/AccessGuard.php` | `Integration/Dbal/PlatformBranchesTest::mysqlAndMariadbGetBinaryIdentifiersOthersAreLeftAlone`, `Unit/ModelAndTicketTest::theReadOnlyEntitiesAndRecordsHoldTheirValues`, `Integration/Database/EdgeCasesTest::damagedRowsAreSkippedAndEmptyListsAskNothing`, `Integration/DependencyInjection/WiringTest::thePrependFollowsTheHostDoctrineAndTwig` |
| 3.1 `artifact_kit_request` | Not in 0.1.0 (arrives with 0.2.0) | — |
| 3.2 Publishing: bytes never changed, valid UTF-8, kind from the bytes, SVG rules, title from the form, bytes stored before the transaction and expired on failure, fixed text of what does not work | `Application/Content/KindDetector.php`, `Application/Content/SvgChecker.php`, `Application/ArtifactOperations.php` (`publishNew`, `publishVersion`), `Infrastructure/Symfony/Form/PublishType.php`, `Resources/views/publish.html.twig` | `Unit/ContentRulesTest` (`detectsTheKind`, `refusesWithTheReason`, `theSvgCheckerAloneRefusesOtherRootsAndNoElement`), `Integration/Database/OperationsTest` (`refusesBadTitlesSizesAndScopes`, `aLargeFileAndTheStoreLimitAreRefused`, `aFailedStoreOrWriteLeavesNothing`) |
| 3.3 Versions and conflict: `baseVersion` under the row lock, 409 `version_conflict` with the current number; conflict choices (file kept with JavaScript); restore with the same reference, no limit asked; title not versioned, 409 when it changed; a reference expired only after the commit and only when unused; lock conflict 409 with `X-Conflict-Code`, never on `version_conflict` | `Application/ArtifactOperations.php` (`publishVersion`, `restore`, `rename`), `Domain/Exception/{VersionConflictException,TitleChangedException,LockConflictException}.php`, `Infrastructure/Symfony/Controller/{FormController,ActionController}.php`, `Infrastructure/Symfony/EventSubscriber/PageExceptionSubscriber.php`, `Resources/assets/src/artifact-kit-lib.ts` (`enhancePublish`) | `Integration/Database/OperationsTest::versionsConflictRestoreAndAuthors`, `Integration/Web/PagesTest` (`publishNewThenAVersionThenAConflict`, `lockConflictsAnswer409WithTheCode`), `Integration/Database/EdgeCasesTest::lockConflictsAroundAStoredFile`, `artifact-kit-lib.test.ts` (`enhancePublish`) |
| 3.3 Which old versions go (24 h current → 90 days; 50 others, token-made and shortest-current first; 10 newest; none in the replacing transaction; about 141 at most) | `Application/Version/PruningRule.php`, `Application/ArtifactOperations.php` | `Integration/Database/OperationsTest::pruningKeepsStableVersionsAndPrefersTokenVersions`, `Integration/Database/EdgeCasesTest::theContentAuthorSurvivesAPrunedRestoreChain` |
| 3.4 Delete, block, purge: trash; block and unblock by an instance administrator without opening; a blocked artifact cannot be purged; every write re-checks scope, deleted, blocked and permission under the row lock | `Application/ArtifactOperations.php` (`trash`, `untrash`, `purge`, `block`, `unblock`, `purgeExpiredTrash`, `adminList`), `Infrastructure/Symfony/Controller/ActionController.php`, `Infrastructure/Symfony/Security/{ArtifactKitAccessCheckerInterface,RoleArtifactKitAccessChecker}.php` (the list's own `security` node), `Resources/views/{trash,admin}.html.twig` | `Integration/Database/OperationsTest` (`renameTrashUntrashPurgeAndTheirEvents`, `blockHidesEverywhereAndOnlyInstanceAdministratorsMayDoIt`, `theTrashIsPurgedAfterItsDaysOnly`), `Integration/Database/EdgeCasesTest::theDailyPurgeLosesARaceWithUntrash`, `Integration/Web/PagesTest` (`renameTrashRestoreAndPurgeWithCsrf`, `theAdministrationBlocksAndUnblocks`, `theAdministrationHasItsOwnGateBesidesThePolicy`, `theSecurityNodeDecidesWhoOpensTheAdministration`, `listsSayNextAndNeverATotal`) |
| 3.5 Personal data: export, erasure (O4: the artifacts stay), StorageKit's own export and eraser, `keep()`, file name `artifact` | `Application/PersonalData.php`, `Infrastructure/Symfony/Command/PersonalDataCommand.php`, `Bridge/StorageKit/StorageKitContentStore.php` (`FILE_NAME`) | `Integration/Console/CommandsTest::personalDataExportsAndErases` |
| 3.6 `ArtifactPublished` after the commit, also for a restore, with the fields read under the row lock; no title, no content; the host sends the messages | `Domain/Event/ArtifactPublished.php`, `Application/ArtifactOperations.php` | `Integration/Database/OperationsTest` (`publishesViewsAndListsWithTheEvent`, `versionsConflictRestoreAndAuthors`), `Integration/Database/EdgeCasesTest::theContentAuthorSurvivesAPrunedRestoreChain` |

### 4 The content route

| Section | Code | Tests |
| --- | --- | --- |
| 4.1 Address `{content base}/{prefix}/r/{ticket}`; no session and no current user (cookies, headers, `$_COOKIE`, token null, at the start and the end; a started session is 500; stateless, outside the firewall) | `Infrastructure/Symfony/Routing/ArtifactKitRouteLoader.php`, `Infrastructure/Symfony/EventSubscriber/ContentIsolationSubscriber.php` | `Integration/Web/ContentRouteTest::cookiesAndTheSessionNeverReachTheContent`, `Integration/Web/IsolationTest` (`anyOtherWayToWriteTheAddressIsIsolatedAndNotFound`, `doubleEncodedOrAnotherCaseIsNoContentAddress`, `theContentUnderAnImportPrefixIsIsolatedAndNotFound`, `aHostThatCallsTheContentControllerItselfGetsNotFound`, `anAnswerThatIsNotTheKitsOwnIs500AndFreesThePlace`) |
| 4.1 Ticket: contents, XChaCha20-Poly1305, `ticket_seconds` + 5 s, one load at a time and 3 in all, policy asked again, same 404, own key with current and previous | `Application/Ticket/{Ticket,TicketCodec,TicketKeyring}.php`, `Application/ContentGateway.php`, `Infrastructure/Symfony/Command/GenerateKeyCommand.php` | `Unit/ModelAndTicketTest` (`aTicketRoundTripsAndRotatesKeys`, `badTicketsAreNothing`, `badKeysSettingsAndValuesAreRefused`), `Integration/Web/ContentRouteTest` (`theTicketExpires`, `anotherKeyOrThePreviousKey`, `theFourthLoadOfATicketIsRefused`, `notFoundAnswersAreEqualByteForByte`), `Integration/Database/EdgeCasesTest::forgedStaleAndRateLimitedTickets`, `Integration/Console/CommandsTest::generateKeyPrintsAKeyOfTheRightSize` |
| 4.1 Leaked ticket: no log of the kit has a ticket address | `Bridge/Monolog/RedactTicketsProcessor.php` | `Unit/Bridge/BridgesTest::ticketAddressesAreRedactedFromLogs`, `Integration/Web/IsolationTest::noTicketStaysInTheLogRecordsOfARequest` |
| 4.1 View context: at most 200 bytes from a host port, carried unchanged, names or narrows; a ticket only if the same call answers yes | `Domain/Port/ArtifactViewContextProviderInterface.php`, `Domain/Model/ArtifactActor.php` (`MAX_VIEW_CONTEXT`), `Infrastructure/Support/NullViewContextProvider.php`, `Infrastructure/Symfony/Web/WebContext.php`, `Application/ContentGateway.php` (`issue`) | `Integration/Web/PagesTest::theListAndTheViewerForAMember`, `Integration/Web/ContentRouteTest::theFrameGetsTheBytesWithTheExactHeaders` (host fixtures `Fixtures/Host/HostDirectory.php`, `Fixtures/Host/HostPolicy.php`) |
| 4.2 `Sec-Fetch-Dest`: `iframe` content, `document` redirect to the page, other or missing a fixed page, never a redirect; the viewer makes a frame and a ticket only on `document`; `require_fetch_metadata` off: frame without `src`, address set by the script on its own path; Turbo meta; service-worker hint; `no-store, private` on the viewer | `Infrastructure/Symfony/Controller/{ContentController,PageController}.php`, `Infrastructure/Symfony/Http/FixedPages.php`, `Infrastructure/Symfony/Twig/{ArtifactFrameExtension,FrameView}.php`, `Infrastructure/Symfony/EventSubscriber/PagePolicySubscriber.php`, `Resources/views/view.html.twig`, `artifact-kit-lib.ts` (`setFrameSource`, `serviceWorkerHint`) | `Integration/Web/ContentRouteTest` (`eachSecFetchDestHasItsAnswer`, `withoutTheHeaderTheHostMayAcceptIt`), `Integration/Web/PagesTest::withoutTheHeaderTheHostMayPutTheTicketInData`, `artifact-kit-lib.test.ts` (`setFrameSource`, `serviceWorkerHint`) |
| 4.3 Exact response headers (scripts on / off, SVG, Markdown), `sandbox` not configurable, `GET`/`HEAD` only, `Range` ignored, never 206 or 304, every error with a policy without scripts, no redirect to the storage; download route: `octet-stream`, `attachment`, cleaned name, `sandbox`, `nosniff` | `Infrastructure/Symfony/Http/{ContentHeaders,ContentSender,FixedPages}.php`, `Infrastructure/Symfony/Controller/{ContentController,PageController}.php` (`download`, `fileName`) | `Integration/Web/ContentRouteTest` (`theFrameGetsTheBytesWithTheExactHeaders`, `scriptsRunOnlyWhenTheHostTurnsThemOn`, `rangeAndConditionalRequestsGetTheWholeBody`, `theStoreFailingGivesTheFixedPage`), `Integration/Web/HostMistakesTest` (`cookiesAndExtraHeadersAreRemovedFromTheContent`, `markdownIsRenderedByTheHostAndScriptsNeverRun`), `Unit/ContentRulesTest::statusesAndExtensions` |
| 4.4 The page around the frame: frame from a Twig function, not a template; focus guard (`inert`); no text field (script check, console log with the debug switch, see D10); `frame-src` only the content path; second policy at priority -1300; messages stopped; guards: on the content the allow-list, and the kit puts its own policy back when another listener changed it, answering a plain 500 only when the response is not its own; on the viewer the second policy is added again when another listener dropped it (the Web Profiler does) | `Infrastructure/Symfony/Twig/ArtifactFrameExtension.php`, `Infrastructure/Symfony/EventSubscriber/{PagePolicySubscriber,ContentIsolationSubscriber}.php`, `Infrastructure/Symfony/Http/ContentHeaders.php` (`pagePolicy`, `ALLOWED`), `Resources/assets/src/{artifact-kit,artifact-kit-lib}.ts` | `Integration/Web/HostMistakesTest` (`aViewerPageGetsItsPolicyAgain`, `cookiesAndExtraHeadersAreRemovedFromTheContent`), `Integration/Web/IsolationTest` (`theRealProfilerChangesNothingOfTheContent`, `theKitsPolicyComesBackWithoutDebugOrProfiler`), `Integration/Web/PagesTest::theListAndTheViewerForAMember`, `artifact-kit-lib.test.ts` (`guardFocus`, `isTextField / findTextField`, `fields the browser shows as text, and shadow roots`, `stopFrameMessages`), `Integration/Web/PagesTest::theKitsScriptComesBeforeTheHeadOfTheLayout` |
| 4.4 `check-isolation` checks what really arrives | `Infrastructure/Symfony/Command/CheckIsolationCommand.php`, `Infrastructure/Symfony/Probe/{CurlHttpProbe,HttpProbeInterface,ProbeResponse}.php`, `Application/ContentGateway.php` (`issueCheck`) | `Integration/Console/CommandsTest` (`checkIsolationPassesOnTheKitAndFailsOnABadProxyOrAHeldWorker`, `checkIsolationSeesTheWaysAroundTheWebServerRules`, `checkIsolationFailsWhenHttp2WasNotChecked`), `Integration/Probe/CurlHttpProbeTest` (all three; `Fixtures/Probe/router.php`) |
| 4.5 Separate domain (O3): the content route answers only there; `frame-ancestors` is the application's origin | `Infrastructure/Symfony/Controller/ContentController.php` (`frameAncestors`), `Application/Settings/ArtifactKitSettings.php` (`contentBaseUrl`, `appOrigin`) | `Integration/Web/ContentRouteTest::aSeparateSiteAnswersOnlyOnItsOwnOrigin`, `Unit/ModelAndTicketTest::badKeysSettingsAndValuesAreRefused` (same host refused) |
| 4.6 Slow readers and simultaneous downloads: exact limits in the database, gate row, 1 s wait, plain-read shortcut counted again under the lock, place freed at the end or `downloads.seconds` + 30 s, fixed limit pages; `max_bytes` 1 MB by default; no "sendfile" in 0.1.0 | `Infrastructure/Dbal/DbalDownloadGate.php`, `Domain/Port/DownloadGateInterface.php`, `Domain/Artifact/DownloadClaim.php`, `Application/ContentGateway.php`, `Infrastructure/Symfony/Http/ContentSender.php`, `Infrastructure/Support/SymfonyContentRateLimiter.php`, `Infrastructure/Symfony/Command/CheckIsolationCommand.php` | `Integration/Database/GateTest::eachLimitRefusesWithItsReason`, `Integration/Dbal/PlatformBranchesTest::theGateSaysBusyAndSurvivesARacingRowAndABrokenRollback`, `Integration/Web/ContentRouteTest::theFourthLoadOfATicketIsRefused`, `Integration/Web/HostMistakesTest::aCutFailedOrSlowStreamEndsTheAnswerAndFreesThePlace`, `Integration/Web/IsolationTest::headFreesThePlaceOfALoadAndOfADownload`, `Integration/Console/CommandsTest::checkIsolationPassesOnTheKitAndFailsOnABadProxyOrAHeldWorker` |

### 5 Host ports

| Section | Code | Tests |
| --- | --- | --- |
| 5 Port table: required (scope resolver, access policy, content store, page address) or the container does not build; optional with defaults (view context, person directory, limits, Markdown renderer) | `Domain/Port/*.php`, `Infrastructure/Symfony/DependencyInjection/Compiler/RequiredPortsPass.php`, `Infrastructure/Support/{NullViewContextProvider,UnknownPersonDirectory}.php` | `Integration/DependencyInjection/WiringTest::aMissingRequiredPortOrStoreSettingStopsTheContainer`, `Integration/Dbal/PlatformBranchesTest::thePortsPassWaitsForTheKit` |
| 5.1 Access: actions, subject, actor, target, `allows()` / `visible()`; rules 1-5 (subject in the call, fail closed, same 404, 403, 503; scope from the database; no framework types in ports; events after the commit) | `Domain/Model/{ArtifactAction,ArtifactSubject,ArtifactActor,ArtifactTarget,Channel}.php`, `Domain/Port/ArtifactAccessPolicyInterface.php`, `Application/Access/AccessGuard.php`, `Infrastructure/Symfony/EventSubscriber/PageExceptionSubscriber.php`, `Domain/Event/*.php`, `deptrac.yaml` | `Integration/Database/EdgeCasesTest::aBrokenPolicyRefusesAndAnUnavailableOneIs503`, `Integration/Web/PagesTest::strangersGetTheSameNotFound`, `Integration/Web/ContentRouteTest::notFoundAnswersAreEqualByteForByte`, `Integration/Database/OperationsTest::renameTrashUntrashPurgeAndTheirEvents` |
| 5.2 Content store: `put` / `keep` / `open` / `expire` / `olderThan`, a stream not a copy, owner with person key, `keep()` after each commit and daily before expiring, exact size or cut, another scope opens nothing | `Domain/Port/ArtifactContentStoreInterface.php`, `Domain/Content/{ArtifactContentSource,ArtifactContentOwner,ArtifactContentStream}.php`, `Application/Maintenance.php`, `Infrastructure/Store/{FilesystemContentStore,FileContentStream}.php`, `Bridge/StorageKit/*.php`, `Infrastructure/Symfony/Command/MaintainCommand.php` | `Integration/Store/FilesystemContentStoreTest` (all three), `Unit/Bridge/BridgesTest` (`theStorageKitStorePutsKeepsOpensAndExpires`, `theFileContextAnswersNobodyAndResets`), `Integration/DependencyInjection/WiringTest` (`theStorageKitAdapterStoresThroughItsOwnContext`, `theFilesystemAdapterIsTheDefaultOfTheTestHost`), `Integration/Console/CommandsTest::maintainKeepsExpiresOrphansAndPurgesTheTrash` |
| 5.2 Configuration through one provider port; environment-only settings; `sandbox` not configurable | `Application/Settings/{ArtifactKitSettings,ArtifactKitSettingsProviderInterface,ConfiguredArtifactKitSettingsProvider}.php`, `Infrastructure/Symfony/DependencyInjection/{ConfigurationTree,SettingsFactory,ServiceDefinitions}.php` | `Integration/DependencyInjection/WiringTest::environmentSettingsAreCheckedWhenRead`, `Unit/ModelAndTicketTest::badKeysSettingsAndValuesAreRefused` |

### 6 Threats and the warning

| Section | Code | Tests |
| --- | --- | --- |
| 6 Threat table (mitigations of the kit: opaque origin, policy, `frame-src` by path, focus guard, limits, 4.6) | See 4.3, 4.4, 4.6 | See 4.3, 4.4, 4.6; browser cases in the demo's Playwright suite |
| 6.1 Fixed warning above every page, cannot be closed, `{name}` at most 80 characters, no line breaks or direction marks, inside `<bdi>`; three texts (scripts, scripts off, SVG and Markdown) | `Infrastructure/Symfony/Twig/ArtifactFrameExtension.php` (`warning`, `cleanName`), `Resources/translations/NowoArtifactKitBundle.*.yaml` (`artifact_kit.warning.*`) | `Integration/Web/PagesTest::theListAndTheViewerForAMember`, `Integration/Web/HostMistakesTest::theBarNamesAVersionPublishedByAToken` |
| 6.1 SC-001 | Host specification (open point) | — |

### 7 Client API

0.2.0. Nothing of section 7 is in 0.1.0 except `mcp.max_content_bytes` (configuration only, can only lower the fixed
limits) and the `api` / `mcp` channel names in `Domain/Model/Channel.php`.

### 8 Screens

| Section | Code | Tests |
| --- | --- | --- |
| 8 List, view, publish, trash on UiKit scaffolds (**corrected after audit ZOI**: the scope list does not show "blocked"; a blocked artifact is only in the administrators' list, because every other page answers 404 for it, D5 and D16); CSRF; without JavaScript; the bar; "Does it not load?"; accessibility (frame title, "Enter the content", skip and back links) | `Infrastructure/Symfony/Controller/{PageController,FormController,ActionController}.php`, `Infrastructure/Symfony/Web/{PageViews,WebContext,UiNames}.php`, `Infrastructure/Symfony/Form/{PublishType,RenameType,FormProfile}.php`, `Infrastructure/Symfony/Twig/ArtifactFrameExtension.php`, `Resources/views/*.html.twig`, `Resources/assets/css/artifact-kit.css` | `Integration/Web/PagesTest` (all), `Integration/Smoke/BootTest::itPublishesAndViews` |
| 8 In other pages (card, embed page) | 0.3.0 | — |

### 9 Tests, releases, audit

| Section | Code | Tests |
| --- | --- | --- |
| 9.1 Test plan | `tests/`, `phpunit.xml.dist`, `vitest.config.ts`, the demo's Playwright suite | See [Test index](#test-index) and [Gaps](#gaps-against-the-contracts-test-plan) |
| 9.2 0.1.0 contents: sections 3 to 6, screens, StorageKit adapter, hostile fixture | This repository; the hostile fixture in `demo/symfony8/e2e/fixtures/` | Demo Playwright suite (`make test-e2e`) |
| 9.2 Audit of the code | REQ-SEC-004 audit of 0.1.0: ZOI (fix, then build), and ZOJ on the fixes (ship), 2026-12-21 | — |
| 9 StorageKit's own route answers "nobody" for the kit's context | `Bridge/StorageKit/ArtifactFileContext.php` | `Unit/Bridge/BridgesTest::theFileContextAnswersNobodyAndResets` |

### 10-11 Owner decisions and open points

| Item | Where |
| --- | --- |
| O1 small bundle | Scope of the package |
| O2 scripts for members with the warning, off by default | `ARTIFACT_KIT_SCRIPTS` (`SettingsFactory`), `ContentHeaders::scriptsPolicy()`, `artifact_kit.warning.scripts` |
| O3 separate domain before sharing outside | `ARTIFACT_KIT_CONTENT_BASE_URL`, `ARTIFACT_KIT_APP_ORIGIN` (sharing outside is 0.4.0) |
| O4 erasure keeps the artifacts | `PersonalData::erase()`; the pages then show `artifact_kit.person.unknown` (see D21) |
| 11 Still open | [OPEN-POINTS.md](OPEN-POINTS.md) |

## Test index

| File | Tests |
| --- | --- |
| `tests/Unit/ContentRulesTest.php` | `detectsTheKind`, `notesThatOnlyShowCodeAreMarkdown`, `refusesWithTheReason`, `theSvgCheckerAloneRefusesOtherRootsAndNoElement`, `statusesAndExtensions` |
| `tests/Unit/ModelAndTicketTest.php` | `aTicketRoundTripsAndRotatesKeys`, `badTicketsAreNothing`, `badKeysSettingsAndValuesAreRefused`, `theReadOnlyEntitiesAndRecordsHoldTheirValues` |
| `tests/Unit/WarningTextTest.php` | `theWarningIsEnglishUntilItsTranslationIsReviewed` |
| `tests/Unit/Bridge/BridgesTest.php` | `theStorageKitStorePutsKeepsOpensAndExpires`, `theFileContextAnswersNobodyAndResets`, `ticketAddressesAreRedactedFromLogs` |
| `tests/Integration/Console/CommandsTest.php` | `maintainKeepsExpiresOrphansAndPurgesTheTrash`, `personalDataExportsAndErases`, `generateKeyPrintsAKeyOfTheRightSize`, `checkIsolationPassesOnTheKitAndFailsOnABadProxyOrAHeldWorker`, `checkIsolationSeesTheWaysAroundTheWebServerRules`, `checkIsolationFailsWhenHttp2WasNotChecked` |
| `tests/Integration/Database/OperationsTest.php` | `publishesViewsAndListsWithTheEvent`, `refusesBadTitlesSizesAndScopes`, `aLargeFileAndTheStoreLimitAreRefused`, `versionsConflictRestoreAndAuthors`, `aFailedStoreOrWriteLeavesNothing`, `renameTrashUntrashPurgeAndTheirEvents`, `blockHidesEverywhereAndOnlyInstanceAdministratorsMayDoIt`, `theTrashIsPurgedAfterItsDaysOnly`, `pruningKeepsStableVersionsAndPrefersTokenVersions` |
| `tests/Integration/Database/EdgeCasesTest.php` | `aBrokenPolicyRefusesAndAnUnavailableOneIs503`, `lockConflictsAroundAStoredFile`, `theDailyPurgeLosesARaceWithUntrash`, `theContentAuthorSurvivesAPrunedRestoreChain`, `damagedRowsAreSkippedAndEmptyListsAskNothing`, `forgedStaleAndRateLimitedTickets` |
| `tests/Integration/Database/GateTest.php` | `eachLimitRefusesWithItsReason` |
| `tests/Integration/Database/ConcurrencyTest.php` (two connections; MySQL, MariaDB, PostgreSQL) | `aVersionCommittedByAnotherRequestGivesOneVersionAndOne409`, `aHeldArtifactRowGivesALockConflictAndNothingIsCommitted`, `aTrashOrABlockCommittedFirstWinsOverAPublishInFlight`, `aPurgeAndARestoreFromTrashDoNotBothWin`, `theGateRowSerialisesLoads` |
| `tests/Integration/Dbal/PlatformBranchesTest.php` | `lockTimeoutsFollowThePlatformAndRestoreTheSession`, `mysqlAndMariadbGetBinaryIdentifiersOthersAreLeftAlone`, `aPostgreSqlLockTimeoutIsBusyAndOtherFailuresPassThrough`, `theGateSaysBusyAndSurvivesARacingRowAndABrokenRollback`, `aDeadlockBecomesALockConflict`, `thePortsPassWaitsForTheKit` |
| `tests/Integration/DependencyInjection/WiringTest.php` | `theStorageKitAdapterStoresThroughItsOwnContext`, `theFilesystemAdapterIsTheDefaultOfTheTestHost`, `aMissingRequiredPortOrStoreSettingStopsTheContainer`, `environmentSettingsAreCheckedWhenRead`, `theDefaultSubjectResolverOnlyTakesUsersWithAKey`, `thePrependFollowsTheHostDoctrineAndTwig` |
| `tests/Integration/Probe/CurlHttpProbeTest.php` | `itReadsStatusHeadersAndLength`, `itStallsAReaderAndGivesUp`, `noAnswerAndNoUrlAreErrors` |
| `tests/Integration/Smoke/BootTest.php` | `itPublishesAndViews` |
| `tests/Integration/Store/FilesystemContentStoreTest.php` | `putOpenReadExpireAndList`, `aWalkRemovesOldPartialFilesAndEmptyDirectories`, `linksDirectoriesAndBadWritesAreRefused`, `aStreamThatCannotReadIsUnavailable` |
| `tests/Integration/Web/ContentRouteTest.php` | `theFrameGetsTheBytesWithTheExactHeaders`, `scriptsRunOnlyWhenTheHostTurnsThemOn`, `rangeAndConditionalRequestsGetTheWholeBody`, `eachSecFetchDestHasItsAnswer`, `withoutTheHeaderTheHostMayAcceptIt`, `notFoundAnswersAreEqualByteForByte`, `theFourthLoadOfATicketIsRefused`, `theTicketExpires`, `anotherKeyOrThePreviousKey`, `cookiesAndTheSessionNeverReachTheContent`, `theStoreFailingGivesTheFixedPage`, `aSeparateSiteAnswersOnlyOnItsOwnOrigin` |
| `tests/Integration/Web/HostMistakesTest.php` | `cookiesAndExtraHeadersAreRemovedFromTheContent`, `aViewerPageGetsItsPolicyAgain`, `markdownIsRenderedByTheHostAndScriptsNeverRun`, `aCutFailedOrSlowStreamEndsTheAnswerAndFreesThePlace`, `theBarNamesAVersionPublishedByAToken` |
| `tests/Integration/Web/IsolationTest.php` (audit ZOI; the profiler cases with the real WebProfilerBundle) | `anyOtherWayToWriteTheAddressIsIsolatedAndNotFound`, `doubleEncodedOrAnotherCaseIsNoContentAddress`, `theContentUnderAnImportPrefixIsIsolatedAndNotFound`, `aHostThatCallsTheContentControllerItselfGetsNotFound`, `theRealProfilerChangesNothingOfTheContent`, `theKitsPolicyComesBackWithoutDebugOrProfiler`, `anAnswerThatIsNotTheKitsOwnIs500AndFreesThePlace`, `noTicketStaysInTheLogRecordsOfARequest`, `headFreesThePlaceOfALoadAndOfADownload` |
| `tests/Integration/Web/WorkerMemoryTest.php` | `aKernelKeptAliveServesManyRequestsWithFlatMemory` |
| `tests/Integration/Testing/FilesystemStoreContractTest.php`, `ContractTestCaseTest.php` | The adapter contract test case on the filesystem store and on a store that lists nothing; its refusal check failing on bad stores |
| `tests/Integration/Web/PagesTest.php` | `theListAndTheViewerForAMember`, `withoutTheHeaderTheHostMayPutTheTicketInData`, `strangersGetTheSameNotFound`, `publishNewThenAVersionThenAConflict`, `lockConflictsAnswer409WithTheCode`, `renameTrashRestoreAndPurgeWithCsrf`, `theAdministrationBlocksAndUnblocks`, `theAdministrationHasItsOwnGateBesidesThePolicy`, `theSecurityNodeDecidesWhoOpensTheAdministration`, `theKitsScriptComesBeforeTheHeadOfTheLayout`, `listsSayNextAndNeverATotal` |
| `src/Resources/assets/src/artifact-kit.test.ts` | The text-field report: silent by default, named with the debug switch |
| `src/Resources/assets/src/artifact-kit-lib.test.ts` | `stopFrameMessages`, `isTextField / findTextField`, `fields the browser shows as text, and shadow roots (audit ZOI-L3)`, `setFrameSource`, `guardFocus`, `serviceWorkerHint`, `enhancePublish` |
| `src/Resources/assets/src/logger.test.ts`, `script-banner.test.ts` | The console line, the quiet switches, the once-guard (REQ-ASSETS-005) |

Fixtures: `tests/Fixtures/Host/*` (a host policy that reads the session and the current user on purpose, scopes and page
address, directory, memory store, a misbehaving host listener, a switchable write runner), `tests/Fixtures/StorageKit/*`
(a fake StorageKit), `tests/Fixtures/Probe/router.php` (a PHP built-in server for the probe). Support:
`tests/Support/TestDatabase.php`; kernel: `tests/Integration/Kernel/*`.

## Deviations from the contract

Each item was checked against the code of 0.1.0 and judged by the audit ZOI: D11 was decided by the owner; D7, D9, D13 and
D18 were changed as it asked; the others are accepted.

| # | Contract | 0.1.0 | Where |
| --- | --- | --- | --- |
| D1 | 3.1: `artifact_kit_gate` has "one fixed row, made by the migration" | The row is inserted lazily on first use by a duplicate-safe insert; the bundle ships no migration | `Infrastructure/Dbal/DbalDownloadGate.php` (`ensureGateRow`) |
| D2 | 3.1: `artifact_kit_request` table | Not created; it arrives with the API and idempotency in 0.2.0 (as 3.1 itself says) | — |
| D3 | 4.4 / 8: embed page | Not in 0.1.0; card and embed page are 0.3.0 | `Infrastructure/Symfony/Routing/ArtifactKitRouteLoader.php` |
| D4 | 3.4: "only who may restore it can open it" (trash) | A trashed artifact cannot be opened in the viewer at all, only restored or purged from the trash list; the trash list and its actions require the `delete` permission. Stricter than the contract; accepted | `Application/ArtifactOperations.php` (`live`, `requireTrash`, `trashList`) |
| D5 | 3.4: a blocked artifact is "stopped everywhere" | Blocked gives the same 404 as any refusal on every route (viewer, content, download, actions). As contract 7 asks; so section 8's list cannot show "blocked" to a member (D16) | `Application/ArtifactOperations.php` (`live`, `trashed`), `Application/ContentGateway.php` |
| D6 | 5: port table | Extra optional port `ArtifactSubjectKeyResolverInterface` (person key of the signed-in user; default `getUserIdentifier()`) | `Domain/Port/ArtifactSubjectKeyResolverInterface.php`, `Infrastructure/Symfony/Security/UserIdentifierSubjectKeyResolver.php` |
| D7 | 5.2: environment-only settings | Extra variable `ARTIFACT_KIT_APP_ORIGIN`: the application's origin for `frame-ancestors` when the content has its own site; required with `ARTIFACT_KIT_CONTENT_BASE_URL`. Both on the same host are refused, whatever the port (cookies ignore it), and the whole origin is compared | `Infrastructure/Symfony/DependencyInjection/ServiceDefinitions.php` (`ENV`), `Application/Settings/ArtifactKitSettings.php` |
| D8 | 5: content store, "StorageKit is optional" | Extra shipped adapter `FilesystemContentStore` (`store.adapter: filesystem`). For one server only | `Infrastructure/Store/FilesystemContentStore.php` |
| D9 | 4.1: the host keeps the path out of its logs | Extra Monolog processor that redacts tickets in the message, the context and the extra data of every record: addresses, the router's `ticket` parameter and bare tickets. Not inside objects (an exception in the context) | `Bridge/Monolog/RedactTicketsProcessor.php` |
| D10 | 4.4: "the console logs the element" (REQ-ASSETS-005 rule 5 keeps diagnostics behind a debug flag) | The `console.warn` that names a text field outside the bar needs the page's debug switch (`data-nowo-console="debug"`); in 0.1.0 it was always on. The frame stays locked and the bar shows its notice in every case | `Resources/assets/src/artifact-kit.ts` |
| D11 | 6.1: seven languages, each reviewed | 10 locales; `en` and `es` are the contract's texts, the other 8 (`de`, `fr`, `it`, `pt`, `nl`, `ca`, `eu`, `gl`) show the English warning, marked `lang="en"`, until a person reviews the translation (owner decision, 2026-12-21) | `Resources/translations/NowoArtifactKitBundle.*.yaml`, `Infrastructure/Symfony/Twig/ArtifactFrameExtension.php` |
| D12 | 5.2: `olderThan()` lists what this installation wrote | The StorageKit adapter returns `[]`: StorageKit purges its own orphans, so its `purge.retention_days` must be >= 2 (48 hours) | `Bridge/StorageKit/StorageKitContentStore.php` (`olderThan`) |
| D13 | 4.6: the check runs "for each HTTP version offered" | `check-isolation` cannot detect the versions; it tests those of `--http` (`1.1`, `2`). Without `--http` it tests 1.1, and on an `https` address it then prints `NOT CHECKED stalled reader, HTTP/2` and fails | `Infrastructure/Symfony/Command/CheckIsolationCommand.php` |
| D14 | 3.3: conflict choices; "without [JavaScript] the page says to choose it again" | As the contract: without JavaScript the 409 form offers to publish over the new version and the file must be chosen again. A **restore** that meets a version conflict redirects (303) to the viewer with a warning message instead of answering 409 | `Infrastructure/Symfony/Controller/FormController.php`, `Infrastructure/Symfony/Controller/ActionController.php` (`restore`) |
| D15 | 3.3: lock conflict 409 with `X-Conflict-Code` | On the POST actions (restore, trash, untrash, purge, block, unblock) a lock conflict answers 409 with `X-Conflict-Code` (the host's error page) instead of the redirect a successful action gives; the warning waits as a flash message | `Infrastructure/Symfony/Controller/ActionController.php` (`lock`) |
| D16 | 8: the list shows the state "blocked" | **Section 8 is corrected, not the code**: the scope's list and trash never show a blocked artifact, because every page of it is a 404 for its members (D5). Only the administrators' list shows "blocked" (with live and trashed, every scope) | `Infrastructure/Dbal/DbalArtifactRepository.php` (`listFilter`) |
| D17 | 3.5: StorageKit keeps an uploader; its upload is followed by `afterCommit()` inside a host transaction | The kit never calls StorageKit's `afterCommit()`. `put()` runs before the kit's transaction, so StorageKit records `file_uploaded` at once when no transaction is open on its connection; if the host has one open there, that audit event is not recorded | `Bridge/StorageKit/StorageKitContentStore.php` (`put`) |
| D18 | 3.4: the administrators' list "has its own `security.*` node (REQ-UI-002)" | As the contract since the audit fixes: `security.access_roles` (`ROLE_ADMIN`), `access_checker`, `allow_unauthenticated`, asked before the access policy's `block`; a refusal is a 404. **Not a deviation** | `Infrastructure/Symfony/Security/*`, `Infrastructure/Symfony/Web/WebContext.php` (`administrator`) |
| D19 | 4.4: "the kit offers a contributor that adds the path to HttpHardening's policy" (separate domain) | Not shipped: the host adds the content site to its own `frame-src` for the kit's pages | — |
| D20 | 5.2: "The kit ships a test for adapters" | Shipped: `Testing\ArtifactContentStoreContractTestCase` (round trip in bounded reads, one reference per put, scope/artifact refusal, expire at once, stable `olderThan` pages; `listsOwnObjects()` false for stores that list nothing, like StorageKit). Not a deviation. | `Testing/ArtifactContentStoreContractTestCase.php`, `tests/Integration/Testing/*` |
| D21 | 3.5 / O4: the artifact stays, "Former person" | The erased keys become null; the pages show the same "Unknown person" text as for a person the directory does not know (there is no separate "Former person" text) | `Application/PersonalData.php`, `Infrastructure/Symfony/Twig/ArtifactFrameExtension.php` (`warning`) |
| D22 | 9.1: the hostile fixture is `tests/Fixtures/hostile/` | It is in the demo (`demo/symfony8/e2e/fixtures/`), run by Playwright against the real web server | `demo/symfony8/e2e/` |

## Gaps against the contract's test plan

The PHPUnit and Vitest suites run without a browser. These items of 9.1 are not covered by them; they belong to the
demo's Playwright suite (built in parallel, `make test-e2e`) or to the pre-production checks:

- Tests 1-4 (the hostile fixture, isolation in Chromium, Firefox and WebKit, `frame-src` missing or `'self'`, the focus
  guard with mouse, keyboard and touch): the hostile pages live in the demo, `demo/symfony8/e2e/fixtures/` (not
  `tests/Fixtures/hostile/` as the contract names it), with a dev-only harness (`demo/symfony8/src/Harness/`) that
  frames an artifact with `frame-src` missing or `'self'`; the browser specs run with `make test-e2e`. In the PHPUnit
  and Vitest suites the focus guard and the text-field rule have unit tests only.
- Test 5 "behind the real web server": `check-isolation` (run by the host).
- Test 9 and 13 with two connections run in `Database/ConcurrencyTest` on MySQL 8.4 / 9.7, MariaDB 11.4 and
  PostgreSQL 17 (a version committed by another request between read and write gives one version and one 409; a
  held row gives CONFLICT_001 with nothing committed; trash, block and purge committed first win; a held gate row
  answers busy). The gate is not loaded with 30 parallel connections: PHPUnit runs one process, so the gate row lock
  is shown with one holder and one waiter.
- "1,000 requests in one process with flat memory": `Web/WorkerMemoryTest` (one kernel, never reset, 1,000 requests
  of two people, memory growth under 4 MB after warm-up).
- Real devices (Safari, iPhone, iPad, Android, password managers): [OPEN-POINTS.md](OPEN-POINTS.md).
