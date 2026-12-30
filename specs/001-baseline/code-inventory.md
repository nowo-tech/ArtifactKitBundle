# Code inventory — 100% traceability

**Baseline spec**: [`spec.md`](spec.md)  
**Package**: `nowo-tech/artifact-kit-bundle`  
**Last audited**: 2026-12-30 (0.1.0)

Scope: every file under `src/` (PHP classes, interfaces and enums, the Doctrine XML mappings, the Twig templates, the
translation catalogues, the content store contract test case, the TypeScript and CSS sources of the page script with their Vitest files, and the built
assets). Audit command: `git ls-files src | wc -l` → **153**. Requirement IDs are defined in
[`spec.md`](spec.md#functional-requirements).

| Source file | Spec section | Requirement IDs |
| --- | --- | --- |
| `src/Application/Access/AccessGuard.php` | Access | FR-ACCESS-001, FR-MODEL-001 |
| `src/Application/ArtifactOperations.php` | Operations | FR-PUBLISH-001, FR-VERSION-001, FR-TRASH-001, FR-EVENT-001, FR-CONC-001 |
| `src/Application/Content/KindDetector.php` | Publishing | FR-PUBLISH-001 |
| `src/Application/Content/SvgChecker.php` | Publishing | FR-PUBLISH-001 |
| `src/Application/ContentGateway.php` | Content route | FR-TICKET-001, FR-CONTENT-001, FR-GATE-001 |
| `src/Application/Maintenance.php` | Operations | FR-OPS-001, FR-STORE-001, FR-TRASH-001 |
| `src/Application/PersonalData.php` | Privacy | FR-PRIVACY-001 |
| `src/Application/Settings/ArtifactKitSettings.php` | Settings | FR-SETTINGS-001, FR-BUNDLE-001 |
| `src/Application/Settings/ArtifactKitSettingsProviderInterface.php` | Settings | FR-SETTINGS-001, FR-BUNDLE-001 |
| `src/Application/Settings/ConfiguredArtifactKitSettingsProvider.php` | Settings | FR-SETTINGS-001, FR-BUNDLE-001 |
| `src/Application/Ticket/Ticket.php` | Tickets | FR-TICKET-001 |
| `src/Application/Ticket/TicketCodec.php` | Tickets | FR-TICKET-001 |
| `src/Application/Ticket/TicketKeyring.php` | Tickets | FR-TICKET-001 |
| `src/Application/Version/PruningRule.php` | Versions | FR-VERSION-001 |
| `src/Bridge/Monolog/RedactTicketsProcessor.php` | Privacy | FR-PRIVACY-001 |
| `src/Bridge/StorageKit/ArtifactFileContext.php` | Content store | FR-STORE-001 |
| `src/Bridge/StorageKit/StorageKitContentStore.php` | Content store | FR-STORE-001 |
| `src/Bridge/StorageKit/StorageKitContentStream.php` | Content store | FR-STORE-001 |
| `src/Bridge/StorageKit/StorageKitUserResolverInterface.php` | Content store | FR-STORE-001 |
| `src/Domain/Artifact/ArtifactPage.php` | Model | FR-MODEL-001, FR-VERSION-001 |
| `src/Domain/Artifact/ArtifactRecord.php` | Model | FR-MODEL-001, FR-VERSION-001 |
| `src/Domain/Artifact/ArtifactView.php` | Model | FR-MODEL-001, FR-VERSION-001 |
| `src/Domain/Artifact/ContentDelivery.php` | Content route | FR-CONTENT-001 |
| `src/Domain/Artifact/DownloadClaim.php` | Download gate | FR-GATE-001 |
| `src/Domain/Artifact/ExportedVersion.php` | Privacy | FR-PRIVACY-001 |
| `src/Domain/Artifact/NewVersion.php` | Model | FR-MODEL-001, FR-VERSION-001 |
| `src/Domain/Artifact/PublishResult.php` | Model | FR-MODEL-001, FR-VERSION-001 |
| `src/Domain/Artifact/VersionRecord.php` | Model | FR-MODEL-001, FR-VERSION-001 |
| `src/Domain/Content/ArtifactContentOwner.php` | Content store | FR-STORE-001, FR-MODEL-001 |
| `src/Domain/Content/ArtifactContentSource.php` | Content store | FR-STORE-001, FR-MODEL-001 |
| `src/Domain/Content/ArtifactContentStream.php` | Content store | FR-STORE-001, FR-MODEL-001 |
| `src/Domain/Event/ArtifactBlocked.php` | Events | FR-EVENT-001 |
| `src/Domain/Event/ArtifactPublished.php` | Events | FR-EVENT-001 |
| `src/Domain/Event/ArtifactPurged.php` | Events | FR-EVENT-001 |
| `src/Domain/Event/ArtifactRenamed.php` | Events | FR-EVENT-001 |
| `src/Domain/Event/ArtifactRestoredFromTrash.php` | Events | FR-EVENT-001 |
| `src/Domain/Event/ArtifactTrashed.php` | Events | FR-EVENT-001 |
| `src/Domain/Event/ArtifactUnblocked.php` | Events | FR-EVENT-001 |
| `src/Domain/Exception/ActionForbiddenException.php` | Access | FR-ACCESS-001, FR-MODEL-001 |
| `src/Domain/Exception/ArtifactKitException.php` | Access | FR-ACCESS-001, FR-MODEL-001 |
| `src/Domain/Exception/ArtifactNotFoundException.php` | Access | FR-ACCESS-001, FR-MODEL-001 |
| `src/Domain/Exception/ContentRefusedException.php` | Publishing | FR-PUBLISH-001 |
| `src/Domain/Exception/DownloadRefusedException.php` | Download gate | FR-GATE-001 |
| `src/Domain/Exception/InvalidValueException.php` | Access | FR-ACCESS-001, FR-MODEL-001 |
| `src/Domain/Exception/LockConflictException.php` | Concurrency | FR-CONC-001 |
| `src/Domain/Exception/StoreUnavailableException.php` | Content store | FR-STORE-001, FR-ACCESS-001 |
| `src/Domain/Exception/TitleChangedException.php` | Versions | FR-VERSION-001 |
| `src/Domain/Exception/VersionConflictException.php` | Versions | FR-VERSION-001 |
| `src/Domain/Model/ArtifactAction.php` | Model | FR-MODEL-001, FR-ACCESS-001 |
| `src/Domain/Model/ArtifactActor.php` | Model | FR-MODEL-001, FR-ACCESS-001 |
| `src/Domain/Model/ArtifactKind.php` | Model | FR-MODEL-001, FR-ACCESS-001 |
| `src/Domain/Model/ArtifactSubject.php` | Model | FR-MODEL-001, FR-ACCESS-001 |
| `src/Domain/Model/ArtifactTarget.php` | Model | FR-MODEL-001, FR-ACCESS-001 |
| `src/Domain/Model/Channel.php` | Model | FR-MODEL-001, FR-ACCESS-001 |
| `src/Domain/Port/ArtifactAccessPolicyInterface.php` | Ports | FR-ACCESS-001, FR-BUNDLE-002 |
| `src/Domain/Port/ArtifactContentStoreInterface.php` | Content store | FR-STORE-001 |
| `src/Domain/Port/ArtifactMarkdownRendererInterface.php` | Publishing | FR-PUBLISH-001, FR-BUNDLE-002 |
| `src/Domain/Port/ArtifactPageAddressInterface.php` | Ports | FR-ACCESS-001, FR-BUNDLE-002 |
| `src/Domain/Port/ArtifactPersonDirectoryInterface.php` | Ports | FR-ACCESS-001, FR-BUNDLE-002 |
| `src/Domain/Port/ArtifactRepositoryInterface.php` | Storage | FR-STORAGE-001 |
| `src/Domain/Port/ArtifactScopeResolverInterface.php` | Ports | FR-ACCESS-001, FR-BUNDLE-002 |
| `src/Domain/Port/ArtifactStorageLimitsInterface.php` | Publishing | FR-PUBLISH-001, FR-BUNDLE-002 |
| `src/Domain/Port/ArtifactSubjectKeyResolverInterface.php` | Ports | FR-ACCESS-001, FR-BUNDLE-002 |
| `src/Domain/Port/ArtifactViewContextProviderInterface.php` | Ports | FR-ACCESS-001, FR-BUNDLE-002 |
| `src/Domain/Port/ContentRateLimiterInterface.php` | Download gate | FR-GATE-001 |
| `src/Domain/Port/DownloadGateInterface.php` | Download gate | FR-GATE-001 |
| `src/Domain/Port/IdGeneratorInterface.php` | Model | FR-MODEL-001 |
| `src/Domain/Port/WriteRunnerInterface.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalArtifactRepository.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalDownloadGate.php` | Download gate | FR-GATE-001, FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalSql.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Dbal/DbalWriteRunner.php` | Concurrency | FR-CONC-001 |
| `src/Infrastructure/Dbal/TableNames.php` | Storage | FR-STORAGE-001, FR-CONC-001 |
| `src/Infrastructure/Doctrine/Entity/Artifact.php` | Storage | FR-STORAGE-001, FR-MODEL-001 |
| `src/Infrastructure/Doctrine/Entity/ArtifactGate.php` | Storage | FR-STORAGE-001, FR-MODEL-001 |
| `src/Infrastructure/Doctrine/Entity/ArtifactOpenRead.php` | Storage | FR-STORAGE-001, FR-MODEL-001 |
| `src/Infrastructure/Doctrine/Entity/ArtifactVersion.php` | Storage | FR-STORAGE-001, FR-MODEL-001 |
| `src/Infrastructure/Doctrine/SchemaMetadataListener.php` | Storage | FR-STORAGE-001, FR-MODEL-001 |
| `src/Infrastructure/Store/FileContentStream.php` | Content store | FR-STORE-001 |
| `src/Infrastructure/Store/FilesystemContentStore.php` | Content store | FR-STORE-001 |
| `src/Infrastructure/Support/NullViewContextProvider.php` | Ports | FR-BUNDLE-002 |
| `src/Infrastructure/Support/SymfonyContentRateLimiter.php` | Download gate | FR-GATE-001 |
| `src/Infrastructure/Support/UnknownPersonDirectory.php` | Ports | FR-BUNDLE-002 |
| `src/Infrastructure/Support/UuidIdGenerator.php` | Model | FR-MODEL-001 |
| `src/Infrastructure/Symfony/Command/CheckIsolationCommand.php` | Operations | FR-OPS-001, FR-CONTENT-001, FR-GATE-001 |
| `src/Infrastructure/Symfony/Command/GenerateKeyCommand.php` | Tickets | FR-OPS-001, FR-TICKET-001 |
| `src/Infrastructure/Symfony/Command/MaintainCommand.php` | Operations | FR-OPS-001 |
| `src/Infrastructure/Symfony/Command/PersonalDataCommand.php` | Privacy | FR-PRIVACY-001 |
| `src/Infrastructure/Symfony/Controller/ActionController.php` | Pages | FR-PAGE-001, FR-CONC-001 |
| `src/Infrastructure/Symfony/Controller/ContentController.php` | Content route | FR-CONTENT-001 |
| `src/Infrastructure/Symfony/Controller/FormController.php` | Pages | FR-PAGE-001, FR-CONC-001 |
| `src/Infrastructure/Symfony/Controller/PageController.php` | Pages | FR-PAGE-001, FR-CONC-001 |
| `src/Infrastructure/Symfony/DependencyInjection/Compiler/RequiredPortsPass.php` | Bundle and DI | FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/ConfigurationTree.php` | Bundle and DI | FR-BUNDLE-001 |
| `src/Infrastructure/Symfony/DependencyInjection/Requirement.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/ServiceDefinitions.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/DependencyInjection/SettingsFactory.php` | Bundle and DI | FR-BUNDLE-001, FR-BUNDLE-002 |
| `src/Infrastructure/Symfony/EventSubscriber/ContentIsolationSubscriber.php` | Content route | FR-CONTENT-001 |
| `src/Infrastructure/Symfony/EventSubscriber/PageExceptionSubscriber.php` | Pages | FR-PAGE-001, FR-ACCESS-001 |
| `src/Infrastructure/Symfony/EventSubscriber/PagePolicySubscriber.php` | Pages | FR-PAGE-001, FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Form/FormProfile.php` | Pages | FR-PAGE-001, FR-BUNDLE-001 |
| `src/Infrastructure/Symfony/Form/PublishType.php` | Pages | FR-PAGE-001, FR-BUNDLE-001 |
| `src/Infrastructure/Symfony/Form/RenameType.php` | Pages | FR-PAGE-001, FR-BUNDLE-001 |
| `src/Infrastructure/Symfony/Http/ContentHeaders.php` | Content route | FR-CONTENT-001 |
| `src/Infrastructure/Symfony/Http/ContentSender.php` | Content route | FR-CONTENT-001 |
| `src/Infrastructure/Symfony/Http/FixedPages.php` | Content route | FR-CONTENT-001 |
| `src/Infrastructure/Symfony/Probe/CurlHttpProbe.php` | Operations | FR-OPS-001 |
| `src/Infrastructure/Symfony/Probe/HttpProbeInterface.php` | Operations | FR-OPS-001 |
| `src/Infrastructure/Symfony/Probe/ProbeResponse.php` | Operations | FR-OPS-001 |
| `src/Infrastructure/Symfony/Routing/ArtifactKitRouteLoader.php` | Pages | FR-PAGE-001, FR-CONTENT-001 |
| `src/Infrastructure/Symfony/Security/ArtifactKitAccessCheckerInterface.php` | Pages | FR-PAGE-001, FR-TRASH-001 |
| `src/Infrastructure/Symfony/Security/RoleArtifactKitAccessChecker.php` | Pages | FR-PAGE-001, FR-TRASH-001 |
| `src/Infrastructure/Symfony/Security/UserIdentifierSubjectKeyResolver.php` | Ports | FR-BUNDLE-002, FR-ACCESS-001 |
| `src/Infrastructure/Symfony/Twig/ArtifactFrameExtension.php` | Pages | FR-PAGE-001 |
| `src/Infrastructure/Symfony/Twig/FrameView.php` | Pages | FR-PAGE-001 |
| `src/Infrastructure/Symfony/Web/PageViews.php` | Pages | FR-PAGE-001 |
| `src/Infrastructure/Symfony/Web/UiNames.php` | Pages | FR-PAGE-001 |
| `src/Infrastructure/Symfony/Web/WebContext.php` | Pages | FR-PAGE-001 |
| `src/NowoArtifactKitBundle.php` | Bundle and DI | FR-BUNDLE-001 |
| `src/Resources/assets/css/artifact-kit.css` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/artifact-kit-lib.test.ts` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/artifact-kit-lib.ts` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/artifact-kit.test.ts` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/artifact-kit.ts` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/logger.test.ts` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/logger.ts` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/script-banner.test.ts` | Page script | FR-PAGE-001 |
| `src/Resources/assets/src/script-banner.ts` | Page script | FR-PAGE-001 |
| `src/Resources/config/doctrine/Artifact.orm.xml` | Storage | FR-STORAGE-001 |
| `src/Resources/config/doctrine/ArtifactGate.orm.xml` | Storage | FR-STORAGE-001 |
| `src/Resources/config/doctrine/ArtifactOpenRead.orm.xml` | Storage | FR-STORAGE-001 |
| `src/Resources/config/doctrine/ArtifactVersion.orm.xml` | Storage | FR-STORAGE-001 |
| `src/Resources/public/css/artifact-kit.css` | Page script | FR-PAGE-001 |
| `src/Resources/public/js/artifact-kit.js` | Page script | FR-PAGE-001 |
| `src/Resources/translations/NowoArtifactKitBundle.ca.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.de.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.en.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.es.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.eu.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.fr.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.gl.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.it.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.nl.yaml` | I18n | FR-I18N-001 |
| `src/Resources/translations/NowoArtifactKitBundle.pt.yaml` | I18n | FR-I18N-001 |
| `src/Resources/views/_assets.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/_versions.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/admin.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/list.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/publish.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/rename.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/trash.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/view.html.twig` | Pages | FR-PAGE-001 |
| `src/Resources/views/window.html.twig` | Pages | FR-PAGE-001 |
| `src/Testing/ArtifactContentStoreContractTestCase.php` | Content store | FR-STORE-001 |

| Total production sources | 153 / 153 |
| --- | --- |
