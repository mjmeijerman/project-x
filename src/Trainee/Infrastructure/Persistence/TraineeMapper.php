<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Account\IdentityRecord;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeStatus;

/**
 * Trainee <-> row. The only place that knows what the columns look like.
 *
 * Two rows for one person now: the role (this context's table) and the identity (the
 * password hash and the second factor, shared with the panel's row when somebody holds
 * both roles). The mapper writes the role's columns and reads the hash from the identity,
 * so the aggregate keeps the shape the domain has always had - a trainee with an address
 * and a hash - without a second copy of the hash in this schema.
 */
final readonly class TraineeMapper
{
    /**
     * The role's own columns. The password and the second factor are not among them: they
     * live on the identity this row points at, and `EloquentTraineeRepository` writes them
     * there.
     *
     * @return array<string, mixed>
     */
    public function toAttributes(Trainee $trainee): array
    {
        return [
            'id' => $trainee->id()->toString(),
            'name' => $trainee->name(),
            'email' => $trainee->email()->toString(),
            'status' => $trainee->status()->value,
            'invitation_token_hash' => $trainee->invitationTokenHash(),
            'invitation_expires_at' => $trainee->invitationExpiresAt()?->format('Y-m-d H:i:s'),
            'invited_at' => $trainee->invitedAt()?->format('Y-m-d H:i:s'),
            'activated_at' => $trainee->activatedAt()?->format('Y-m-d H:i:s'),
            'course_id' => $trainee->courseId()?->toString(),
            'enrollment_id' => $trainee->enrollmentId()?->toString(),
            'revoked_at' => $trainee->revokedAt()?->format('Y-m-d H:i:s'),
            'deleted_at' => $trainee->deletedAt()?->format('Y-m-d H:i:s'),
        ];
    }

    public function toDomain(TraineeRecord $record, ?IdentityRecord $identity): Trainee
    {
        $hash = $identity === null || $identity->password === null || $identity->password === ''
            ? null
            : (string) $identity->password;

        return Trainee::reconstitute(
            Id::fromString($record->id),
            Email::fromString((string) $record->email),
            $record->name,
            $hash,
            TraineeStatus::from($record->status),
            $record->invitation_token_hash,
            self::moment($record->invitation_expires_at),
            self::moment($record->invited_at),
            self::moment($record->activated_at),
            $record->course_id === null ? null : Id::fromString($record->course_id),
            $record->enrollment_id === null ? null : Id::fromString($record->enrollment_id),
            self::moment($record->revoked_at),
            self::moment($record->deleted_at),
        );
    }

    private static function moment(?string $value): ?\DateTimeImmutable
    {
        return $value === null ? null : new \DateTimeImmutable($value);
    }
}
