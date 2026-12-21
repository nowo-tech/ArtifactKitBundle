<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactMarkdownRendererInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactStorageLimitsInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactViewContextProviderInterface;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;

use function htmlspecialchars;

/**
 * The optional host ports: names, a store limit per scope, a Markdown renderer (no raw HTML) and the view context of
 * the session (set by the tests).
 */
final class HostDirectory implements ArtifactPersonDirectoryInterface, ArtifactStorageLimitsInterface, ArtifactMarkdownRendererInterface, ArtifactViewContextProviderInterface
{
    /** @var array<string, string> */
    public array $names = ['alice' => 'Alice Example', 'bob' => 'Bob Example'];

    /** @var array<string, int> scope => bytes left */
    public array $left = [];

    /** @var array<string, string> person => view context */
    public array $contexts = [];

    public function displayName(string $subjectKind, string $subjectKey): ?string
    {
        return $this->names[$subjectKey] ?? null;
    }

    public function mayStore(string $scopeKey, int $bytes): bool
    {
        return !isset($this->left[$scopeKey]) || $this->left[$scopeKey] >= $bytes;
    }

    public function render(string $markdown): string
    {
        return '<!DOCTYPE html><html><body><pre>' . htmlspecialchars($markdown) . '</pre></body></html>';
    }

    public function viewContext(ArtifactSubject $subject, string $scopeKey): ?string
    {
        return $this->contexts[$subject->key] ?? null;
    }

    public function reset(): void
    {
        $this->names    = ['alice' => 'Alice Example', 'bob' => 'Bob Example'];
        $this->left     = [];
        $this->contexts = [];
    }
}
