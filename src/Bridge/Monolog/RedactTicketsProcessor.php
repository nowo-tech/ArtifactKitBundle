<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Bridge\Monolog;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

use function is_array;
use function is_string;
use function preg_replace;

/**
 * Removes tickets from the text of log records (contract 4.1 and 7: no log of the kit has a ticket address, and the
 * host keeps the path out of its logs). In the message, and in the strings of the context and the extra data (nested
 * arrays too), it replaces: anything after `/r/` that looks like a ticket; any run of 120 or more ticket characters (a
 * ticket is always longer, so an address with an encoded letter is covered); every string under the key `ticket`, which
 * is how Symfony's router logs the route parameters. **Objects are not covered**: the text of a `Throwable` or another
 * object in the context is written by the formatter afterwards. The kit's own exceptions carry no address. Stateless.
 */
final readonly class RedactTicketsProcessor implements ProcessorInterface
{
    /** A ticket in a content address. */
    public const PATTERN = '#(/r/)[A-Za-z0-9_-]{16,}#';

    /** A ticket without its address. */
    public const BARE = '#[A-Za-z0-9_-]{120,}#';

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
        return preg_replace([self::PATTERN, self::BARE], [self::REDACTED, '[redacted]'], $value) ?? '[redacted]';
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
                $values[$key] = $key === 'ticket' ? '[redacted]' : self::text($value);
            } elseif (is_array($value)) {
                $values[$key] = self::values($value);
            }
        }

        return $values;
    }
}
