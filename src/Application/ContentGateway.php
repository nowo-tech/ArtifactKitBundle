<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Application\Access\AccessGuard;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Application\Ticket\Ticket;
use Nowo\ArtifactKitBundle\Application\Ticket\TicketCodec;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactRecord;
use Nowo\ArtifactKitBundle\Domain\Artifact\ContentDelivery;
use Nowo\ArtifactKitBundle\Domain\Artifact\DownloadClaim;
use Nowo\ArtifactKitBundle\Domain\Artifact\VersionRecord;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactAction;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Model\Channel;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactMarkdownRendererInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactRepositoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ContentRateLimiterInterface;
use Nowo\ArtifactKitBundle\Domain\Port\DownloadGateInterface;
use Psr\Clock\ClockInterface;
use Throwable;

use function bin2hex;
use function random_bytes;
use function strlen;

/**
 * The decisions of the content route and the download route (contract 4.1, 4.6): read the ticket, check all of it, ask
 * the access policy again, take a place at the gate, open the stream. Every refusal of the ticket or the policy is the
 * same {@see ArtifactNotFoundException}; the limits are {@see DownloadRefusedException}. The caller sends the bytes and
 * frees the place ({@see self::finish()}). Stateless.
 */
final readonly class ContentGateway
{
    /** Loads a ticket may start in all (contract 4.1). */
    public const TICKET_STARTS = 3;

    /** The artifact name of the check page in `open_read`. */
    public const CHECK_ARTIFACT = '#check';

    /** The subject kind of the check page (no policy is asked for it). */
    public const CHECK_SUBJECT_KIND = 'check';

    /**
     * Dependencies.
     */
    public function __construct(
        private TicketCodec $tickets,
        private ArtifactRepositoryInterface $artifacts,
        private AccessGuard $access,
        private DownloadGateInterface $gate,
        private ContentRateLimiterInterface $rate,
        private ArtifactContentStoreInterface $store,
        private ArtifactKitSettingsProviderInterface $settings,
        private ClockInterface $clock,
        private ?ArtifactMarkdownRendererInterface $markdown = null,
    ) {
    }

    /**
     * The ticket address part for the viewer page (contract 4.1, rule 6): made only if the same call on the content
     * channel (actor, view context, action view) answers yes at this moment; else null (no frame).
     *
     * @throws StoreUnavailableException
     */
    public function issue(ArtifactActor $actor, ArtifactRecord $artifact, int $version): ?string
    {
        if (!$this->access->allows($actor->on(Channel::CONTENT), ArtifactAction::View, $artifact->target())) {
            return null;
        }

        return $this->tickets->issue($artifact->publicId, $version, $artifact->scopeKey, $actor->subject, $actor->viewContext, Ticket::PURPOSE_CONTENT, $this->clock->now()->getTimestamp());
    }

    /**
     * A ticket of the check page of `nowo:artifact-kit:check-isolation`: `max_bytes` of filler, no artifact, no data.
     * The subject is the command's own (`check`), so its loads count apart from every person.
     */
    public function issueCheck(): string
    {
        return $this->tickets->issue(self::CHECK_ARTIFACT, 0, self::CHECK_ARTIFACT, new ArtifactSubject(self::CHECK_SUBJECT_KIND, 'check-isolation'), null, Ticket::PURPOSE_CHECK, $this->clock->now()->getTimestamp());
    }

    /**
     * The ticket of a token if it may still start a load, else null (also used to find the artifact page of a
     * `document` load).
     */
    public function ticket(string $token): ?Ticket
    {
        $ticket = $this->tickets->read($token);
        if (!$ticket instanceof Ticket || !$ticket->startsAt($this->clock->now()->getTimestamp(), $this->settings->settings()->ticketSeconds)) {
            return null;
        }

        return $ticket;
    }

    /**
     * Opens a frame load of a ticket.
     *
     * @throws ArtifactNotFoundException
     * @throws DownloadRefusedException
     * @throws StoreUnavailableException
     */
    public function open(string $token): ContentDelivery
    {
        $ticket   = $this->ticket($token) ?? throw new ArtifactNotFoundException();
        $settings = $this->settings->settings();
        // A ticket with no loads left: a plain read, before the gate and the rate (contract 4.6).
        if ($this->gate->exhausted($ticket->id, self::TICKET_STARTS)) {
            throw new DownloadRefusedException(DownloadRefusedException::TICKET);
        }
        if (!$this->rate->consume($ticket->subject->kind, $ticket->subject->key, $settings->contentRequestsPerMinute)) {
            throw new DownloadRefusedException(DownloadRefusedException::RATE);
        }
        $now = $this->clock->now();
        if ($ticket->purpose === Ticket::PURPOSE_CHECK) {
            // @igor-ignore - DateTimeImmutable returns a new object; nothing shared is changed.
            $place = $this->gate->enter($this->claim($ticket->subject->kind, $ticket->subject->key, self::CHECK_ARTIFACT, $ticket->id, self::TICKET_STARTS, $now, $now->setTimestamp($ticket->endsAt($settings->ticketSeconds))));

            return new ContentDelivery(ArtifactKind::Html, false, null, null, $settings->maxBytes, $place, true);
        }
        try {
            $actor = new ArtifactActor($ticket->subject, Channel::CONTENT, null, $ticket->viewContext);
        } catch (InvalidValueException) {
            throw new ArtifactNotFoundException();
        }
        [$artifact, $version] = $this->target($ticket->scopeKey, $ticket->artifactId, $ticket->version);
        if (!$this->access->allows($actor, ArtifactAction::View, $artifact->target())) {
            throw new ArtifactNotFoundException();
        }
        // @igor-ignore - DateTimeImmutable returns a new object; nothing shared is changed.
        $place = $this->gate->enter($this->claim($ticket->subject->kind, $ticket->subject->key, $artifact->publicId, $ticket->id, self::TICKET_STARTS, $now, $now->setTimestamp($ticket->endsAt($settings->ticketSeconds))));

        return $this->deliver($artifact, $version, $place, $settings->scripts && $version->kind->canRunScripts());
    }

    /**
     * Opens a download (the session route "Download", contract 4.3 "Name"): the actor must view the artifact; one start
     * of its own at the gate.
     *
     * @throws ArtifactNotFoundException
     * @throws DownloadRefusedException
     * @throws StoreUnavailableException
     */
    public function download(ArtifactActor $actor, string $scopeKey, string $artifactId, int $number): ContentDelivery
    {
        [$artifact, $version] = $this->target($scopeKey, $artifactId, $number);
        $this->access->require($actor, ArtifactAction::View, $artifact);
        if (!$this->rate->consume($actor->subject->kind, $actor->subject->key, $this->settings->settings()->contentRequestsPerMinute)) {
            throw new DownloadRefusedException(DownloadRefusedException::RATE);
        }
        $now   = $this->clock->now();
        $place = $this->gate->enter($this->claim($actor->subject->kind, $actor->subject->key, $artifact->publicId, bin2hex(random_bytes(16)), 1, $now, $now));

        // A download is the raw bytes, never rendered.
        return $this->deliver($artifact, $version, $place, false, false);
    }

    /**
     * Frees the place of a delivery (in a `finally`), and closes its stream.
     */
    public function finish(ContentDelivery $delivery): void
    {
        try {
            $delivery->stream?->close();
        } finally {
            $this->gate->leave($delivery->place, $this->clock->now());
        }
    }

    /**
     * The live artifact of the scope and its version; else 404.
     *
     * @throws ArtifactNotFoundException
     *
     * @return array{0: ArtifactRecord, 1: VersionRecord}
     */
    private function target(string $scopeKey, string $artifactId, int $number): array
    {
        $artifact = $this->artifacts->find($artifactId);
        if (!$artifact instanceof ArtifactRecord || $artifact->publicId !== $artifactId || $artifact->scopeKey !== $scopeKey || $artifact->isDeleted() || $artifact->isBlocked()) {
            throw new ArtifactNotFoundException();
        }
        foreach ($this->artifacts->versions($artifact->id) as $version) {
            if ($version->number === $number) {
                return [$artifact, $version];
            }
        }

        throw new ArtifactNotFoundException();
    }

    /**
     * Opens the stream of a version (Markdown is rendered by the host, whole). On a failure the place is freed.
     *
     * @throws StoreUnavailableException
     */
    private function deliver(ArtifactRecord $artifact, VersionRecord $version, int $place, bool $scripts, bool $render = true): ContentDelivery
    {
        try {
            $stream = $this->store->open($version->contentReference, $artifact->scopeKey, $artifact->publicId);
            if ($stream->size() !== $version->bytes) {
                $stream->close();

                throw new StoreUnavailableException();
            }
            if ($render && $version->kind === ArtifactKind::Markdown) {
                $html = $this->render($stream, $version->bytes);

                return new ContentDelivery(ArtifactKind::Markdown, false, null, $html, strlen($html), $place);
            }

            return new ContentDelivery($version->kind, $scripts, $stream, null, $version->bytes, $place);
        } catch (Throwable $failure) {
            $this->gate->leave($place, $this->clock->now());

            throw $failure instanceof StoreUnavailableException ? $failure : new StoreUnavailableException($failure);
        }
    }

    /**
     * Reads a Markdown text whole (at most `max_bytes`) and renders it with the host's renderer.
     *
     * @throws StoreUnavailableException
     */
    private function render(ArtifactContentStream $stream, int $size): string
    {
        $renderer = $this->markdown ?? throw new StoreUnavailableException();
        $text     = '';
        try {
            while (strlen($text) <= $size && ($chunk = $stream->read(65536)) !== '') {
                $text .= $chunk;
            }
        } finally {
            $stream->close();
        }
        if (strlen($text) !== $size) {
            throw new StoreUnavailableException();
        }

        return $renderer->render($text);
    }

    /**
     * A claim with the limits in force.
     */
    private function claim(string $kind, string $key, string $artifact, string $ticketId, int $maxStarts, DateTimeImmutable $now, DateTimeImmutable $ticketEnd): DownloadClaim
    {
        $settings   = $this->settings->settings();
        $placeUntil = $now->modify('+' . $settings->placeSeconds() . ' seconds');

        return new DownloadClaim($kind, $key, $artifact, $ticketId, $maxStarts, $now, $placeUntil, $placeUntil > $ticketEnd ? $placeUntil : $ticketEnd, $settings->downloadsPerPerson, $settings->perArtifact(), $settings->downloadsTotal);
    }
}
