<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Command;

use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\FeatureToggled;
use Vakproef\Shared\Domain\Feature\FeatureRepository;
use Vakproef\Shared\Domain\Id;

/**
 * One row and one fact, in one transaction on the shared connection.
 *
 * No aggregate: the state is one boolean with one owner, and a "FeatureStates" object
 * that could only ever hold one value would be a class to test and not a rule to keep.
 * What the aggregate would protect - that only the enum's features exist - the type
 * already protects.
 */
final readonly class ToggleFeatureHandler implements CommandHandler
{
    public function __construct(
        private FeatureRepository $features,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof ToggleFeature) {
            throw UnexpectedCommand::for(ToggleFeature::class, $command::class);
        }

        $at = $this->clock->now();

        $this->transactions->transactional(function () use ($command, $at): void {
            $this->features->store($command->feature, $command->enabled, $at);

            $this->outbox->record(new FeatureToggled(
                Id::generate(),
                $at,
                $command->feature,
                $command->enabled,
            ));
        });
    }
}
