<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Exception\RemovalConfirmationMismatch;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\InvitationAccepted;
use Vakproef\Trainee\Domain\Event\InvitationReissued;
use Vakproef\Trainee\Domain\Event\SeatGranted;
use Vakproef\Trainee\Domain\Event\TraineeAccessRevoked;
use Vakproef\Trainee\Domain\Event\TraineeDeleted;
use Vakproef\Trainee\Domain\Event\TraineeInvited;
use Vakproef\Trainee\Domain\Event\TraineePasswordReset;
use Vakproef\Trainee\Domain\Exception\InvalidTraineeName;
use Vakproef\Trainee\Domain\Exception\InvitationAlreadyUsed;
use Vakproef\Trainee\Domain\Exception\InvitationExpired;
use Vakproef\Trainee\Domain\Exception\InvitationNotFound;
use Vakproef\Trainee\Domain\Exception\TraineeAlreadyActive;

/**
 * A trainee's account: who they are, whether they may sign in, and the invitation that
 * is currently outstanding for them.
 *
 * The account and its invitation are one aggregate on purpose. "Invited", "the token
 * works" and "the account is active" are three answers about the same row, and a
 * separate invitation table would let them disagree - an active account with a usable
 * token is exactly the hole a single table cannot have.
 *
 * It records fact events and never dispatches them: persistence and publication stay
 * the caller's job.
 */
final class Trainee
{
    /**
     * How long an invitation link works: 48 hours.
     *
     * Long enough for a mail that arrives on a Friday evening to be answered on Sunday,
     * short enough that a forwarded link stops working within the week. There is no
     * setting: an instance that wants another window changes this number and its test.
     */
    public const INVITATION_LIFETIME_HOURS = 48;

    /** @var list<DomainEvent> */
    private array $events = [];

    private function __construct(
        private readonly Id $id,
        private Email $email,
        private string $name,
        private ?string $passwordHash,
        private TraineeStatus $status,
        private ?string $invitationTokenHash,
        private ?\DateTimeImmutable $invitationExpiresAt,
        private ?\DateTimeImmutable $invitedAt,
        private ?\DateTimeImmutable $activatedAt,
        private readonly ?Id $courseId,
        private readonly ?Id $enrollmentId,
        private ?\DateTimeImmutable $revokedAt = null,
        private ?\DateTimeImmutable $deletedAt = null,
    ) {}

    /**
     * The seat is reserved before the person has a password: `$enrollmentId` and
     * `$courseId` are what Enrollment needs to enrol them from the fact event.
     */
    public static function invite(
        Id $id,
        string $name,
        Email $email,
        ?Id $courseId,
        ?Id $enrollmentId,
        InvitationToken $token,
        \DateTimeImmutable $invitedAt,
    ): self {
        $trainee = new self(
            $id,
            $email,
            self::validName($name),
            null,
            TraineeStatus::Invited,
            $token->hash(),
            self::expiryFrom($invitedAt),
            $invitedAt,
            null,
            $courseId,
            $enrollmentId,
        );

        $trainee->record(new TraineeInvited(
            Id::generate(),
            $invitedAt,
            $id,
            $trainee->name,
            $email->toString(),
            $trainee->invitationExpiresAt ?? self::expiryFrom($invitedAt),
            $courseId,
            $enrollmentId,
        ));

        return $trainee;
    }

    public static function reconstitute(
        Id $id,
        Email $email,
        string $name,
        ?string $passwordHash,
        TraineeStatus $status,
        ?string $invitationTokenHash,
        ?\DateTimeImmutable $invitationExpiresAt,
        ?\DateTimeImmutable $invitedAt,
        ?\DateTimeImmutable $activatedAt,
        ?Id $courseId,
        ?Id $enrollmentId,
        ?\DateTimeImmutable $revokedAt = null,
        ?\DateTimeImmutable $deletedAt = null,
    ): self {
        return new self($id, $email, $name, $passwordHash, $status, $invitationTokenHash, $invitationExpiresAt, $invitedAt, $activatedAt, $courseId, $enrollmentId, $revokedAt, $deletedAt);
    }

