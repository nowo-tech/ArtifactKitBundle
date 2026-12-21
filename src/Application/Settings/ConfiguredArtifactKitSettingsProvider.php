<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Settings;

/**
 * Default provider: the settings built from the configuration and the environment at container build.
 */
final readonly class ConfiguredArtifactKitSettingsProvider implements ArtifactKitSettingsProviderInterface
{
    /**
     * @param ArtifactKitSettings $settings the configured settings
     */
    public function __construct(private ArtifactKitSettings $settings)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function settings(): ArtifactKitSettings
    {
        return $this->settings;
    }
}
