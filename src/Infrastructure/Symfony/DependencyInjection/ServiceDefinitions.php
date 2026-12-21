<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection;

use Monolog\LogRecord;
use Nowo\ArtifactKitBundle\Application\Access\AccessGuard;
use Nowo\ArtifactKitBundle\Application\ArtifactOperations;
use Nowo\ArtifactKitBundle\Application\Content\KindDetector;
use Nowo\ArtifactKitBundle\Application\ContentGateway;
use Nowo\ArtifactKitBundle\Application\Maintenance;
use Nowo\ArtifactKitBundle\Application\PersonalData;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettings;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Application\Settings\ConfiguredArtifactKitSettingsProvider;
use Nowo\ArtifactKitBundle\Application\Ticket\TicketCodec;
use Nowo\ArtifactKitBundle\Application\Ticket\TicketKeyring;
use Nowo\ArtifactKitBundle\Application\Version\PruningRule;
use Nowo\ArtifactKitBundle\Bridge\Monolog\RedactTicketsProcessor;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\ArtifactFileContext;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\StorageKitContentStore;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\StorageKitUserResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactAccessPolicyInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactMarkdownRendererInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPageAddressInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactRepositoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactScopeResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactStorageLimitsInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactSubjectKeyResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactViewContextProviderInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ContentRateLimiterInterface;
use Nowo\ArtifactKitBundle\Domain\Port\DownloadGateInterface;
use Nowo\ArtifactKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\ArtifactKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalArtifactRepository;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalDownloadGate;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\SchemaMetadataListener;
use Nowo\ArtifactKitBundle\Infrastructure\Store\FilesystemContentStore;
use Nowo\ArtifactKitBundle\Infrastructure\Support\NullViewContextProvider;
use Nowo\ArtifactKitBundle\Infrastructure\Support\SymfonyContentRateLimiter;
use Nowo\ArtifactKitBundle\Infrastructure\Support\UnknownPersonDirectory;
use Nowo\ArtifactKitBundle\Infrastructure\Support\UuidIdGenerator;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command\CheckIsolationCommand;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command\GenerateKeyCommand;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command\MaintainCommand;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command\PersonalDataCommand;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\ActionController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\ContentController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\FormController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\PageController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\RequiredPortsPass;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber\ContentIsolationSubscriber;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber\PageExceptionSubscriber;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber\PagePolicySubscriber;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form\PublishType;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form\RenameType;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentSender;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\FixedPages;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\CurlHttpProbe;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\HttpProbeInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing\ArtifactKitRouteLoader;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security\ArtifactKitAccessCheckerInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security\RoleArtifactKitAccessChecker;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security\UserIdentifierSubjectKeyResolver;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Twig\ArtifactFrameExtension;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\PageViews;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\WebContext;
use Nowo\StorageKitBundle\Upload\FileUploaderInterface;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnit;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitPolicy;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

use function class_exists;
use function interface_exists;
use function is_string;
use function sprintf;

/**
 * The kit's services. Everything is stateless or resets itself (REQ-RUNTIME-003: FrankenPHP worker mode without a
 * kernel reset). The required host ports are checked by {@see RequiredPortsPass}.
 */
final class ServiceDefinitions
{
    /** Service / parameter prefix. */
    public const P = 'nowo_artifact_kit.';

    /** The environment variables (contract 5.2: these settings come only from the environment). */
    public const ENV = [
        'scripts'                => 'ARTIFACT_KIT_SCRIPTS',
        'content_base_url'       => 'ARTIFACT_KIT_CONTENT_BASE_URL',
        'app_origin'             => 'ARTIFACT_KIT_APP_ORIGIN',
        'ticket_key'             => 'ARTIFACT_KIT_TICKET_KEY',
        'ticket_key_previous'    => 'ARTIFACT_KIT_TICKET_KEY_PREVIOUS',
        'downloads_total'        => 'ARTIFACT_KIT_DOWNLOADS_TOTAL',
        'downloads_workers'      => 'ARTIFACT_KIT_DOWNLOADS_WORKERS',
        'require_fetch_metadata' => 'ARTIFACT_KIT_REQUIRE_FETCH_METADATA',
    ];

