<?php

declare(strict_types=1);

namespace App\Support;

use Vakproef\Shared\Domain\Account\AdminAccount;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeRepository;

/**
 * Which account answers to an address, and which door it opens.
 *
 * Glue, not a domain rule: the two stores belong to different layers and neither may
 * import the other, so the one place that has to ask both is here, next to the HTTP
 * layer that needs the answer. It returns an account, never a password and never a
 * list of matches - the reply to a visitor is the same either way.
 */
final readonly class Accounts
{
    public function __construct(
        private TraineeRepository $trainees,
        private AdminAccounts $admins,
    ) {}

    public function find(string $email): ?ResetTarget
    {
        $trainee = $this->trainee($email);

        // A revoked or removed account gets the same answer as an address nobody knows:
        // a reset link would be a way back in, and "forgotten password" is not the door
        // an admin uses to hand access back.
        if ($trainee !== null && $trainee->maySignIn()) {
            return new ResetTarget(Audience::Trainee, $trainee->id()->toString(), $trainee->name());
        }

        $admin = $this->admins->byEmail($email);

        if ($admin !== null && $admin->maySignIn()) {
            return new ResetTarget(Audience::Admin, $admin->id, $admin->name);
        }

        return null;
    }

    public function adminByEmail(string $email): ?AdminAccount
    {
        return $this->admins->byEmail($email);
    }

    public function traineeByEmail(string $email): ?Trainee
    {
        return $this->trainee($email);
    }

    public function adminById(string $id): ?AdminAccount
    {
        return $this->admins->byId($id);
    }

    private function trainee(string $email): ?Trainee
    {
        try {
            $address = Email::fromString($email);
        } catch (\Throwable) {
            return null;
        }

        return $this->trainees->byEmail($address);
    }
}
