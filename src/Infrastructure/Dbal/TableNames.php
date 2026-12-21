<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Dbal;

/**
 * The kit's table names with the configured prefix (`doctrine.table_prefix`, REQ-ORM-002).
 */
final readonly class TableNames
{
    /** Artifacts. */
    public const ARTIFACT = 'artifact_kit_artifact';

    /** Versions. */
    public const VERSION = 'artifact_kit_version';

    /** Open reads (the limits of 4.6). */
    public const OPEN_READ = 'artifact_kit_open_read';

    /** The one gate row (the lock of 4.6). */
    public const GATE = 'artifact_kit_gate';

    /**
     * @param string $prefix `^[a-z][a-z0-9_]{0,15}$` or empty (checked by the configuration)
     */
    public function __construct(public string $prefix = 'nowo_')
    {
    }

    /**
     * The prefixed artifact table.
     */
    public function artifact(): string
    {
        return $this->prefix . self::ARTIFACT;
    }

    /**
     * The prefixed version table.
     */
    public function version(): string
    {
        return $this->prefix . self::VERSION;
    }

    /**
     * The prefixed open-read table.
     */
    public function openRead(): string
    {
        return $this->prefix . self::OPEN_READ;
    }

    /**
     * The prefixed gate table.
     */
    public function gate(): string
    {
        return $this->prefix . self::GATE;
    }
}
