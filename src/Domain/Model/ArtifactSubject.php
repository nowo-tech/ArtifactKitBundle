<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Model;

use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;

use function preg_match;
use function strlen;

/**
 * Who the call is about (contract 5.1): a kind (`person`; 0.4.0 adds `link`) and the host's stable key of that
 * subject. A policy answers `false` for a kind it does not know.
 */
final readonly class ArtifactSubject
{
    /** The only kind in 0.1.0. */
    public const PERSON = 'person';

    /** Longest key, in bytes. */
    public const MAX_KEY = 190;

    /**
     * @param string $kind `[a-z][a-z0-9_]{0,15}`
     * @param string $key 1–190 bytes of valid UTF-8 without control characters (compared byte for byte)
     *
     * @throws InvalidValueException on a malformed kind or key
     */
    public function __construct(public string $kind, public string $key)
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,15}$/D', $kind) !== 1) {
            throw new InvalidValueException('subject kind');
        }
        if (!self::isKey($key)) {
            throw new InvalidValueException('subject key');
        }
    }

    /**
     * A person subject.
     *
     * @throws InvalidValueException on a malformed key
     */
    public static function person(string $key): self
    {
        return new self(self::PERSON, $key);
    }

    /**
     * Whether `$key` is a usable key: 1–190 bytes, valid UTF-8, no control characters.
     */
    public static function isKey(string $key): bool
    {
        return $key !== '' && strlen($key) <= self::MAX_KEY && preg_match('/^[^\p{Cc}]+$/Du', $key) === 1;
    }

    /**
     * Whether two subjects are the same, byte for byte.
     */
    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->key === $other->key;
    }
}
