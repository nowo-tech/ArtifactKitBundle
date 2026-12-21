<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Ticket;

use JsonException;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use SodiumException;

use function base64_decode;
use function array_is_list;
use function base64_encode;
use function bin2hex;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function preg_match;
use function random_bytes;
use function rtrim;
use function sodium_crypto_aead_xchacha20poly1305_ietf_decrypt;
use function sodium_crypto_aead_xchacha20poly1305_ietf_encrypt;
use function strlen;
use function strtr;
use function substr;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

/**
 * Makes and reads tickets (contract 4.1): **encrypted and authenticated** with XChaCha20-Poly1305, because the
 * artifact can read its own address. Token = base64url(format byte ‖ 24-byte nonce ‖ ciphertext); the format byte and
 * a fixed label are the associated data. Anything that does not decrypt and validate is null: the route answers the
 * same 404 for every failure. Stateless.
 */
final readonly class TicketCodec
{
    /** Associated data: binds a ticket to this kit and format. */
    private const LABEL = 'nowo-artifact-kit/ticket';

    /** Longest token accepted, in characters. */
    public const MAX_LENGTH = 2048;

    /**
     * @param TicketKeyring $keys the keys
     */
    public function __construct(private TicketKeyring $keys)
    {
    }

    /**
     * A new ticket of a random id, as a URL-safe token.
     *
     * @throws InvalidValueException when the payload cannot be encoded
     */
    public function issue(string $artifactId, int $version, string $scopeKey, ArtifactSubject $subject, ?string $viewContext, string $purpose, int $now): string
    {
        $payload = [Ticket::FORMAT, bin2hex(random_bytes(16)), $artifactId, $version, $scopeKey, $subject->kind, $subject->key, $viewContext, $purpose, $now];
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            throw new InvalidValueException('ticket');
        }
        $format = \chr(Ticket::FORMAT);
        $nonce  = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($json, self::LABEL . $format, $nonce, $this->keys->current());

        return rtrim(strtr(base64_encode($format . $nonce . $cipher), '+/', '-_'), '=');
    }

    /**
     * The ticket a token holds, or null when it is malformed, changed, of another key, format or purpose.
     */
    public function read(string $token): ?Ticket
    {
        if ($token === '' || strlen($token) > self::MAX_LENGTH || preg_match('/^[A-Za-z0-9_-]+$/D', $token) !== 1) {
            return null;
        }
        $raw = base64_decode(strtr($token, '-_', '+/'), true);
        if ($raw === false || strlen($raw) < 1 + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES + 16 || \ord($raw[0]) !== Ticket::FORMAT) {
            return null;
        }
        $nonce  = substr($raw, 1, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = substr($raw, 1 + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        foreach ($this->keys->all() as $key) {
            try {
                $json = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, self::LABEL . $raw[0], $nonce, $key);
            } catch (SodiumException) {
                $json = false;
            }
            if (is_string($json)) {
                return self::payload($json);
            }
        }

        return null;
    }

    /**
     * The ticket of a decrypted payload, or null.
     */
    private static function payload(string $json): ?Ticket
    {
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($data) || count($data) !== 10 || !array_is_list($data)) {
            return null;
        }
        [$format, $id, $artifact, $version, $scope, $kind, $key, $context, $purpose, $issued] = $data;
        if ($format !== Ticket::FORMAT || !is_string($id) || preg_match('/^[0-9a-f]{32}$/D', $id) !== 1 || !is_string($artifact) || !is_int($version)
            || !is_string($scope) || !is_string($kind) || !is_string($key) || ($context !== null && !is_string($context)) || !is_int($issued)
            || !in_array($purpose, [Ticket::PURPOSE_CONTENT, Ticket::PURPOSE_CHECK], true)) {
            return null;
        }
        try {
            $subject = new ArtifactSubject($kind, $key);
        } catch (InvalidValueException) {
            return null;
        }

        return new Ticket($id, $artifact, $version, $scope, $subject, $context, $purpose, $issued);
    }
}