    /**
     * The address a deleted account keeps: nobody owns it, nobody can be invited to it,
     * and it is unique per account so two tombstones cannot collide.
     */
    public static function tombstoneEmail(Id $id): string
    {
        return sprintf('verwijderd-%s@verwijderd.invalid', $id->toString());
    }

    /**
     * Mails a new link; the previous token stops working because there is exactly one
     * token hash per account and this replaces it.
     */
    public function reissue(InvitationToken $token, \DateTimeImmutable $at): void
    {
        if ($this->status->isActive()) {
            throw TraineeAlreadyActive::for($this->email);
        }

        $this->invitationTokenHash = $token->hash();
        $this->invitationExpiresAt = self::expiryFrom($at);

        $this->record(new InvitationReissued(Id::generate(), $at, $this->id, $this->email->toString(), $this->invitationExpiresAt));
    }

    /**
     * A forgotten password, replaced through a link that was verified elsewhere.
     *
     * The token never reaches the aggregate: the caller proved the link, so all that is
     * left is the hash. A signed-in session is left alone - this is not a revoke.
     */
    public function resetPassword(string $passwordHash, \DateTimeImmutable $at): void
    {
        if (trim($passwordHash) === '') {
            throw new \InvalidArgumentException('A password hash is required.');
        }

        $this->passwordHash = $passwordHash;

        $this->record(new TraineePasswordReset(Id::generate(), $at, $this->id));
    }

    /**
     * The one way an account becomes usable. Single-use: an account that is already
     * active refuses every token, including its own.
     */
    public function accept(InvitationToken $token, string $passwordHash, \DateTimeImmutable $at): void
    {
        if ($this->status->isActive()) {
            throw InvitationAlreadyUsed::for($this->email);
        }

        if ($this->invitationTokenHash === null || ! hash_equals($this->invitationTokenHash, $token->hash())) {
            throw InvitationNotFound::forToken($token->hash());
        }

        if ($this->isExpiredAt($at)) {
            throw InvitationExpired::for($this->email);
        }

        if (trim($passwordHash) === '') {
            throw new \InvalidArgumentException('An accepted invitation needs a password hash.');
        }

        $this->passwordHash = $passwordHash;
        $this->status = TraineeStatus::Active;
        $this->activatedAt = $at;

        $this->record(new InvitationAccepted(Id::generate(), $at, $this->id, $this->email->toString()));
    }

    /**
     * A seat for somebody who already signs in on this instance.
     *
     * The panel invited their address, and that address already has a password - it is the
     * same person behind the admin door. So there is nothing to invite them *to*: no token,
     * no password, no second factor, and no mail that asks them to set up a second time. The
     * row is active the moment it exists, and the fact it records is the seat, not an
     * invitation: Enrollment already knows what a granted seat means, and it enrols nobody
     * twice because the command reserved the enrollment id before this row was written.
     */
    public static function attachSeat(
        Id $id,
        string $name,
        Email $email,
        Id $courseId,
        Id $enrollmentId,
        \DateTimeImmutable $at,
    ): self {
        $trainee = new self(
            $id,
            $email,
            self::validName($name),
            null,
            TraineeStatus::Active,
            null,
            null,
            $at,
            $at,
            $courseId,
            $enrollmentId,
        );

        $trainee->record(new SeatGranted(Id::generate(), $at, $id, $trainee->name, $courseId, $enrollmentId));

        return $trainee;
    }

    /**
     * A second course for somebody who is already signed up.
     *
     * No token, no password, no invitation: they have all three. The row keeps the
     * seat it was created with, because "the seat this account was invited for" is
     * history; the courses a learner sees come from Enrollment's projection, which is
     * where this fact lands.
     */
    public function handSeat(Id $courseId, Id $enrollmentId, \DateTimeImmutable $at): void
    {
        if (! $this->status->isActive()) {
            throw TraineeAlreadyActive::for($this->email);
        }

        $this->record(new SeatGranted(Id::generate(), $at, $this->id, $this->name, $courseId, $enrollmentId));
    }