    /**
     * Registers the services.
     *
     * @param array<string, mixed> $config the processed configuration
     *
     * @throws InvalidArgumentException when a configured package is missing
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        /** @var array{route_prefix: string, max_bytes: int, trash_days: int, ticket_seconds: int, content_requests_per_minute: int, downloads: array{seconds: int, per_person: int}, mcp: array{max_content_bytes: int}, transaction: array{max_replays: int, lock_seconds: int}, rate_limiter_pool: string, store: array{adapter: ?string, directory: ?string, user_resolver: ?string}, doctrine: array{entity_manager: ?string, mapping: string, table_prefix: string}, security: array{access_roles: list<string>, access_checker: ?string, allow_unauthenticated: bool}} $config */
        $logger = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $clock  = new Reference('clock');
        $container->setParameter(RequiredPortsPass::LOADED, true);
        $container->setParameter(self::P . 'route_prefix', $config['route_prefix']);
        foreach (self::ENV as $name) {
            if (!$container->hasParameter('env(' . $name . ')') && $name !== self::ENV['ticket_key'] && $name !== self::ENV['downloads_total'] && $name !== self::ENV['downloads_workers']) {
                $container->setParameter('env(' . $name . ')', '');
            }
        }

        self::settings($container, $config);
        self::storage($container, $config, $logger, $clock);
        self::store($container, $config['store'], $config['max_bytes']);
        self::application($container, $logger, $events, $clock);
        self::web($container, $config['route_prefix'], $config['security'], $logger, $clock);
        self::commands($container, $config['route_prefix']);
        if (class_exists(LogRecord::class)) {
            $container->setDefinition(RedactTicketsProcessor::class, (new Definition(RedactTicketsProcessor::class))->addTag('monolog.processor'));
        }
    }

    /**
     * The settings (configuration + environment) and the ticket keys.
     *
     * @param array{max_bytes: int, trash_days: int, ticket_seconds: int, content_requests_per_minute: int, downloads: array{seconds: int, per_person: int}, mcp: array{max_content_bytes: int}} $config
     */
    private static function settings(ContainerBuilder $container, array $config): void
    {
        $env = static fn (string $key): string => '%env(' . self::ENV[$key] . ')%';
        $container->setDefinition(ArtifactKitSettings::class, (new Definition(ArtifactKitSettings::class))
            ->setFactory([SettingsFactory::class, 'create'])
            ->setArguments([
                ['max_bytes' => $config['max_bytes'], 'trash_days' => $config['trash_days'], 'ticket_seconds' => $config['ticket_seconds'], 'content_requests_per_minute' => $config['content_requests_per_minute'], 'downloads' => $config['downloads'], 'mcp' => $config['mcp']],
                $env('scripts'),
                $env('content_base_url'),
                $env('app_origin'),
                $env('downloads_total'),
                $env('downloads_workers'),
                $env('require_fetch_metadata'),
            ]));
        // REQ-RUNTIME-004: a host serves the settings from elsewhere by aliasing the interface.
        $container->setDefinition(ConfiguredArtifactKitSettingsProvider::class, new Definition(ConfiguredArtifactKitSettingsProvider::class, [new Reference(ArtifactKitSettings::class)]));
        if (!$container->has(ArtifactKitSettingsProviderInterface::class)) {
            $container->setAlias(ArtifactKitSettingsProviderInterface::class, ConfiguredArtifactKitSettingsProvider::class);
        }
        $container->setDefinition(TicketKeyring::class, new Definition(TicketKeyring::class, [$env('ticket_key'), $env('ticket_key_previous')]));
        $container->setDefinition(TicketCodec::class, new Definition(TicketCodec::class, [new Reference(TicketKeyring::class)]));
    }

    /**
     * DBAL storage, the write runner and the mapping listener.
     *
     * @param array{doctrine: array{entity_manager: ?string, table_prefix: string}, transaction: array{max_replays: int, lock_seconds: int}, rate_limiter_pool: string} $config
     */
    private static function storage(ContainerBuilder $container, array $config, Reference $logger, Reference $clock): void
    {
        $p       = self::P;
        $manager = $config['doctrine']['entity_manager'];
        $container->setAlias($p . 'entity_manager', is_string($manager) && $manager !== '' ? sprintf('doctrine.orm.%s_entity_manager', $manager) : 'doctrine.orm.entity_manager');
        $container->setDefinition($p . 'connection', (new Definition('Doctrine\DBAL\Connection'))->setFactory([new Reference($p . 'entity_manager'), 'getConnection']));
        $container->setDefinition(TableNames::class, new Definition(TableNames::class, [$config['doctrine']['table_prefix']]));
        $container->setDefinition(DbalArtifactRepository::class, new Definition(DbalArtifactRepository::class, [new Reference($p . 'connection'), new Reference(TableNames::class)]));
        $container->setAlias(ArtifactRepositoryInterface::class, DbalArtifactRepository::class);
        $container->setDefinition(DbalDownloadGate::class, new Definition(DbalDownloadGate::class, [new Reference($p . 'connection'), new Reference(TableNames::class)]));
        $container->setAlias(DownloadGateInterface::class, DbalDownloadGate::class);
        $container->setDefinition($p . 'write_unit', (new Definition(WriteUnit::class, [
            new Reference('doctrine'),
            new Definition(WriteUnitPolicy::class, [$config['transaction']['max_replays']]),
            null,
            $clock,
            $logger,
            null,
            new Reference('nowo_transaction_doctrine.commit_ledger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('monolog.logger', ['channel' => 'artifact_kit']));
        $container->setDefinition(DbalWriteRunner::class, new Definition(DbalWriteRunner::class, [
            new Reference($p . 'write_unit'),
            (new Definition(DoctrineTransactionRunner::class))->setFactory([DoctrineTransactionRunner::class, 'forConnection'])->setArguments([new Reference($p . 'connection'), 1, $logger]),
            new Reference($p . 'connection'),
            $config['transaction']['lock_seconds'],
        ]));
        $container->setAlias(WriteRunnerInterface::class, DbalWriteRunner::class);
        $container->setDefinition(SchemaMetadataListener::class, (new Definition(SchemaMetadataListener::class, [$config['doctrine']['table_prefix']]))
            ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']));
        $container->setDefinition(UuidIdGenerator::class, new Definition(UuidIdGenerator::class));
        $container->setAlias(IdGeneratorInterface::class, UuidIdGenerator::class);
        $container->setDefinition(SymfonyContentRateLimiter::class, new Definition(SymfonyContentRateLimiter::class, [new Definition(CacheStorage::class, [new Reference($config['rate_limiter_pool'])])]));
        $container->setAlias(ContentRateLimiterInterface::class, SymfonyContentRateLimiter::class);
    }

    /**
     * The shipped content stores.
     *
     * @param array{adapter: ?string, directory: ?string, user_resolver: ?string} $store
     *
     * @throws InvalidArgumentException when StorageKit is missing
     */
    private static function store(ContainerBuilder $container, array $store, int $maxBytes): void
    {
        if ($store['adapter'] === 'filesystem') {
            $container->setDefinition(FilesystemContentStore::class, new Definition(FilesystemContentStore::class, [$store['directory']]));
            $container->setAlias(ArtifactContentStoreInterface::class, FilesystemContentStore::class);
        }
        if ($store['adapter'] === 'storage_kit') {
            Requirement::check(interface_exists(FileUploaderInterface::class), 'nowo_artifact_kit.store.adapter: storage_kit needs nowo-tech/storage-kit-bundle >= 2.2.3.');
            Requirement::check(is_string($store['user_resolver']) && $store['user_resolver'] !== '', 'nowo_artifact_kit.store.adapter: storage_kit needs store.user_resolver (a StorageKitUserResolverInterface service).');
            $container->setAlias(StorageKitUserResolverInterface::class, (string) $store['user_resolver']);
            $container->setDefinition(ArtifactFileContext::class, (new Definition(ArtifactFileContext::class, [$maxBytes]))
                ->addTag('nowo_storage_kit.file_context')
                ->addTag('kernel.reset', ['method' => 'reset']));
            $container->setDefinition(StorageKitContentStore::class, new Definition(StorageKitContentStore::class, [
                new Reference(FileUploaderInterface::class),
                new Reference('Nowo\StorageKitBundle\Download\FileReaderInterface'),
                new Reference('Nowo\StorageKitBundle\Reference\FileReferencesInterface'),
                new Reference('Nowo\StorageKitBundle\Lifecycle\FileRemoverInterface'),
                new Reference('Nowo\StorageKitBundle\Reference\FileUris'),
                new Reference(ArtifactFileContext::class),
                new Reference(StorageKitUserResolverInterface::class),
            ]));
            $container->setAlias(ArtifactContentStoreInterface::class, StorageKitContentStore::class);
        }
    }

    /**
     * The application services and the optional ports' defaults.
     */
    private static function application(ContainerBuilder $container, Reference $logger, Reference $events, Reference $clock): void
    {
        $settings = new Reference(ArtifactKitSettingsProviderInterface::class);
        $optional = static fn (string $port): Reference => new Reference($port, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->setDefinition(NullViewContextProvider::class, new Definition(NullViewContextProvider::class));
        $container->setDefinition(UnknownPersonDirectory::class, new Definition(UnknownPersonDirectory::class));
        $container->setDefinition(UserIdentifierSubjectKeyResolver::class, new Definition(UserIdentifierSubjectKeyResolver::class));
        $container->setDefinition(AccessGuard::class, (new Definition(AccessGuard::class, [new Reference(ArtifactAccessPolicyInterface::class), $logger]))->addTag('monolog.logger', ['channel' => 'artifact_kit']));
        $container->setDefinition(ArtifactOperations::class, (new Definition(ArtifactOperations::class, [
            new Reference(ArtifactRepositoryInterface::class),
            new Reference(WriteRunnerInterface::class),
            new Reference(AccessGuard::class),
            new Reference(ArtifactContentStoreInterface::class),
            new Definition(KindDetector::class),
            new Definition(PruningRule::class),
            $settings,
            $clock,
            new Reference(IdGeneratorInterface::class),
            $optional(ArtifactStorageLimitsInterface::class),
            $optional(ArtifactMarkdownRendererInterface::class),
            $events,
            $logger,
        ]))->setPublic(true)->addTag('monolog.logger', ['channel' => 'artifact_kit']));
        $container->setDefinition(ContentGateway::class, (new Definition(ContentGateway::class, [
            new Reference(TicketCodec::class),
            new Reference(ArtifactRepositoryInterface::class),
            new Reference(AccessGuard::class),
            new Reference(DownloadGateInterface::class),
            new Reference(ContentRateLimiterInterface::class),
            new Reference(ArtifactContentStoreInterface::class),
            $settings,
            $clock,
            $optional(ArtifactMarkdownRendererInterface::class),
        ]))->setPublic(true));
        $container->setDefinition(Maintenance::class, (new Definition(Maintenance::class, [
            new Reference(ArtifactRepositoryInterface::class),
            new Reference(ArtifactContentStoreInterface::class),
            new Reference(DownloadGateInterface::class),
            new Reference(ArtifactOperations::class),
            $clock,
        ]))->setPublic(true));
        $container->setDefinition(PersonalData::class, (new Definition(PersonalData::class, [
            new Reference(ArtifactRepositoryInterface::class),
            new Reference(ArtifactContentStoreInterface::class),
            new Reference(DownloadGateInterface::class),
            new Reference(WriteRunnerInterface::class),
        ]))->setPublic(true));
    }

    /**
     * Routes, controllers, guards, forms and the Twig function.
     *
     * @param array{access_roles: list<string>, access_checker: ?string, allow_unauthenticated: bool} $security
     */
    private static function web(ContainerBuilder $container, string $prefix, array $security, Reference $logger, Reference $clock): void
    {
        $settings   = new Reference(ArtifactKitSettingsProviderInterface::class);
        $translator = new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $tokens     = new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->setDefinition(ArtifactKitRouteLoader::class, (new Definition(ArtifactKitRouteLoader::class, [$prefix, '%kernel.environment%']))->addTag('routing.loader'));
        $container->setDefinition(FixedPages::class, new Definition(FixedPages::class, [$translator]));
        $container->setDefinition(ContentSender::class, new Definition(ContentSender::class, [new Reference(ContentGateway::class), $clock]));
        $container->setDefinition(RoleArtifactKitAccessChecker::class, new Definition(RoleArtifactKitAccessChecker::class, [
            $security['access_roles'],
            new Reference('security.role_hierarchy', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]));
        $container->setAlias(ArtifactKitAccessCheckerInterface::class, $security['access_checker'] ?? RoleArtifactKitAccessChecker::class);
        $container->setDefinition(WebContext::class, new Definition(WebContext::class, [
            new Reference(ArtifactScopeResolverInterface::class),
            new Reference(ArtifactSubjectKeyResolverInterface::class),
            new Reference(ArtifactViewContextProviderInterface::class),
            new Reference(ArtifactKitAccessCheckerInterface::class),
            $security['allow_unauthenticated'],
            $tokens,
        ]));
        $container->setDefinition(PageViews::class, new Definition(PageViews::class, [new Reference('router'), new Reference('security.csrf.token_manager'), $clock]));
        $controller = static fn (Definition $definition): Definition => $definition->setPublic(true)->setAutoconfigured(false)->addTag('controller.service_arguments');
        $container->setDefinition(ContentController::class, $controller(new Definition(ContentController::class, [
            new Reference(ContentGateway::class),
            $settings,
            new Reference(ArtifactPageAddressInterface::class),
            new Reference(FixedPages::class),
            new Reference(ContentSender::class),
        ])));
        $container->setDefinition(PageController::class, $controller(new Definition(PageController::class, [
            new Reference(ArtifactOperations::class),
            new Reference(ContentGateway::class),
            new Reference(ContentSender::class),
            new Reference(WebContext::class),
            new Reference(PageViews::class),
            new Reference(ArtifactPersonDirectoryInterface::class),
            $settings,
            new Reference('twig'),
            new Reference('router'),
            $prefix,
        ])));
        $container->setDefinition(FormController::class, $controller(new Definition(FormController::class, [
            new Reference(ArtifactOperations::class),
            new Reference(AccessGuard::class),
            new Reference(WebContext::class),
            $settings,
            new Reference('form.factory'),
            new Reference('twig'),
            new Reference('router'),
            new Reference('translator'),
        ])));
        $container->setDefinition(ActionController::class, $controller(new Definition(ActionController::class, [
            new Reference(ArtifactOperations::class),
            new Reference(WebContext::class),
            new Reference('security.csrf.token_manager'),
            new Reference('router'),
            new Reference('translator'),
        ])));
        $container->setDefinition(ContentIsolationSubscriber::class, (new Definition(ContentIsolationSubscriber::class, [
            ArtifactKitRouteLoader::contentPath($prefix),
            $settings,
            new Reference(FixedPages::class),
            $tokens,
            $logger,
        ]))->addTag('kernel.event_subscriber')->addTag('monolog.logger', ['channel' => 'artifact_kit']));
        $container->setDefinition(PagePolicySubscriber::class, (new Definition(PagePolicySubscriber::class, [$logger]))->addTag('kernel.event_subscriber'));
        $container->setDefinition(PageExceptionSubscriber::class, (new Definition(PageExceptionSubscriber::class))->addTag('kernel.event_subscriber'));
        $container->setDefinition(PublishType::class, (new Definition(PublishType::class))->addTag('form.type'));
        $container->setDefinition(RenameType::class, (new Definition(RenameType::class))->addTag('form.type'));
        $container->setDefinition(ArtifactFrameExtension::class, (new Definition(ArtifactFrameExtension::class, [new Reference('translator'), new Reference('request_stack')]))->addTag('twig.extension'));
    }

    /**
     * The console commands.
     */
    private static function commands(ContainerBuilder $container, string $prefix): void
    {
        $container->setDefinition(MaintainCommand::class, (new Definition(MaintainCommand::class, [new Reference(Maintenance::class)]))->addTag('console.command', ['command' => 'nowo:artifact-kit:maintain']));
        $container->setDefinition(GenerateKeyCommand::class, (new Definition(GenerateKeyCommand::class))->addTag('console.command', ['command' => 'nowo:artifact-kit:generate-key']));
        $container->setDefinition(PersonalDataCommand::class, (new Definition(PersonalDataCommand::class, [new Reference(PersonalData::class)]))->addTag('console.command', ['command' => 'nowo:artifact-kit:personal-data']));
        $container->setDefinition(CurlHttpProbe::class, (new Definition(CurlHttpProbe::class))->setLazy(false));
        if (!$container->has(HttpProbeInterface::class)) {
            $container->setAlias(HttpProbeInterface::class, CurlHttpProbe::class);
        }
        $container->setDefinition(CheckIsolationCommand::class, (new Definition(CheckIsolationCommand::class, [
            new Reference(ContentGateway::class),
            new Reference(DownloadGateInterface::class),
            new Reference(ArtifactKitSettingsProviderInterface::class),
            new Reference(HttpProbeInterface::class),
            $prefix,
        ]))->addTag('console.command', ['command' => 'nowo:artifact-kit:check-isolation']));
    }
}
