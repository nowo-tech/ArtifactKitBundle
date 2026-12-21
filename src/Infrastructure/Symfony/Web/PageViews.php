<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactPage;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactRecord;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactView;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing\ArtifactKitRouteLoader as R;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Column;
use Nowo\UiKitBundle\View\Confirm;
use Nowo\UiKitBundle\View\EmptyState;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\ListPage;
use Nowo\UiKitBundle\View\PageHeader;
use Nowo\UiKitBundle\View\Pagination;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

use function array_map;
use function ceil;
use function is_array;
use function is_string;
use function max;

/**
 * The UiKit view models of the kit's pages (REQ-UI-003: `page/list` scaffolds, page headers, actions, confirm
 * dialogs, empty states, pagination). Every POST action carries a CSRF token bound to the action and the artifact
 * ({@see self::csrfId()}). Stateless.
 */
final readonly class PageViews
{
    /** Translation domain. */
    private const D = UiNames::TRANSLATION_DOMAIN;

    /**
     * Dependencies.
     */
    public function __construct(
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The CSRF token id of a POST action on an artifact.
     */
    public static function csrfId(string $action, string $artifactId): string
    {
        return 'nowo_artifact_kit/' . $action . '/' . $artifactId;
    }

    /**
     * The scope's list.
     */
    public function list(ArtifactPage $page, string $scope): ListPage
    {
        $publish = $page->mayPublish ? Action::create($this->urls->generate(R::PUBLISH_NEW, ['scope' => $scope]), new Label('artifact_kit.list.publish', self::D)) : null;
        $actions = [Action::view($this->urls->generate(R::TRASH, ['scope' => $scope]), new Label('artifact_kit.list.trash', self::D))];
        if ($publish instanceof Action) {
            $actions = [$publish, ...$actions];
        }

        return new ListPage(
            new PageHeader(new Label('artifact_kit.list.title', self::D), null, $actions),
            [new Column('title', new Label('artifact_kit.column.title', self::D), required: true, phone: 'primary'), new Column('kind', new Label('artifact_kit.column.kind', self::D)), new Column('version', new Label('artifact_kit.column.version', self::D), align: 'end'), new Column('updated', new Label('artifact_kit.column.updated', self::D), priority: 2), new Column('state', new Label('artifact_kit.column.state', self::D))],
            array_map(fn (ArtifactRecord $artifact): array => $this->row($artifact, $scope), $page->items),
            null,
            [],
            $this->pagination($page, R::LIST, ['scope' => $scope]),
            new EmptyState(new Label('artifact_kit.list.empty.title', self::D), new Label($page->mayPublish ? 'artifact_kit.list.empty.publish' : 'artifact_kit.list.empty.no_publish', self::D), $publish),
            bundle: UiNames::TWIG_NAMESPACE,
        );
    }

    /**
     * The scope's trash, with the days left.
     */
    public function trash(ArtifactPage $page, string $scope, int $trashDays): ListPage
    {
        $now  = $this->clock->now();
        $rows = array_map(fn (ArtifactRecord $artifact): array => $this->row($artifact, $scope) + ['days_left' => self::daysLeft($artifact->deletedAt ?? $now, $trashDays, $now)], $page->items);

        return new ListPage(
            new PageHeader(new Label('artifact_kit.trash.title', self::D), new Label('artifact_kit.trash.intro', self::D, ['%days%' => $trashDays]), [Action::view($this->urls->generate(R::LIST, ['scope' => $scope]), new Label('artifact_kit.trash.back', self::D))]),
            [new Column('title', new Label('artifact_kit.column.title', self::D), required: true, phone: 'primary'), new Column('kind', new Label('artifact_kit.column.kind', self::D)), new Column('days_left', new Label('artifact_kit.column.days_left', self::D), align: 'end')],
            $rows,
            null,
            fn (mixed $row): array => [
                new Action('restore', new Label('artifact_kit.trash.untrash', self::D), $this->urls->generate(R::UNTRASH, ['scope' => $scope, 'id' => self::id($row)]), method: 'POST', csrfToken: $this->token('untrash', self::id($row))),
                new Action('delete', new Label('artifact_kit.trash.purge', self::D), $this->urls->generate(R::PURGE, ['scope' => $scope, 'id' => self::id($row)]), method: 'POST', csrfToken: $this->token('purge', self::id($row)), confirm: new Confirm(new Label('artifact_kit.trash.purge_confirm.title', self::D), new Label('artifact_kit.trash.purge_confirm.text', self::D), new Label('artifact_kit.trash.purge', self::D))),
            ],
            $this->pagination($page, R::TRASH, ['scope' => $scope]),
            new EmptyState(new Label('artifact_kit.trash.empty', self::D)),
            bundle: UiNames::TWIG_NAMESPACE,
        );
    }

    /**
     * The administrators' list: title, scope, state, block / unblock. The content is never opened.
     */
    public function admin(ArtifactPage $page): ListPage
    {
        $rows = array_map(static fn (ArtifactRecord $artifact): array => [
            'id'      => $artifact->publicId,
            'title'   => $artifact->title,
            'scope'   => $artifact->scopeKey,
            'kind'    => $artifact->kind->value,
            'blocked' => $artifact->isBlocked(),
            'state'   => new Label($artifact->isBlocked() ? 'artifact_kit.state.blocked' : ($artifact->isDeleted() ? 'artifact_kit.state.trashed' : 'artifact_kit.state.live'), self::D),
        ], $page->items);

        return new ListPage(
            new PageHeader(new Label('artifact_kit.admin.title', self::D), new Label('artifact_kit.admin.intro', self::D)),
            [new Column('title', new Label('artifact_kit.column.title', self::D), required: true, phone: 'primary'), new Column('scope', new Label('artifact_kit.column.scope', self::D)), new Column('kind', new Label('artifact_kit.column.kind', self::D)), new Column('state', new Label('artifact_kit.column.state', self::D))],
            $rows,
            null,
            fn (mixed $row): array => [self::field($row, 'blocked') === true
                ? new Action('enable', new Label('artifact_kit.admin.unblock', self::D), $this->urls->generate(R::UNBLOCK, ['id' => self::id($row)]), method: 'POST', csrfToken: $this->token('unblock', self::id($row)))
                : new Action('disable', new Label('artifact_kit.admin.block', self::D), $this->urls->generate(R::BLOCK, ['id' => self::id($row)]), method: 'POST', csrfToken: $this->token('block', self::id($row)), confirm: new Confirm(new Label('artifact_kit.admin.block_confirm.title', self::D), new Label('artifact_kit.admin.block_confirm.text', self::D), new Label('artifact_kit.admin.block', self::D))),
            ],
            $this->pagination($page, R::ADMIN, []),
            new EmptyState(new Label('artifact_kit.admin.empty', self::D)),
            bundle: UiNames::TWIG_NAMESPACE,
        );
    }

    /**
     * The viewer's header and the version rows (restore buttons need the current version as the base).
     *
     * @return array{header: PageHeader, versions: list<array{number: int, created: DateTimeImmutable, kind: string, current: bool, through_token: bool, href: string, restore: ?Action}>}
     */
    public function viewer(ArtifactView $view, string $scope): array
    {
        $artifact = $view->artifact;
        $id       = $artifact->publicId;
        $params   = ['scope' => $scope, 'id' => $id];
        $actions  = [new Action('download', new Label('artifact_kit.view.download', self::D), $this->urls->generate(R::DOWNLOAD, $params + ['number' => $view->selected->number]), attributes: ['data-turbo' => 'false'])];
        if ($view->may['edit'] ?? false) {
            $actions[] = new Action('create', new Label('artifact_kit.view.publish_version', self::D), $this->urls->generate(R::PUBLISH_VERSION, $params), attributes: ['data-turbo' => 'false']);
            $actions[] = Action::edit($this->urls->generate(R::RENAME, $params), new Label('artifact_kit.view.rename', self::D));
        }
        if ($view->may['delete'] ?? false) {
            $actions[] = new Action('delete', new Label('artifact_kit.view.trash', self::D), $this->urls->generate(R::TRASH_ONE, $params), method: 'POST', csrfToken: $this->token('trash', $id), confirm: new Confirm(new Label('artifact_kit.view.trash_confirm.title', self::D), new Label('artifact_kit.view.trash_confirm.text', self::D), new Label('artifact_kit.view.trash', self::D)));
        }
        $versions = [];
        foreach ($view->versions as $version) {
            $current    = $version->number === $artifact->currentVersion;
            $versions[] = [
                'number'        => $version->number,
                'created'       => $version->createdAt,
                'kind'          => $version->kind->value,
                'current'       => $current,
                'through_token' => $version->byToken(),
                'href'          => $this->urls->generate(R::VIEW, $params + ($current ? [] : ['version' => $version->number])),
                'restore'       => !$current && ($view->may['restore'] ?? false)
                    ? new Action('restore', new Label('artifact_kit.view.restore', self::D, ['%version%' => $version->number]), $this->urls->generate(R::RESTORE, $params + ['number' => $version->number, 'base' => $artifact->currentVersion]), method: 'POST', csrfToken: $this->token('restore', $id))
                    : null,
            ];
        }

        return [
            'header'   => new PageHeader($artifact->title, null, $actions, [], null, null, 'auto', null),
            'versions' => $versions,
        ];
    }

    /**
     * Days an artifact still stays in the trash.
     */
    public static function daysLeft(DateTimeImmutable $deletedAt, int $trashDays, DateTimeImmutable $now): int
    {
        return max(0, (int) ceil(($deletedAt->getTimestamp() + ($trashDays * 86400) - $now->getTimestamp()) / 86400));
    }

    /**
     * One list row.
     *
     * @return array{id: string, title: string, href: string, kind: string, version: int, updated: string, blocked: bool, state: Label}
     */
    private function row(ArtifactRecord $artifact, string $scope): array
    {
        return [
            'id'      => $artifact->publicId,
            'title'   => $artifact->title,
            'href'    => $this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $artifact->publicId]),
            'kind'    => $artifact->kind->value,
            'version' => $artifact->currentVersion,
            'updated' => $artifact->updatedAt->format('Y-m-d H:i'),
            'blocked' => $artifact->isBlocked(),
            'state'   => new Label($artifact->isBlocked() ? 'artifact_kit.state.blocked' : 'artifact_kit.state.live', self::D),
        ];
    }

    /**
     * A value of a row.
     */
    private static function field(mixed $row, string $key): mixed
    {
        return is_array($row) ? ($row[$key] ?? null) : null;
    }

    /**
     * The artifact id of a row.
     */
    private static function id(mixed $row): string
    {
        $id = self::field($row, 'id');

        return is_string($id) ? $id : '';
    }

    /**
     * The pager: previous and next only, never a total (it would count artifacts the person may not see).
     *
     * @param array<string, string> $params
     */
    private function pagination(ArtifactPage $page, string $route, array $params): ?Pagination
    {
        return $page->hasNext || $page->page > 1 ? new Pagination($page->page, $page->perPage, 0, $page->page + ($page->hasNext ? 1 : 0), $route, [], $params, totalKnown: false) : null;
    }

    /**
     * A CSRF token value.
     */
    private function token(string $action, string $artifactId): string
    {
        return $this->csrf->getToken(self::csrfId($action, $artifactId))->getValue();
    }
}
