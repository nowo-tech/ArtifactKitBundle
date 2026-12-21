<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command;

use Nowo\ArtifactKitBundle\Application\ContentGateway;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Domain\Port\DownloadGateInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\ContentController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\HttpProbeInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\ProbeResponse;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing\ArtifactKitRouteLoader;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function array_intersect;
use function array_keys;
use function bin2hex;
use function count;
use function explode;
use function in_array;
use function is_numeric;
use function is_string;
use function preg_match;
use function rtrim;
use function sleep;
use function sprintf;
use function str_repeat;
use function str_starts_with;
use function substr;
use function substr_count;

/**
 * `nowo:artifact-kit:check-isolation --url=https://app.example`: checks what really arrives through the web server
 * (contract 4.4 "Guards", 4.6, 9.1 test 5). It serves the **check page** (`max_bytes` of filler, no artifact, no data)
 * with tickets of its own, and fails when:
 *
 * - the content answer does not carry exactly the headers of 4.3 (one policy, the expected one; no cookie, `Link`,
 *   `Refresh`, report or CORS header);
 * - `Range` or a conditional request gets anything but 200 and the full body;
 * - a load without `Sec-Fetch-Dest` gets the content (with `require_fetch_metadata` on) or any load gets a redirect
 *   that is not the `document` one;
 * - `%2f`, `%5c` or `..` under the content path, also with a letter of the path encoded, reach a file or the
 *   application (the web server must refuse them, 4.4);
 * - a content address with an encoded letter gets anything but 4xx, or one behind the front controller
 *   (`/index.php/artifacts/r/…`) is not refused by the web server itself: that way skips the write limit (4.6), also
 *   for the download route;
 * - **a reader that stops reading still holds its PHP worker after `downloads.seconds` + 30 seconds**, for each HTTP
 *   version the server offers (4.6). Without a passing check: no production. With an https URL and no `--http`, HTTP/2
 *   is reported as not checked, and that is a failure.
 *
 * Exit code 0 only when every check passes.
 */
final class CheckIsolationCommand extends Command
{
    /** Headers a web server may add to any answer (transport); reported, not failed. */
    public const TRANSPORT = ['date', 'server', 'alt-svc', 'via', 'connection', 'keep-alive', 'transfer-encoding', 'vary', 'strict-transport-security'];

