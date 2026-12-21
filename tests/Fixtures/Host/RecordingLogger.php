<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps the log records of the test kernel (nothing is printed).
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{0: mixed, 1: string, 2: array<mixed>}> */
    public array $records = [];

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, (string) $message, $context];
    }

    /**
     * The messages of one level.
     *
     * @return list<string>
     */
    public function messages(string $level): array
    {
        $found = [];
        foreach ($this->records as [$recordLevel, $message]) {
            if ($recordLevel === $level) {
                $found[] = $message;
            }
        }

        return $found;
    }
}