    /**
     * Takes the account's ability away and leaves everything else alone.
     *
     * The outstanding invitation dies here: an unused link is a way in, and the whole
     * point of revoking is that there is none. The password stays, because a restore
     * should not mean a new invitation round - and because nothing can use it while the
     * sign-in refuses (the account provider and the app's own check both ask this
     * aggregate's two moments).
     *
     * Idempotent: asking twice is one fact.
     */
    public function revokeAccess(\DateTimeImmutable $at): void
    {
        if ($this->revokedAt !== null) {
            return;
        }

        $this->revokedAt = $at;
        $this->invitationTokenHash = null;
        $this->invitationExpiresAt = null;

        $this->events[] = new TraineeAccessRevoked(Id::generate(), $at, $this->id, $this->name, $this->email->toString());
    }

    /**
     * Revocation plus the person: what the seats and the certificates keep naming is an
     * id and a placeholder, never a name or an address.
     */
    public function deletePerson(string $placeholderName, \DateTimeImmutable $at): void
    {
        if ($this->deletedAt !== null) {
            return;
        }

        $this->revokedAt ??= $at;
        $this->deletedAt = $at;
        $this->name = $placeholderName;
        $this->email = Email::fromString(self::tombstoneEmail($this->id));
        $this->passwordHash = null;
        $this->invitationTokenHash = null;
        $this->invitationExpiresAt = null;

        $this->events[] = new TraineeDeleted(Id::generate(), $at, $this->id);
    }

    /**
     * A delete is confirmed by typing the account's address, and this is not it.
     */
    public function assertConfirmationMatches(string $typedEmail): void
    {
        if (! hash_equals($this->email->toString(), mb_strtolower(trim($typedEmail)))) {
            throw RemovalConfirmationMismatch::becauseTheAddressDoesNotMatch();
        }
    }

    /**
     * Whether this account can still open the shell: not revoked, not deleted.
     */
    public function maySignIn(): bool
    {
        return $this->revokedAt === null && $this->deletedAt === null;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function deletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isExpiredAt(\DateTimeImmutable $at): bool
    {
        return $this->invitationExpiresAt === null || $this->invitationExpiresAt <= $at;
    }

    public function id(): Id
    {
        return $this->id;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function status(): TraineeStatus
    {
        return $this->status;
    }

    public function passwordHash(): ?string
    {
        return $this->passwordHash;
    }

    public function invitationTokenHash(): ?string
    {
        return $this->invitationTokenHash;
    }

    public function invitationExpiresAt(): ?\DateTimeImmutable
    {
        return $this->invitationExpiresAt;
    }

    public function invitedAt(): ?\DateTimeImmutable
    {
        return $this->invitedAt;
    }

    public function activatedAt(): ?\DateTimeImmutable
    {
        return $this->activatedAt;
    }

    public function courseId(): ?Id
    {
        return $this->courseId;
    }

    public function enrollmentId(): ?Id
    {
        return $this->enrollmentId;
    }

    /**
     * Hands the recorded fact events to the caller, and forgets them.
     *
     * @return list<DomainEvent>
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    private static function expiryFrom(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->add(new \DateInterval(sprintf('PT%dH', self::INVITATION_LIFETIME_HOURS)));
    }

    private static function validName(string $name): string
    {
        $trimmed = trim($name);

        if (mb_strlen($trimmed) < 2) {
            throw InvalidTraineeName::becauseItIsTooShort($name);
        }

        if (mb_strlen($trimmed) > 120) {
            throw InvalidTraineeName::becauseItIsTooLong($name);
        }

        return $trimmed;
    }

    private function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }
}
