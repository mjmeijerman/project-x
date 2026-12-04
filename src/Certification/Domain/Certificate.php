<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain;

use Vakproef\Certification\Domain\Event\CertificateIssued;
use Vakproef\Certification\Domain\Event\CertificateRevoked;
use Vakproef\Certification\Domain\Exception\CertificateAlreadyRevoked;
use Vakproef\Certification\Domain\Exception\CertificateIssuedBeforeCompletion;
use Vakproef\Certification\Domain\Exception\InvalidCertificateHolder;
use Vakproef\Certification\Domain\Exception\InvalidRevocationReason;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * One certificate for one learner and one course.
 *
 * This context has never heard of Enrollment or Catalog: the names it prints arrived
 * in the fact event that caused it, and they are stored as a snapshot. Renaming a
 * course or a person afterwards changes nothing here - a certificate states what was
 * true the day it was issued.
 *
 * Revoking keeps the row and keeps its reference, unchanged: an employer's copy has to
 * keep resolving to a page that says "ingetrokken", and the difference between "never
 * issued" and "withdrawn" stays visible to a third party.
 */
final class Certificate
{
    /** @var list<DomainEvent> */
    private array $events = [];

    private function __construct(
        private readonly Id $id,
        private readonly CertificateReference $reference,
        private readonly Id $learnerId,
        private readonly string $learnerName,
        private readonly Id $courseId,
        private readonly ?string $courseTitle,
        private readonly \DateTimeImmutable $issuedAt,
        private ?\DateTimeImmutable $revokedAt,
        private ?string $revokeReason,
    ) {}

    /**
     * @param  \DateTimeImmutable  $completedAt  when the enrollment that causes this certificate finished
     */
    public static function issue(
        Id $id,
        CertificateReference $reference,
        Id $learnerId,
        string $learnerName,
        Id $courseId,
        ?string $courseTitle,
        \DateTimeImmutable $issuedAt,
        \DateTimeImmutable $completedAt,
    ): self {
        $learnerName = trim($learnerName);

        if ($learnerName === '') {
            throw InvalidCertificateHolder::becauseEmpty();
        }

        if (mb_strlen($learnerName) > 120) {
            throw InvalidCertificateHolder::becauseTooLong(120);
        }

        // Issued for something that had not happened yet is a certificate no third
        // party should trust; it is refused rather than back-dated.
        if ($issuedAt < $completedAt) {
            throw CertificateIssuedBeforeCompletion::between($issuedAt, $completedAt);
        }

        $title = $courseTitle === null ? null : trim($courseTitle);

        $certificate = new self(
            $id,
            $reference,
            $learnerId,
            $learnerName,
            $courseId,
            $title === '' ? null : $title,
            $issuedAt,
            null,
            null,
        );

        $certificate->record(new CertificateIssued(
            Id::generate(),
            $issuedAt,
            $id,
            $reference->toString(),
            $learnerId,
            $courseId,
        ));

        return $certificate;
    }

    /**
     * Rebuilds a certificate from storage; it records nothing, because nothing happened.
     */
    public static function reconstitute(
        Id $id,
        CertificateReference $reference,
        Id $learnerId,
        string $learnerName,
        Id $courseId,
        ?string $courseTitle,
        \DateTimeImmutable $issuedAt,
        ?\DateTimeImmutable $revokedAt,
        ?string $revokeReason,
    ): self {
        return new self($id, $reference, $learnerId, $learnerName, $courseId, $courseTitle, $issuedAt, $revokedAt, $revokeReason);
    }

    public function revoke(\DateTimeImmutable $revokedAt, string $reason): void
    {
        if (! $this->canBeRevoked()) {
            throw CertificateAlreadyRevoked::for($this->reference);
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw InvalidRevocationReason::becauseEmpty();
        }

        if (mb_strlen($reason) > 255) {
            throw InvalidRevocationReason::becauseTooLong(255);
        }

        $this->revokedAt = $revokedAt;
        $this->revokeReason = $reason;

        $this->record(new CertificateRevoked(
            Id::generate(),
            $revokedAt,
            $this->id,
            $this->reference->toString(),
            $reason,
        ));
    }

    /**
     * The rule as a question, so the panel asks before it offers the action instead of
     * learning the answer from an exception.
     */
    public function canBeRevoked(): bool
    {
        return $this->revokedAt === null;
    }

    public function id(): Id
    {
        return $this->id;
    }

    /**
     * The reference, printed on the certificate and used as its public URL. Drawn once
     * and never rewritten, whoever reads it afterwards.
     */
    public function reference(): CertificateReference
    {
        return $this->reference;
    }

    public function learnerId(): Id
    {
        return $this->learnerId;
    }

    public function learnerName(): string
    {
        return $this->learnerName;
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function courseTitle(): ?string
    {
        return $this->courseTitle;
    }

    public function issuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function revokeReason(): ?string
    {
        return $this->revokeReason;
    }

    public function isRevoked(): bool
    {
        return $this->revokedAt !== null;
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

    private function record(DomainEvent $event): void
    {
        $this->events[] = $event;
    }
}
