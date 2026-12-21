<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Unit;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettings;
use Nowo\ArtifactKitBundle\Application\Ticket\Ticket;
use Nowo\ArtifactKitBundle\Application\Ticket\TicketCodec;
use Nowo\ArtifactKitBundle\Application\Ticket\TicketKeyring;
use Nowo\ArtifactKitBundle\Domain\Artifact\ExportedVersion;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Model\Channel;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity\Artifact;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity\ArtifactGate;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity\ArtifactOpenRead;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity\ArtifactVersion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function base64_encode;
use function chr;
use function random_bytes;
use function rtrim;
use function sodium_crypto_aead_xchacha20poly1305_ietf_encrypt;
use function str_repeat;
use function strtr;

use const SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

/**
 * Contract 4.1 (the ticket) and the value objects: every refusal of a bad value.
 */
final class ModelAndTicketTest extends TestCase
{
    #[Test]
    public function aTicketRoundTripsAndRotatesKeys(): void
    {
        $old    = base64_encode(random_bytes(32));
        $new    = base64_encode(random_bytes(32));
        $token  = (new TicketCodec(new TicketKeyring($old)))->issue('a1', 2, 's-1', ArtifactSubject::person('bob'), 'grant:1', Ticket::PURPOSE_CONTENT, 1000);
        $ticket = (new TicketCodec(new TicketKeyring($new, $old)))->read($token);
        self::assertNotNull($ticket);
        self::assertSame(['a1', 2, 's-1', 'bob', 'grant:1', 'content'], [$ticket->artifactId, $ticket->version, $ticket->scopeKey, $ticket->subject->key, $ticket->viewContext, $ticket->purpose]);
        self::assertTrue($ticket->startsAt(1000, 60));
        self::assertFalse($ticket->startsAt(1066, 60));
        self::assertFalse($ticket->startsAt(994, 60));
        self::assertSame(1065, $ticket->endsAt(60));
        self::assertNull((new TicketCodec(new TicketKeyring($new)))->read($token), 'another key');
        self::assertCount(1, (new TicketKeyring($new, ''))->all());
    }

    #[Test]
    public function badTicketsAreNothing(): void
    {
        $key   = base64_encode(random_bytes(32));
        $codec = new TicketCodec(new TicketKeyring($key));
        foreach (['', str_repeat('A', 2049), 'a+b', 'AAAA', 'Ag' . str_repeat('A', 60)] as $token) {
            self::assertNull($codec->read($token), $token);
        }
        foreach (['not json', '{"a":1}', '[2,"' . str_repeat('a', 32) . '","a",1,"s","person","k",null,"content",1]', '[1,"' . str_repeat('a', 32) . '","a",1,"s","","k",null,"content",1]', '[1,"' . str_repeat('a', 32) . '","a",1,"s","person","k",null,"other",1]'] as $json) {
            self::assertNull($codec->read(self::seal($key, $json)), $json);
        }
        self::assertNotNull($codec->read(self::seal($key, '[1,"' . str_repeat('a', 32) . '","a",1,"s","person","k",null,"check",1]')));
        $this->expectException(InvalidValueException::class);
        $codec->issue('a', 1, "\xff", ArtifactSubject::person('k'), null, Ticket::PURPOSE_CONTENT, 1);
    }

    #[Test]
    public function badKeysSettingsAndValuesAreRefused(): void
    {
        $bad = [
            static fn (): TicketKeyring => new TicketKeyring('short'),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(maxBytes: 0),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(ticketSeconds: 5),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(trashDays: 0),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(contentBaseUrl: 'http://x.test'),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(appOrigin: 'ftp://x'),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(contentBaseUrl: 'https://c.test'),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(contentBaseUrl: 'https://app.test', appOrigin: 'https://app.test'),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(contentBaseUrl: 'https://app.test:8443', appOrigin: 'https://app.test'),
            static fn (): ArtifactKitSettings => new ArtifactKitSettings(contentBaseUrl: 'https://app.test.', appOrigin: 'http://app.test:8080'),
            static fn (): ArtifactSubject => new ArtifactSubject('Person!', 'k'),
            static fn (): ArtifactSubject => new ArtifactSubject('person', ''),
            static fn (): ArtifactActor => new ArtifactActor(ArtifactSubject::person('k'), 'fax'),
            static fn (): ArtifactActor => new ArtifactActor(ArtifactSubject::person('k'), Channel::WEB, null, str_repeat('c', 300)),
            static fn (): ArtifactActor => new ArtifactActor(ArtifactSubject::person('k'), Channel::WEB, 'tok'),
            static fn (): ArtifactContentSource => new ArtifactContentSource('http://x/y', 1),
        ];
        foreach ($bad as $i => $make) {
            try {
                $make();
                self::fail('refused expected: ' . $i);
            } catch (InvalidValueException) {
                self::addToAssertionCount(1);
            }
        }
        $settings = new ArtifactKitSettings(contentBaseUrl: 'https://c.test', downloadsTotal: 1, appOrigin: 'https://app.test');
        self::assertSame('https://c.test', $settings->contentOrigin());
        self::assertSame('https://c.test', (new ArtifactKitSettings(contentBaseUrl: 'https://c.test:443', appOrigin: 'https://app.test'))->contentOrigin());
        self::assertSame('https://c.test:8443', (new ArtifactKitSettings(contentBaseUrl: 'https://c.test:8443', appOrigin: 'https://app.test'))->contentOrigin());
        self::assertNull((new ArtifactKitSettings())->contentOrigin());
        self::assertSame([1, 90], [$settings->perArtifact(), $settings->placeSeconds()]);
        self::assertTrue(ArtifactSubject::person('a')->equals(new ArtifactSubject('person', 'a')));
        self::assertFalse(ArtifactSubject::person('a')->equals(ArtifactSubject::person('b')));
        self::assertSame(Channel::CONTENT, ArtifactActor::web(ArtifactSubject::person('a'))->on(Channel::CONTENT)->channel);
    }

    #[Test]
    public function theReadOnlyEntitiesAndRecordsHoldTheirValues(): void
    {
        $now      = new DateTimeImmutable('2026-12-21');
        $artifact = new Artifact(1, 'p', 's', 't', 'html', 1, 'a', $now, $now, null, null, null, null);
        $version  = new ArtifactVersion(2, $artifact, 1, 'html', 'r', 3, str_repeat('0', 64), 'a', 'web', null, null, null, $now, null);
        $gate     = new ArtifactGate(1, 0);
        $read     = new ArtifactOpenRead(3, 'person', 'a', 'p', 't', 1, null, $now);
        $export   = new ExportedVersion('p', 't', 1, ArtifactKind::Html, $now, 'x');
        self::assertSame([1, 2, 1, 3, 'x'], [$artifact->id, $version->id, $gate->id, $read->id, $export->bytes]);
    }

    /**
     * A ticket of any payload with the key (what an attacker with the key, or a bug, could make).
     */
    private static function seal(string $key, string $json): string
    {
        $nonce  = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($json, 'nowo-artifact-kit/ticket' . chr(1), $nonce, (string) base64_decode($key, true));

        return rtrim(strtr(base64_encode(chr(1) . $nonce . $cipher), '+/', '-_'), '=');
    }
}
