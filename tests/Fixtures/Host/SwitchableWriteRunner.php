<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Closure;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Port\WriteRunnerInterface;

/**
 * Decorates the kit's write runner: when `$conflict` is set, every write fails with that lock conflict code.
 */
final class SwitchableWriteRunner implements WriteRunnerInterface
{
    public ?string $conflict = null;

    /** @var (Closure(): void)|null runs once before the next write (another request that wins the race) */
    public ?Closure $before = null;

    public function __construct(private readonly WriteRunnerInterface $inner)
    {
    }

    public function write(callable $work): mixed
    {
        if ($this->conflict !== null) {
            throw new LockConflictException($this->conflict);
        }

        if ($this->before instanceof Closure) {
            $before       = $this->before;
            $this->before = null;
            $before();
        }

        return $this->inner->write($work);
    }
}
