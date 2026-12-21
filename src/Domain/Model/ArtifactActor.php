<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Model;

use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;

use function in_array;
use function strlen;

/**
 * The actor of one call (contract 5.1): the subject, the channel, the token (0.2.0; never on the web) and the view
 * context (4.1) the host returned when the page was made. The view context is always null for `api` and `mcp`.
 */
final readonly class ArtifactActor
{
    /** Longest view context, in bytes (contract 4.1, rule 1). */
    public const MAX_VIEW_CONTEXT = 200;

    /**
     * @param string $channel one of {@see Channel::ALL}
     * @param string|null $tokenId the client token id (not secret); null on the web
     * @param string|null $viewContext opaque text of the host (at most 200 bytes), or null
     *
     * @throws InvalidValueException on an unknown channel, a view context that is too long, or a view context on the API or MCP
     */
    public function __construct(
        public ArtifactSubject $subject,
        public string $channel,
        public ?string $tokenId = null,
        public ?string $viewContext = null,
    ) {
        if (!Channel::isKnown($channel)) {
            throw new InvalidValueException('channel');
        }
        if ($viewContext !== null && (strlen($viewContext) > self::MAX_VIEW_CONTEXT || in_array($channel, [Channel::API, Channel::MCP], true))) {
            throw new InvalidValueException('view context');
        }
        if ($tokenId !== null && $channel === Channel::WEB) {
            throw new InvalidValueException('token id');
        }
    }

    /**
     * A person on the kit's pages.
     */
    public static function web(ArtifactSubject $subject, ?string $viewContext = null): self
    {
        return new self($subject, Channel::WEB, null, $viewContext);
    }

    /**
     * The same subject and view context, on another channel (the ticket is made with the `content` channel).
     */
    public function on(string $channel): self
    {
        return new self($this->subject, $channel, $this->tokenId, $this->viewContext);
    }
}
