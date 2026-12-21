<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Bridge\Monolog;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

use function is_array;
use function is_string;
use function preg_replace;

/**
 * Removes ticket addresses from every log record (contract 4.1 and 7: no log of the kit has a ticket address, and the
 * host keeps the path out of its logs): anything after `/r/` that looks like a ticket becomes `[redacted]`. Stateless.
 */
final readonly class RedactTicketsProcessor implements ProcessorInterface
{
    /** A ticket in a content address. */
    public const PATTERN = '#(/r/)[A-Za-z0-9_-]{16,}#';

    /** Replacement. */
    public const REDACTED = '$1[redacted]';

    /**
     * {@inheritDoc}
     */
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(message: self::text($record->message), context: self::values($record->context), extra: self::values($record->extra));
    }

    /**
     * A string without tickets.
     */
    private static function text(string $value): string
    {
        return preg_replace(self::PATTERN, self::REDACTED, $value) ?? '[redacted]';
    }

    /**
     * Context / extra values without tickets (nested arrays too).
     *
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private static function values(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $values[$key] = self::text($value);
            } elseif (is_array($value)) {
                $values[$key] = self::values($value);
            }
        }

        return $values;
    }
}
