<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Settings;

/**
 * The one provider port of the runtime settings (contract 5.2; REQ-RUNTIME-004). The default reads the bundle
 * configuration and the environment; a host may alias its own (a database row), but the settings the contract reserves
 * for the environment must still come from it. Called per use (never memoised by the kit).
 */
interface ArtifactKitSettingsProviderInterface
{
    /**
     * The settings in force.
     */
    public function settings(): ArtifactKitSettings;
}
