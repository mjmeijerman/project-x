<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeRepository;

final readonly class EloquentTraineeRepository implements TraineeRepository
{
    public function __construct(private TraineeMapper $mapper) {}

    public function get(Id $traineeId): ?Trainee
    {
        return $this->one(TraineeRecord::query()->find($traineeId->toString()));
    }

    public function byEmail(Email $email): ?Trainee
    {
        return $this->one(TraineeRecord::query()->where('email', $email->toString())->first());
    }

    public function byToken(string $tokenHash): ?Trainee
    {
        return $this->one(TraineeRecord::query()->where('invitation_token_hash', $tokenHash)->first());
    }

    public function save(Trainee $trainee): void
    {
        TraineeRecord::query()->updateOrCreate(
            ['id' => $trainee->id()->toString()],
            $this->mapper->toAttributes($trainee),
        );
    }

    public function delete(Id $traineeId): void
    {
        TraineeRecord::query()->whereKey($traineeId->toString())->delete();
    }

    private function one(?TraineeRecord $record): ?Trainee
    {
        return $record instanceof TraineeRecord ? $this->mapper->toDomain($record) : null;
    }
}
