<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Model;

use function in_array;

/**
 * The channel an actor uses (contract 5.1): the web pages, the client API and MCP (0.2.0), and the isolated content
 * route. Only `web` and `content` exist in 0.1.0.
 */
final class Channel
{
    /** The kit's pages, with the person's session. */
    public const WEB = 'web';

    /** The client API (0.2.0). */
    public const API = 'api';

    /** The MCP tools (0.2.0). */
    public const MCP = 'mcp';

    /** The content route: no session, the ticket names the person. */
    public const CONTENT = 'content';

    /** Every channel. */
    public const ALL = [self::WEB, self::API, self::MCP, self::CONTENT];

    /**
     * Whether `$channel` is one of {@see self::ALL}.
     */
    public static function isKnown(string $channel): bool
    {
        return in_array($channel, self::ALL, true);
    }
}
