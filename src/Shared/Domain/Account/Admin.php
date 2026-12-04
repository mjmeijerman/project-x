<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Account;

use Vakproef\Shared\Domain\Event\AdminAccessRevoked;
use Vakproef\Shared\Domain\Event\AdminDeleted;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Exception\RemovalConfirmationMismatch;
use Vakproef\Shared\Domain\Exception\SelfRemovalRefused;
use Vakproef\Shared\Domain\Id;

/**
 * An admin account, and the two ways it can stop being one.
 *
 * Until now an admin was a row and nothing else: it was created by an operator, it could
 * not be removed, and the only rule that needed a decision (the last admin) was a rule
 * nobody had to make. Removing accounts puts the decisions here, where a unit test can
 * hold them without a panel, a session or a database.
 *
 * Revoking sets the moment access ended and forgets the remember-me token, so a browser
 * that was signed in cannot come back through a cookie. Deleting does that and then
 * replaces the person: the name becomes the placeholder the caller hands in, the address
 * becomes one nobody owns, and the password becomes a hash of something thrown away.
 *
 * It records fact events and never dispatches them; the row and the facts land in one
 * transaction, which is the caller's job.
 */
final class Admin
{
    /** @var list<DomainEvent> */
    private array $events = [];

    private function __construct(
        private readonly string $id,
        private string $name,
        private string $email,
        private ?string $passwordHash,
        private ?string $rememberToken,
        private ?\DateTimeImmutable $revokedAt,
        private ?\DateTimeImmutable $deletedAt,
    ) {}

    public static function reconstitute(
        string $id,
        string $name,
        string $email,
        ?string $passwordHash,
        ?string $rememberToken,
        ?\DateTimeImmutable $revokedAt,
        ?\DateTimeImmutable $deletedAt,
    ): self {
        return new self($id, $name, $email, $passwordHash, $rememberToken, $revokedAt, $deletedAt);
    }

    /**
     * The address a deleted account keeps: nobody can be invited to it, nobody can type
     * it into a sign-in form, and it is unique per account so two tombstones never clash
     * on the unique index.
     */
    public static function tombstoneEmail(string $id): string
    {
        return sprintf('verwijderd-%s@verwijderd.invalid', $id);
    }

    public function assertCanBeRemovedBy(string $actorId): void
    {
        if ($actorId === $this->id) {
            throw SelfRemovalRefused::becauseItIsYou();
        }
    }

    public function assertConfirmationMatches(string $typedEmail): void
    {
        if (! hash_equals($this->email, mb_strtolower(trim($typedEmail)))) {
            throw RemovalConfirmationMismatch::becauseTheAddressDoesNotMatch();
        }
    }

    /**
     * Idempotent: asking twice for the same account is one fact, not two.
     */
    public function revoke(\DateTimeImmutable $at): void
    {
        if ($this->revokedAt !== null) {
            return;
        }

        $this->revokedAt = $at;
        $this->rememberToken = null;

        $this->events[] = new AdminAccessRevoked(Id::generate(), $at, $this->id, $this->name, $this->email);
    }

    /**
     * Revocation plus the person: what the number, the history and the records that name
     * this account keep is an id and a placeholder, never a name.
     */
    public function deletePerson(string $placeholderName, string $disabledPasswordHash, \DateTimeImmutable $at): void
    {
        if ($this->deletedAt !== null) {
            return;
        }

        $this->revokedAt ??= $at;
        $this->deletedAt = $at;
        $this->name = $placeholderName;
        $this->email = self::tombstoneEmail($this->id);
        $this->passwordHash = $disabledPasswordHash;
        $this->rememberToken = null;

        $this->events[] = new AdminDeleted(Id::generate(), $at, $this->id);
    }

    public function isActive(): bool
    {
        return $this->revokedAt === null && $this->deletedAt === null;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function passwordHash(): ?string
    {
        return $this->passwordHash;
    }

    public function rememberToken(): ?string
    {
        return $this->rememberToken;
    }

    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function deletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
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
}
