<?php

namespace App\Reactors;

use App\Aggregates\CreditAccountAggregate;
use App\Models\Generation;
use App\StorableEvents\Generations\GenerationFailed;
use App\StorableEvents\Generations\GenerationSubmissionFailed;
use App\StorableEvents\Generations\GenerationSucceeded;
use Illuminate\Contracts\Queue\ShouldQueue;
use Spatie\EventSourcing\EventHandlers\Reactors\Reactor;
use Spatie\EventSourcing\StoredEvents\ShouldBeStored;

class SettleCreditsReactor extends Reactor implements ShouldQueue
{
    public function onGenerationSucceeded(GenerationSucceeded $event): void
    {
        [$generationId, $userUuid] = $this->getAccountIds($event);

        CreditAccountAggregate::retrieve($userUuid)
            ->charge($generationId, money($event->userCost))
            ->persist();
    }

    public function onGenerationFailed(GenerationFailed $event): void
    {
        [$generationId, $userUuid] = $this->getAccountIds($event);

        CreditAccountAggregate::retrieve($userUuid)
            ->release($generationId)
            ->persist();
    }

    public function onGenerationSubmissionFailed(GenerationSubmissionFailed $event): void
    {
        [$generationId, $userUuid] = $this->getAccountIds($event);

        CreditAccountAggregate::retrieve($userUuid)
            ->release($generationId)
            ->persist();
    }

    /**
     * @return array{string, string}
     */
    private function getAccountIds(ShouldBeStored $event): array
    {
        $generationId = $event->aggregateRootUuid();
        $userUuid = Generation::with('user')->findOrFail($generationId)->user->uuid;

        return [$generationId, $userUuid];
    }
}
