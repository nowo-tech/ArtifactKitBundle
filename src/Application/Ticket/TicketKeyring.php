<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Ticket;

use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use SensitiveParameter;

use function base64_decode;
use function strlen;

use const SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES;

/**
 * The ticket keys (contract 4.1): a secret of their own, from the environment only (`ARTIFACT_KIT_TICKET_KEY`, and
 * `ARTIFACT_KIT_TICKET_KEY_PREVIOUS` during a rotation), each 32 bytes in base64. Tickets are made with the current
 * key and read with either. Generate one with `nowo:artifact-kit:generate-key`. The keys never appear in a log or an
 * exception message.
 */
final readonly class TicketKeyring
{
    /** @var list<string> raw keys, current first */
    private array $keys;

    /**
     * @param string $current base64 of 32 bytes
     * @param string|null $previous base64 of 32 bytes, or empty / null
     *
     * @throws InvalidValueException when a key is not 32 bytes of base64
     */
    public function __construct(#[SensitiveParameter] string $current, #[SensitiveParameter] ?string $previous = null)
    {
        $keys = [self::decode($current)];
        if ($previous !== null && $previous !== '') {
            $keys[] = self::decode($previous);
        }
        $this->keys = $keys;
    }

    /**
     * The key tickets are made with.
     */
    public function current(): string
    {
        return $this->keys[0];
    }

    /**
     * Every key tickets are read with, current first.
     *
     * @return list<string>
     */
    public function all(): array
    {
        return $this->keys;
    }

    /**
     * Raw bytes of a base64 key.
     *
     * @throws InvalidValueException
     */
    private static function decode(#[SensitiveParameter] string $key): string
    {
        $raw = base64_decode($key, true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new InvalidValueException('ticket key');
        }

        return $raw;
    }
}
