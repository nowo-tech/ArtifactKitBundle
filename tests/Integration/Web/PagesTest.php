<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Web;

use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\SwitchableWriteRunner;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;

use function file_put_contents;
use function is_dir;
use function json_decode;
use function mkdir;
use function sys_get_temp_dir;
use function tempnam;

use const PHP_URL_PATH;

/**
 * Contract 8 and annex B: the list, trash, administration, viewer and form pages, with CSRF, roles and conflicts.
 */
final class PagesTest extends WebTestCase
{
    #[Test]
    public function theListAndTheViewerForAMember(): void
    {
        $this->web([], ['directory' => true]);
        $id = $this->publish('<!DOCTYPE html><p>Hi</p>', title: 'Q4 <b>report</b>')->artifactId;
        $this->login('bob');
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a');
        self::assertSame(200, $this->code());
        self::assertSame('Q4 <b>report</b>', $crawler->filter('[data-testid="artifact-kit-row-title"]')->text());
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id, [], [], ['HTTP_SEC_FETCH_DEST' => 'document']);
        self::assertSame(200, $this->code());
        $frame = $crawler->filter('iframe');
        self::assertCount(1, $frame);
        self::assertSame('', $frame->attr('sandbox'));
        self::assertStringStartsWith('http://localhost/artifacts/r/', (string) $frame->attr('src'));
        $policies = $this->browser->getResponse()->headers->all('content-security-policy');
        self::assertContains("frame-src http://localhost/artifacts/r/; frame-ancestors 'none'", $policies);
        self::assertStringContainsString('no-store', (string) $this->header('Cache-Control'));
        self::assertStringContainsString('Alice Example', $this->body());
        // Loaded without Sec-Fetch-Dest (a fetch, or an old browser): no ticket in the page.
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id);
        self::assertCount(0, $crawler->filter('iframe[src], iframe[data-nowo-artifact-kit-src]'));
        // An old version, its own window, the download.
        $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 1, self::source('<p>2</p>'));
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '?version=1&window=1', [], [], ['HTTP_SEC_FETCH_DEST' => 'document']);
        self::assertSame(200, $this->code());
        self::assertCount(1, $crawler->filter('iframe'));
        $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '/v/1/download');
        self::assertSame(200, $this->code());
        self::assertSame('<!DOCTYPE html><p>Hi</p>', $this->body());
        self::assertSame('attachment; filename="q4-b-report-b.html"', $this->header('Content-Disposition'));
        $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '/v/9/download');
        self::assertSame(404, $this->code());
    }

    #[Test]
    public function withoutTheHeaderTheHostMayPutTheTicketInData(): void
    {
        $this->web([], [], ['ARTIFACT_KIT_REQUIRE_FETCH_METADATA' => '0', 'ARTIFACT_KIT_SCRIPTS' => '1']);
        $id = $this->publish('<!DOCTYPE html><p>Hi</p>')->artifactId;
        $this->login('bob');
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id);
        self::assertStringStartsWith('http://localhost/artifacts/r/', (string) $crawler->filter('iframe')->attr('data-nowo-artifact-kit-src'));
        self::assertSame('allow-scripts', $crawler->filter('iframe')->attr('sandbox'));
    }

    #[Test]
    public function strangersGetTheSameNotFound(): void
    {
        // Without debug, as in production: the error page has no trace.
        $this->web([], ['no_debug' => true]);
        $id = $this->publish()->artifactId;
        $this->browser->request('GET', '/artifacts/s/team-a');
        self::assertContains($this->code(), [401, 403]);
        $this->login('carol');
        $bodies = [];
        foreach (['/artifacts/s/team-a', '/artifacts/s/team-a/a/' . $id, '/artifacts/s/team-a/trash', '/artifacts/s/nope', '/artifacts/s/team-b/a/' . $id, '/artifacts/s/team-a/a/' . $id . '/v/1/download'] as $path) {
            $this->browser->request('GET', $path);
            self::assertSame(404, $this->code(), $path);
            $bodies[] = $this->body();
        }
        // A signed-in user that is not a person of the kit (its identifier cannot be a key).
        $this->login("bad\tname");
        $this->browser->request('GET', '/artifacts/s/team-a');
        $bodies[] = $this->body();
        self::assertCount(1, array_unique($bodies));
        $this->login('bob');
        $this->browser->request('GET', '/artifacts/s/team-a/new');
        self::assertSame(403, $this->code());
        $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '/publish');
        self::assertSame(403, $this->code());
        $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '/rename');
        self::assertSame(403, $this->code());
        $this->policy()->mode = 'unavailable';
        $this->browser->request('GET', '/artifacts/s/team-a');
        self::assertSame(503, $this->code());
    }

    #[Test]
    public function publishNewThenAVersionThenAConflict(): void
    {
        $this->web();
        $this->login('alice');
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a/new');
        self::assertSame(200, $this->code());
        $form                                = $crawler->filter('form[name="artifact_kit_publish"]')->form();
        $form['artifact_kit_publish[title]'] = 'Board pack';
        self::upload($form, 'artifact_kit_publish[file]', self::file('<!DOCTYPE html><p>one</p>'));
        $this->browser->submit($form);
        self::assertSame(303, $this->code());
        $location = (string) $this->header('Location');
        self::assertMatchesRegularExpression('#^/artifacts/s/team-a/a/[0-9a-f-]{36}$#', $location);
        // A version through fetch: JSON.
        $crawler = $this->browser->request('GET', $location . '/publish');
        $form    = $crawler->filter('form[name="artifact_kit_publish"]')->form();
        self::upload($form, 'artifact_kit_publish[file]', self::file('<p>two</p>'));
        $this->browser->submit($form, [], ['HTTP_X_NOWO_ARTIFACT_KIT' => 'fetch']);
        self::assertSame(200, $this->code());
        self::assertSame(['location' => $location], json_decode($this->body(), true));
        // The same form again (base 1): a conflict, as JSON and as a page.
        self::upload($form, 'artifact_kit_publish[file]', self::file('<p>three</p>'));
        $this->browser->submit($form, [], ['HTTP_X_NOWO_ARTIFACT_KIT' => 'fetch']);
        self::assertSame(409, $this->code());
        self::assertSame(2, self::json($this->body())['currentVersion'] ?? null);
        self::upload($form, 'artifact_kit_publish[file]', self::file('<p>three</p>'));
        $crawler = $this->browser->submit($form);
        self::assertSame(409, $this->code());
        self::assertCount(1, $crawler->filter('[data-testid="artifact-kit-conflict"]'));
        self::assertSame('2', $crawler->filter('input[name="artifact_kit_publish[base]"]')->attr('value'));
        // Refused content: JSON with the reason, and on the page.
        $form = $crawler->filter('form[name="artifact_kit_publish"]')->form();
        self::upload($form, 'artifact_kit_publish[file]', self::file("\x00\x01binary"));
        $this->browser->submit($form, [], ['HTTP_X_NOWO_ARTIFACT_KIT' => 'fetch']);
        self::assertSame(415, $this->code());
        self::assertSame('binary', self::json($this->body())['error'] ?? null);
        self::upload($form, 'artifact_kit_publish[file]', self::file("\x00\x01binary"));
        $this->browser->submit($form);
        self::assertSame(415, $this->code());
        // Refused through fetch on a new artifact; an invalid version form; a title with a control character.
        $crawler                             = $this->browser->request('GET', '/artifacts/s/team-a/new');
        $form                                = $crawler->filter('form[name="artifact_kit_publish"]')->form();
        $form['artifact_kit_publish[title]'] = 'x';
        self::upload($form, 'artifact_kit_publish[file]', self::file("\x00binary"));
        $this->browser->submit($form, [], ['HTTP_X_NOWO_ARTIFACT_KIT' => 'fetch']);
        self::assertSame(415, $this->code());
        $form = $this->browser->request('GET', $location . '/publish')->filter('form[name="artifact_kit_publish"]')->form();
        $this->browser->submit($form);
        self::assertSame(422, $this->code());
        $form                               = $this->browser->request('GET', $location . '/rename')->filter('form')->form();
        $form['artifact_kit_rename[title]'] = '   ';
        $this->browser->submit($form);
        self::assertSame(422, $this->code());
        // No file: invalid form.
        $crawler                             = $this->browser->request('GET', '/artifacts/s/team-a/new');
        $form                                = $crawler->filter('form[name="artifact_kit_publish"]')->form();
        $form['artifact_kit_publish[title]'] = 'x';
        $this->browser->submit($form);
        self::assertSame(422, $this->code());
    }

    #[Test]
    public function lockConflictsAnswer409WithTheCode(): void
    {
        $this->web();
        $id = $this->publish()->artifactId;
        $this->login('alice');
        $new                                = $this->browser->request('GET', '/artifacts/s/team-a/new')->filter('form[name="artifact_kit_publish"]')->form();
        $version                            = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '/publish')->filter('form[name="artifact_kit_publish"]')->form();
        $rename                             = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '/rename')->filter('form')->form();
        $view                               = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id);
        $tokens                             = self::tokens($view);
        $this->writes()->conflict           = LockConflictException::UNKNOWN;
        $new['artifact_kit_publish[title]'] = 'T';
        self::upload($new, 'artifact_kit_publish[file]', self::file('<p>x</p>'));
        $this->browser->submit($new);
        self::assertSame([409, 'CONFLICT_002'], [$this->code(), $this->header('X-Conflict-Code')]);
        self::upload($version, 'artifact_kit_publish[file]', self::file('<p>x</p>'));
        $this->browser->submit($version);
        self::assertSame([409, 'CONFLICT_002'], [$this->code(), $this->header('X-Conflict-Code')]);
        $this->browser->submit($rename);
        self::assertSame([409, 'CONFLICT_002'], [$this->code(), $this->header('X-Conflict-Code')]);
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/trash', ['_token' => $tokens['trash'] ?? '']);
        self::assertSame([409, 'CONFLICT_002'], [$this->code(), $this->header('X-Conflict-Code')]);
        $this->writes()->conflict = null;
    }

    #[Test]
    public function renameTrashRestoreAndPurgeWithCsrf(): void
    {
        $this->web();
        $id = $this->publish()->artifactId;
        $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 1, self::source('<p>2</p>'));
        $this->login('alice');
        $crawler                            = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id . '/rename');
        $form                               = $crawler->filter('form')->form();
        $form['artifact_kit_rename[title]'] = 'Renamed';
        $this->browser->submit($form);
        self::assertSame(303, $this->code());
        // A stale rename: the title changed meanwhile.
        $form['artifact_kit_rename[title]'] = 'Again';
        $this->browser->submit($form);
        self::assertSame(409, $this->code());
        $form                               = $this->browser->getCrawler()->filter('form')->form();
        $form['artifact_kit_rename[title]'] = '';
        $this->browser->submit($form);
        self::assertSame(422, $this->code());
        $view   = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id);
        $tokens = self::tokens($view);
        // Restore needs ?base=; a wrong CSRF token is 403.
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/v/1/restore', ['_token' => 'bad']);
        self::assertSame(403, $this->code());
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/v/1/restore', ['_token' => $tokens['restore'] ?? '']);
        self::assertSame(303, $this->code());
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/v/1/restore?base=2', ['_token' => $tokens['restore'] ?? '']);
        self::assertSame(303, $this->code());
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/v/1/restore?base=2', ['_token' => $tokens['restore'] ?? '']);
        self::assertSame(303, $this->code(), 'a stale restore: a warning, no change');
        $this->writes()->conflict = LockConflictException::NOT_APPLIED;
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/v/1/restore?base=3', ['_token' => $tokens['restore'] ?? '']);
        self::assertSame(409, $this->code());
        $this->writes()->conflict = null;
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/trash', ['_token' => $tokens['trash'] ?? '']);
        self::assertSame(303, $this->code());
        $trash = $this->browser->request('GET', '/artifacts/s/team-a/trash');
        self::assertSame(200, $this->code());
        $tokens                   = self::tokens($trash);
        $this->writes()->conflict = LockConflictException::NOT_APPLIED;
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/untrash', ['_token' => $tokens['untrash'] ?? '']);
        self::assertSame(409, $this->code());
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/purge', ['_token' => $tokens['purge'] ?? '']);
        self::assertSame(409, $this->code());
        $this->writes()->conflict = null;
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/untrash', ['_token' => $tokens['untrash'] ?? '']);
        self::assertSame(303, $this->code());
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/trash', ['_token' => $tokens['trash'] ?? self::tokens($this->browser->request('GET', '/artifacts/s/team-a/a/' . $id))['trash'] ?? '']);
        $tokens = self::tokens($this->browser->request('GET', '/artifacts/s/team-a/trash'));
        $this->browser->request('POST', '/artifacts/s/team-a/a/' . $id . '/purge', ['_token' => $tokens['purge'] ?? '']);
        self::assertSame(303, $this->code());
        self::assertSame([], $this->memoryStore()->objects);
    }

    #[Test]
    public function theAdministrationBlocksAndUnblocks(): void
    {
        $this->web();
        $id = $this->publish()->artifactId;
        $this->login('alice');
        $this->browser->request('GET', '/artifacts/admin');
        self::assertSame(200, $this->code());
        self::assertStringNotContainsString('Sales report', $this->body());
        $this->login('root');
        $crawler = $this->browser->request('GET', '/artifacts/admin?page=1');
        self::assertStringContainsString('Sales report', $this->body());
        $tokens = self::tokens($crawler);
        $this->browser->request('POST', '/artifacts/admin/' . $id . '/block', ['_token' => $tokens['block'] ?? '']);
        self::assertSame(303, $this->code());
        $tokens                   = self::tokens($this->browser->request('GET', '/artifacts/admin'));
        $this->writes()->conflict = LockConflictException::UNKNOWN;
        $this->browser->request('POST', '/artifacts/admin/' . $id . '/unblock', ['_token' => $tokens['unblock'] ?? '']);
        self::assertSame(409, $this->code());
        $this->writes()->conflict = null;
        $this->browser->request('POST', '/artifacts/admin/' . $id . '/unblock', ['_token' => $tokens['unblock'] ?? '']);
        self::assertSame(303, $this->code());
    }

    private function writes(): SwitchableWriteRunner
    {
        return $this->service('test.writes', SwitchableWriteRunner::class);
    }

    /**
     * The CSRF tokens of the action forms of a page, by the last path segment of the action.
     *
     * @return array<string, string>
     */
    private static function tokens(Crawler $crawler): array
    {
        $tokens = [];
        $crawler->filter('form')->each(static function (Crawler $form) use (&$tokens): void {
            $action = (string) $form->attr('action');
            $token  = $form->filter('input[name="_token"]');
            if ($token->count() === 1) {
                $path                    = (string) parse_url($action, PHP_URL_PATH);
                $tokens[basename($path)] = (string) $token->attr('value');
            }
        });

        return $tokens;
    }

    /**
     * @return array<mixed>
     */
    private static function json(string $body): array
    {
        $data = json_decode($body, true);
        self::assertIsArray($data);

        return $data;
    }

    private static function upload(Form $form, string $field, string $path): void
    {
        $input = $form[$field];
        self::assertInstanceOf(FileFormField::class, $input);
        $input->upload($path);
    }

    private static function file(string $bytes): string
    {
        $dir = sys_get_temp_dir() . '/nowo-artifact-kit-uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }
        $path = (string) tempnam($dir, 'up');
        file_put_contents($path, $bytes);

        return $path;
    }
}