    /**
     * Dependencies.
     */
    public function __construct(
        private readonly ContentGateway $gateway,
        private readonly DownloadGateInterface $gate,
        private readonly ArtifactKitSettingsProviderInterface $settings,
        private readonly HttpProbeInterface $probe,
        private readonly string $prefix,
    ) {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    protected function configure(): void
    {
        $this
            ->setDescription('Checks the content route behind the real web server: headers, Range, Sec-Fetch-Dest, path tricks and stalled readers.')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'Origin the browsers use for the content route (https://app.example, or the content site).')
            ->addOption('skip-stall', null, InputOption::VALUE_NONE, 'Skip the stalled-reader check (it waits downloads.seconds + 30 seconds per HTTP version).')
            ->addOption('wait', null, InputOption::VALUE_REQUIRED, 'Seconds to wait for the stalled reader (default downloads.seconds + 30).')
            ->addOption('http', null, InputOption::VALUE_REQUIRED, 'HTTP versions of the stalled-reader check, comma separated: 1.1 and 2 (2 needs https). Default 1.1; with an https URL name every version browsers can use, or the command fails.');
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $url = $input->getOption('url');
        if (!is_string($url) || preg_match('#^https?://[^/\s]+$#D', rtrim($url, '/')) !== 1) {
            $output->writeln('<error>--url must be an origin such as https://app.example</error>');

            return Command::INVALID;
        }
        $http     = $input->getOption('http');
        $versions = array_intersect(['1.1', '2'], explode(',', is_string($http) ? $http : '1.1'));
        if ($versions === []) {
            $output->writeln('<error>--http must be 1.1, 2 or 1.1,2</error>');

            return Command::INVALID;
        }
        $settings = $this->settings->settings();
        $origin   = rtrim($url, '/');
        $path     = ArtifactKitRouteLoader::contentPath($this->prefix);
        $base     = $origin . $path;
        $policy   = ContentHeaders::staticPolicy(ContentController::frameAncestors($settings));
        $failures = 0;

        $failures += $this->check($output, 'content load (iframe)', function () use ($base, $policy, $settings): ?string {
            $answer = $this->probe->request('GET', $base . $this->gateway->issueCheck(), ['Sec-Fetch-Dest' => 'iframe']);

            return $answer->status !== 200 ? 'status ' . $answer->status : (self::headers($answer, $policy) ?? ($answer->bodyLength !== $settings->maxBytes ? 'body ' . $answer->bodyLength . ' bytes, expected ' . $settings->maxBytes : null));
        });
        $failures += $this->check($output, 'Range and conditional requests', function () use ($base, $settings): ?string {
            $answer = $this->probe->request('GET', $base . $this->gateway->issueCheck(), ['Sec-Fetch-Dest' => 'iframe', 'Range' => 'bytes=0-9', 'If-None-Match' => '*', 'If-Modified-Since' => 'Sat, 01 Jan 2000 00:00:00 GMT']);

            return $answer->status !== 200 || $answer->bodyLength !== $settings->maxBytes ? sprintf('status %d with %d bytes', $answer->status, $answer->bodyLength) : null;
        });
        $failures += $this->check($output, 'no Sec-Fetch-Dest', function () use ($base, $settings): ?string {
            $answer = $this->probe->request('GET', $base . $this->gateway->issueCheck(), []);
            if ($answer->first('location') !== null) {
                return 'a redirect';
            }

            return $settings->requireFetchMetadata && $answer->status === 200 ? 'the content was served' : null;
        });
        $failures += $this->check($output, 'Sec-Fetch-Dest: document (check ticket)', function () use ($base): ?string {
            $answer = $this->probe->request('GET', $base . $this->gateway->issueCheck(), ['Sec-Fetch-Dest' => 'document']);

            return $answer->status !== 404 || $answer->first('location') !== null ? 'status ' . $answer->status : null;
        });
        // The same path with one letter encoded: servers that read the raw address miss it, browsers and PHP do not.
        $encoded = [substr($path, 0, -2) . '%72/', '/%' . bin2hex($path[1]) . substr($path, 2)];
        foreach ([$path, ...$encoded] as $prefix) {
            foreach ($this->tricks($path) as $trick) {
                $failures += $this->check($output, 'path trick ' . $prefix . $trick, fn (): ?string => $this->refusedByServer($this->probe->request('GET', $origin . $prefix . $trick, ['Sec-Fetch-Dest' => 'iframe']), $policy));
            }
        }
        foreach ($encoded as $prefix) {
            $failures += $this->check($output, 'content address with an encoded letter, ' . $prefix, function () use ($origin, $prefix): ?string {
                $answer = $this->probe->request('GET', $origin . $prefix . $this->gateway->issueCheck(), ['Sec-Fetch-Dest' => 'iframe']);

                return $answer->status < 400 || $answer->status > 499 ? 'status ' . $answer->status . ', expected 4xx' : null;
            });
        }
        foreach (['/index.php', '/%69ndex.php'] as $front) {
            $failures += $this->check($output, 'content address behind the front controller, ' . $front . $path, fn (): ?string => $this->refusedByServer($this->probe->request('GET', $origin . $front . $path . $this->gateway->issueCheck(), ['Sec-Fetch-Dest' => 'iframe']), $policy));
        }
        if ($input->getOption('skip-stall') === true) {
            $output->writeln('<comment>NOT CHECKED</comment> stalled reader (--skip-stall): run it before production');
        } else {
            $wait = $input->getOption('wait');
            $wait = is_numeric($wait) ? (int) $wait : $settings->placeSeconds();
            foreach ($versions as $version) {
                $failures += $this->check($output, 'stalled reader, HTTP/' . $version . ' (waits ' . $wait . ' s)', function () use ($base, $version, $wait): ?string {
                    $token  = $this->gateway->issueCheck();
                    $ticket = $this->gateway->ticket($token) ?? throw new RuntimeException('no ticket');
                    $this->probe->stall($base . $token, ['Sec-Fetch-Dest' => 'iframe'], $version, $wait);
                    for ($i = 0; $i < 5 && !$this->gate->released($ticket->id); ++$i) {
                        // A console command, never a request: waiting is the point.
                        sleep(1); // @phpstan-ignore frankenphp.hardening.noBlockingSleep
                    }

                    return $this->gate->released($ticket->id) ? null : 'the worker was still held: set the web server\'s write limit for the content paths (at or above downloads.seconds) so it frees a stalled worker';
                });
            }
            if (!in_array('2', $versions, true) && str_starts_with($url, 'https://')) {
                $output->writeln('<comment>NOT CHECKED</comment> stalled reader, HTTP/2: browsers use it over https; run with --http=1.1,2 (or --http=1.1 when the server does not offer it)');
                $failures += $http === null ? 1 : 0;
            }
        }
        $output->writeln($failures === 0 ? ($input->getOption('skip-stall') === true ? '<comment>The checks that ran passed. Not checked: the stalled reader.</comment>' : '<info>All checks passed.</info>') : sprintf('<error>%d check(s) failed: do not go to production.</error>', $failures));

        return $failures === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Addresses under the content path that try to leave it: to the front controller, and to a file every installation
     * has (the kit's own page script).
     *
     * @return list<string>
     */
    private function tricks(string $path): array
    {
        $up     = substr_count($path, '/') - 1;
        $tricks = [];
        foreach (['%2f', '%2F', '%5c', '%5C', '..%2f', '%2e%2e/'] as $trick) {
            $tricks[] = $trick . '..' . $trick . 'index.php';
        }
        foreach (['..%2f', '..%2F', '%2e%2e%2f', '..%5c'] as $trick) {
            $tricks[] = str_repeat($trick, $up) . 'bundles/nowoartifactkit/js/artifact-kit.js';
        }

        return $tricks;
    }

    /**
     * Null when the web server itself refused the address: 4xx, and not an answer of the application.
     */
    private function refusedByServer(ProbeResponse $answer, string $policy): ?string
    {
        if ($answer->status < 400 || $answer->status > 499) {
            return 'status ' . $answer->status . ' (the web server must refuse it)';
        }

        return in_array($policy, $answer->all('content-security-policy'), true) ? 'it reached the application (the web server must refuse it)' : null;
    }

    /**
     * The header problems of a content answer, or null.
     */
    public static function headers(ProbeResponse $answer, string $policy): ?string
    {
        foreach (array_keys($answer->headers) as $name) {
            if (!ContentHeaders::allowed($name, false) && !in_array($name, self::TRANSPORT, true)) {
                return 'unexpected header ' . $name;
            }
        }
        $policies = $answer->all('content-security-policy');
        if (count($policies) !== 1 || $policies[0] !== $policy) {
            return 'policy is not exactly the expected one';
        }
        foreach (ContentHeaders::base($policy) as $name => $value) {
            if ($answer->all($name) !== [$value]) {
                return $name . ' is not "' . $value . '"';
            }
        }

        return null;
    }

    /**
     * Runs one check and prints its result. Returns 1 on failure.
     *
     * @param callable(): ?string $check the failure text, or null
     */
    private function check(OutputInterface $output, string $name, callable $check): int
    {
        try {
            $failure = $check();
        } catch (Throwable $error) {
            $failure = $error->getMessage();
        }
        $output->writeln($failure === null ? sprintf('<info>PASS</info> %s', $name) : sprintf('<error>FAIL</error> %s: %s', $name, $failure));

        return $failure === null ? 0 : 1;
    }
}
