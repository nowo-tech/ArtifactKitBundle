<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Smoke;

use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;

final class BootTest extends KernelTestCase
{
    #[Test]
    public function itPublishesAndViews(): void
    {
        $this->boot();
        $result = $this->publish();
        $view   = $this->operations()->view(self::actor('bob'), 's-team-a', $result->artifactId);
        self::assertSame('Sales report', $view->artifact->title);
    }
}
