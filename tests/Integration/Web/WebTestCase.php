<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Web;

use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * A browser on the test kernel, never rebooted (services are not reset between requests unless the kernel does it).
 */
abstract class WebTestCase extends KernelTestCase
{
    protected KernelBrowser $browser;

    /**
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     * @param array<string, bool|string> $env
     */
    protected function web(array $config = [], array $features = [], array $env = []): KernelBrowser
    {
        $this->boot($config, ['memory_store' => true] + $features, $env);
        $this->browser = $this->newBrowser();

        return $this->browser;
    }

    protected function newBrowser(): KernelBrowser
    {
        self::assertNotNull($this->kernel);
        $browser = new KernelBrowser($this->kernel);
        $browser->disableReboot();

        return $browser;
    }

    protected function login(string $identifier, ?KernelBrowser $browser = null): void
    {
        ($browser ?? $this->browser)->loginUser(new InMemoryUser($identifier, 'x', $identifier === 'root' ? ['ROLE_USER', 'ROLE_OPS'] : ['ROLE_USER']), 'main');
    }

    protected function code(?KernelBrowser $browser = null): int
    {
        return ($browser ?? $this->browser)->getResponse()->getStatusCode();
    }

    protected function body(?KernelBrowser $browser = null): string
    {
        return ($browser ?? $this->browser)->getInternalResponse()->getContent();
    }

    protected function header(string $name, ?KernelBrowser $browser = null): ?string
    {
        return ($browser ?? $this->browser)->getResponse()->headers->get($name);
    }

    /**
     * A content ticket for a person (the viewer page makes the same).
     */
    protected function ticket(string $artifactId, string $person = 'bob', ?int $version = null, ?string $context = null): string
    {
        $view   = $this->operations()->view(self::actor($person, $context), 's-team-a', $artifactId, $version);
        $ticket = $this->gateway()->issue(self::actor($person, $context), $view->artifact, $view->selected->number);
        self::assertNotNull($ticket);

        return $ticket;
    }

    /**
     * Loads the content address with Sec-Fetch-Dest (null: no header).
     *
     * @param array<string, string> $server
     */
    protected function content(string $ticket, ?string $dest = 'iframe', string $method = 'GET', array $server = [], ?KernelBrowser $browser = null): void
    {
        if ($dest !== null) {
            $server['HTTP_SEC_FETCH_DEST'] = $dest;
        }
        ($browser ?? $this->browser)->request($method, '/artifacts/r/' . $ticket, [], [], $server);
    }
}
