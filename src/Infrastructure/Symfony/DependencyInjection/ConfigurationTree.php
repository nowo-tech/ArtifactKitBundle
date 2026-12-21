<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection;

use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettings;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;

use function is_array;
use function is_string;
use function preg_match;

/**
 * The strict configuration tree of `nowo_artifact_kit` (contract 5.2 "Configuration", REQ-SF-006). Unknown keys are
 * refused; ranges fail the container build. **Not here, by design** (REQ-RUNTIME-004, contract 5.2): `scripts`,
 * `content_base_url`, the ticket key, `downloads.total`, `downloads.workers` and `require_fetch_metadata` come only
 * from the environment ({@see ServiceDefinitions::ENV}); the `sandbox` value is not configurable at all.
 */
final class ConfigurationTree
{
    /** Path prefix syntax. */
    public const PREFIX_PATTERN = '#^(/[a-z0-9][a-z0-9_-]*)+$#D';

    /** Store adapters shipped with the kit. */
    public const STORES = ['storage_kit', 'filesystem'];

    /**
     * Defines the tree under the root node.
     */
    public static function define(ArrayNodeDefinition $root): void
    {
        $children = $root->children();
        self::web($children);
        self::limits($children);
        self::store($children);
        self::doctrine($children);
        self::security($children);
        $children->end();

        $root
            ->validate()
                ->ifTrue(static function (mixed $config): bool {
                    $store = is_array($config) && is_array($config['store'] ?? null) ? $config['store'] : [];

                    return ($store['adapter'] ?? null) === 'filesystem' && !is_string($store['directory'] ?? null);
                })
                ->thenInvalid('nowo_artifact_kit.store.adapter: filesystem needs store.directory.')
            ->end();
    }

    /**
     * `route_prefix`.
     */
    private static function web(NodeBuilder $children): void
    {
        $children
            ->scalarNode('route_prefix')
                ->info('Path prefix of the pages and of the content route (`<prefix>/r/<ticket>`). Keep it out of the firewall\'s session for `<prefix>/r/`, out of the HTTP log and out of the service worker.')
                ->defaultValue('/artifacts')
                ->validate()
                    ->ifTrue(static fn (mixed $value): bool => !is_string($value) || preg_match(self::PREFIX_PATTERN, $value) !== 1)
                    ->thenInvalid('nowo_artifact_kit.route_prefix must be a path like /artifacts (lowercase letters, digits, "_" and "-", no trailing slash).')
                ->end()
            ->end();
    }

    /**
     * Sizes, times and limits of 4.6 that may live in the configuration.
     */
    private static function limits(NodeBuilder $children): void
    {
        $children
            ->integerNode('max_bytes')
                ->info('Largest page in bytes. 1 MB is recommended for 0.1.0; raise it (at most 10 MB) only after check-isolation passes at that size.')
                ->defaultValue(ArtifactKitSettings::DEFAULT_MAX_BYTES)->min(1)->max(ArtifactKitSettings::LIMIT_MAX_BYTES)
            ->end()
            ->integerNode('trash_days')->info('Days in the trash before the daily command purges.')->defaultValue(30)->min(1)->max(3650)->end()
            ->integerNode('ticket_seconds')->info('Seconds a ticket may start a load (plus 5 for clock differences).')->defaultValue(60)->min(10)->max(120)->end()
            ->integerNode('content_requests_per_minute')->info('Content route requests per person and minute.')->defaultValue(120)->min(1)->max(10000)->end()
            ->arrayNode('downloads')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('seconds')->info('Longest download. The web server\'s write limit on the content paths must be at or above it, and must free a stalled worker within it.')->defaultValue(60)->min(5)->max(600)->end()
                    ->integerNode('per_person')->info('Loads at once per person (429 beyond).')->defaultValue(4)->min(1)->max(64)->end()
                ->end()
            ->end()
            ->arrayNode('mcp')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_content_bytes')->info('0.2.0: can only lower the fixed MCP limits.')->defaultValue(ArtifactKitSettings::MCP_BASE64_MAX)->min(1)->max(ArtifactKitSettings::MCP_BASE64_MAX)->end()
                ->end()
            ->end()
            ->arrayNode('transaction')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_replays')->info('Replays of a write unit after a lock conflict.')->defaultValue(2)->min(0)->max(5)->end()
                    ->integerNode('lock_seconds')->info('Longest wait for a row lock of a write.')->defaultValue(5)->min(1)->max(30)->end()
                ->end()
            ->end()
            ->scalarNode('rate_limiter_pool')->info('Cache pool of the content rate (shared by all servers).')->defaultValue('cache.rate_limiter')->cannotBeEmpty()->end();
    }

    /**
     * `store`: one of the shipped adapters, or null when the host aliases ArtifactContentStoreInterface itself.
     */
    private static function store(NodeBuilder $children): void
    {
        $children
            ->arrayNode('store')
                ->addDefaultsIfNotSet()
                ->children()
                    ->enumNode('adapter')
                        ->info('storage_kit (nowo-tech/storage-kit-bundle >= 2.2.3), filesystem (one server or a shared volume), or null: the host aliases ArtifactContentStoreInterface.')
                        ->values([null, ...self::STORES])
                        ->defaultNull()
                    ->end()
                    ->scalarNode('directory')->info('Directory of the filesystem adapter (outside the public folder).')->defaultNull()->end()
                    ->scalarNode('user_resolver')->info('storage_kit: service id of StorageKitUserResolverInterface (the user object of a person key).')->defaultNull()->end()
                ->end()
            ->end();
    }

    /**
     * `security`: who may open the administrators' pages (REQ-UI-002, contract 3.4), besides the access policy.
     */
    private static function security(NodeBuilder $children): void
    {
        $children
            ->arrayNode('security')
                ->info('Who may open the administrators\' pages (list, block, unblock), besides the access policy. A refusal is a 404.')
                ->addDefaultsIfNotSet()
                ->children()
                    ->arrayNode('access_roles')
                        ->info('The user must hold at least one. An empty list: no role check here (firewall, checker and access policy only).')
                        ->performNoDeepMerging()
                        ->scalarPrototype()->cannotBeEmpty()->end()
                        ->defaultValue(['ROLE_ADMIN'])
                    ->end()
                    ->scalarNode('access_checker')->info('Service id of an ArtifactKitAccessCheckerInterface; null: the role checker.')->defaultNull()->end()
                    ->booleanNode('allow_unauthenticated')->info('DEV/DEMO only: skips this check. A signed-in person is still needed (the access policy is asked about a person).')->defaultFalse()->end()
                ->end()
            ->end();
    }

    /**
     * `doctrine`.
     */
    private static function doctrine(NodeBuilder $children): void
    {
        $children
            ->arrayNode('doctrine')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('entity_manager')->info('Entity manager whose connection holds the tables (null: the default).')->defaultNull()->end()
                    ->enumNode('mapping')->info('Read-only mapping for schema tools: xml or attribute.')->values(['xml', 'attribute'])->defaultValue('xml')->end()
                    ->scalarNode('table_prefix')
                        ->info('Table prefix (REQ-ORM-002).')
                        ->defaultValue('nowo_')
                        ->validate()
                            ->ifTrue(static fn (mixed $value): bool => !is_string($value) || ($value !== '' && preg_match('/^[a-z][a-z0-9_]{0,15}$/D', $value) !== 1))
                            ->thenInvalid('nowo_artifact_kit.doctrine.table_prefix must be empty or 1-16 of a-z, 0-9 and "_", starting with a letter.')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }
}
