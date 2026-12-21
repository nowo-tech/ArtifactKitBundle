<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle;

use Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\RequiredPortsPass;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection\ConfigurationTree;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection\ServiceDefinitions;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form\FormProfile;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\UiNames;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function array_key_exists;
use function array_key_first;
use function is_array;
use function is_dir;
use function is_string;

/**
 * Artifacts for Symfony: people publish small HTML, SVG and Markdown pages in a scope, with versions, a trash, a block
 * for administrators, and a viewer that shows each page in a sandboxed frame on a content route with no session and no
 * current user (contract draft 4). The bytes live in a host store (StorageKit adapter included); every write goes
 * through DBAL in one short transaction with exact re-checks.
 *
 * 0.1.0 ships the core, the screens, the content route and its guards, the StorageKit adapter and the hostile fixture;
 * 0.2.0 adds the API and the MCP operations; 0.3.0 the card and the embed page.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class NowoArtifactKitBundle extends AbstractBundle
{
    /** Configuration root and service / parameter prefix. */
    public const ALIAS = 'nowo_artifact_kit';

    /** Translation domain. */
    public const TRANSLATION_DOMAIN = UiNames::TRANSLATION_DOMAIN;

    /** Twig namespace of the templates (REQ-TWIG-002): `@NowoArtifactKitBundle/...`, overrides in `templates/bundles/NowoArtifactKitBundle/`. */
    public const TWIG_NAMESPACE = UiNames::TWIG_NAMESPACE;

    /** FormKit profile of the bundle's forms. */
    public const FORM_PROFILE = FormProfile::NAME;

    /** Asset package of the built script and style (REQ-ASSETS-003). */
    public const ASSET_PACKAGE = 'nowo_artifact_kit';

    /** Public base path of the assets (`assets:install`). */
    public const ASSET_BASE_PATH = '/bundles/nowoartifactkit';

    /** Doctrine mapping name. */
    public const MAPPING_NAME = 'NowoArtifactKitBundle';

    protected string $extensionAlias = self::ALIAS;

    /**
     * The bundle's resources live in `src/Resources`.
     */
    public function getPath(): string
    {
        return __DIR__;
    }

    /**
     * Adds the pass that fails the build when a required host port is missing (contract 5).
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new RequiredPortsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }

    /**
     * The strict configuration tree (contract 5.2, \"Configuration\").
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        ConfigurationTree::define($definition->rootNode());
    }

    /**
     * Registers the read-only mapping of the kit tables (XML by default, attributes on request) on the configured
     * entity manager, so schema tools, migrations and a host's drift gate see them; the Twig namespace, the FormKit
     * profile and the asset package of the pages.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $this->prependUi($builder);
        if (!$builder->hasExtension('doctrine')) {
            return;
        }
        $manager = null;
        $mapping = 'xml';
        foreach ($builder->getExtensionConfig(self::ALIAS) as $config) {
            $doctrine = is_array($config) && is_array($config['doctrine'] ?? null) ? $config['doctrine'] : [];
            if (array_key_exists('entity_manager', $doctrine)) {
                $manager = is_string($doctrine['entity_manager']) && $doctrine['entity_manager'] !== '' ? $doctrine['entity_manager'] : null;
            }
            if (($doctrine['mapping'] ?? null) === 'attribute') {
                $mapping = 'attribute';
            }
        }
        $manager ??= $this->defaultEntityManager($builder);
        $builder->prependExtensionConfig('doctrine', ['orm' => ['entity_managers' => [$manager => ['mappings' => [self::MAPPING_NAME => [
            'type'      => $mapping,
            'dir'       => $mapping === 'xml' ? __DIR__ . '/Resources/config/doctrine' : __DIR__ . '/Infrastructure/Doctrine/Entity',
            'prefix'    => 'Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity',
            'is_bundle' => false,
        ]]]]]]);
    }

    /**
     * Registers the services.
     *
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        ServiceDefinitions::register($builder, $config);
    }

    /**
     * The Twig namespace `NowoArtifactKitBundle` (host overrides in `templates/bundles/NowoArtifactKitBundle/` first,
     * then the bundle copy; the frame and the warning are not templates), the FormKit profile `artifact_kit` when the
     * host does not declare it, and the asset package `nowo_artifact_kit`.
     */
    private function prependUi(ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('framework')) {
            $builder->prependExtensionConfig('framework', ['assets' => ['packages' => [self::ASSET_PACKAGE => ['base_path' => self::ASSET_BASE_PATH]]]]);
        }
        if ($builder->hasExtension('twig')) {
            $paths   = [];
            $project = $builder->hasParameter('kernel.project_dir') ? $builder->getParameter('kernel.project_dir') : null;
            if (is_string($project) && is_dir($project . '/templates/bundles/' . self::TWIG_NAMESPACE)) {
                $paths[$project . '/templates/bundles/' . self::TWIG_NAMESPACE] = self::TWIG_NAMESPACE;
            }
            $paths[__DIR__ . '/Resources/views'] = self::TWIG_NAMESPACE;
            $builder->prependExtensionConfig('twig', ['paths' => $paths]);
        }
        if ($builder->hasExtension('nowo_form_kit')) {
            $declared = false;
            foreach ($builder->getExtensionConfig('nowo_form_kit') as $config) {
                $declared = $declared || (is_array($config) && is_array($config['profiles'] ?? null) && array_key_exists(self::FORM_PROFILE, $config['profiles']));
            }
            if (!$declared) {
                $builder->prependExtensionConfig('nowo_form_kit', ['profiles' => [self::FORM_PROFILE => [
                    'alias'              => self::FORM_PROFILE,
                    'translation_domain' => self::TRANSLATION_DOMAIN,
                    'defaults'           => ['attr' => ['class' => 'nowo-ui-input'], 'row_attr' => []],
                ]]]);
            }
        }
    }

    /**
     * The host's default entity manager name: `doctrine.orm.default_entity_manager`, else the first declared one, else
     * `default` (DoctrineBundle's own rule).
     */
    private function defaultEntityManager(ContainerBuilder $builder): string
    {
        $first = null;
        foreach ($builder->getExtensionConfig('doctrine') as $doctrine) {
            $orm = is_array($doctrine) && is_array($doctrine['orm'] ?? null) ? $doctrine['orm'] : [];
            if (is_string($orm['default_entity_manager'] ?? null) && $orm['default_entity_manager'] !== '') {
                return $orm['default_entity_manager'];
            }
            if ($first === null && is_array($orm['entity_managers'] ?? null) && $orm['entity_managers'] !== []) {
                $first = (string) array_key_first($orm['entity_managers']);
            }
        }

        return $first ?? 'default';
    }
}
