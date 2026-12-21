<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection;

use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettings;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use SensitiveParameter;

use function filter_var;
use function intdiv;
use function is_bool;
use function is_numeric;
use function is_string;
use function trim;

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_BOOLEAN;

/**
 * Builds {@see ArtifactKitSettings} from the configuration and the environment when the service is first used (env
 * values are resolved at runtime). An empty environment value means "not set". `downloads.total` and
 * `downloads.workers` have **no default** (contract 4.6: the installation gives them), and the total may be at most a
 * quarter of the workers.
 */
final class SettingsFactory
{
    /**
     * The settings.
     *
     * @param array{max_bytes: int, trash_days: int, ticket_seconds: int, content_requests_per_minute: int, downloads: array{seconds: int, per_person: int}, mcp: array{max_content_bytes: int}} $config
     *
     * @throws InvalidValueException on a missing or invalid environment value
     */
    public static function create(
        array $config,
        mixed $scripts,
        mixed $contentBaseUrl,
        mixed $appOrigin,
        #[SensitiveParameter]
        mixed $downloadsTotal,
        mixed $downloadsWorkers,
        mixed $requireFetchMetadata,
    ): ArtifactKitSettings {
        $total   = self::int($downloadsTotal, 'ARTIFACT_KIT_DOWNLOADS_TOTAL');
        $workers = self::int($downloadsWorkers, 'ARTIFACT_KIT_DOWNLOADS_WORKERS');
        if ($total > intdiv($workers, 4)) {
            throw new InvalidValueException('ARTIFACT_KIT_DOWNLOADS_TOTAL (at most a quarter of ARTIFACT_KIT_DOWNLOADS_WORKERS)');
        }

        return new ArtifactKitSettings(
            self::bool($scripts, false, 'ARTIFACT_KIT_SCRIPTS'),
            self::text($contentBaseUrl),
            $config['max_bytes'],
            $config['trash_days'],
            $config['ticket_seconds'],
            $config['downloads']['seconds'],
            $total,
            $workers,
            $config['downloads']['per_person'],
            $config['content_requests_per_minute'],
            $config['mcp']['max_content_bytes'],
            self::bool($requireFetchMetadata, true, 'ARTIFACT_KIT_REQUIRE_FETCH_METADATA'),
            self::text($appOrigin),
        );
    }

    /**
     * A boolean environment value (empty: the default).
     *
     * @throws InvalidValueException
     */
    private static function bool(mixed $value, bool $default, string $name): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return $default;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? throw new InvalidValueException($name);
    }

    /**
     * A positive integer environment value (required).
     *
     * @throws InvalidValueException
     */
    private static function int(mixed $value, string $name): int
    {
        if (!is_numeric($value) || (int) $value < 1 || (string) (int) $value !== trim((string) $value)) {
            throw new InvalidValueException($name);
        }

        return (int) $value;
    }

    /**
     * A text environment value (empty: null).
     */
    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
