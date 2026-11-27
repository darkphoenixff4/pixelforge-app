<?php

namespace App\Aggregates;

use App\Exceptions\InsufficientCredits;
use App\StorableEvents\Credits\CreditsHeld;
use App\StorableEvents\Credits\CreditsPurchased;
use App\StorableEvents\Credits\HeldCreditsCharged;
use App\StorableEvents\Credits\HeldCreditsReleased;
use App\Support\Money;
use Spatie\EventSourcing\AggregateRoots\AggregateRoot;

class CreditAccountAggregate extends AggregateRoot
{
    private Money $balance;

    /**
     * @var array<string, Money>
     */
    private array $holds;

    public function __construct(
    ) {
        $this->balance = Money::fromNanodollars(0);
        $this->holds = [];
    }

    private function getAvailableBalance(): Money
    {
        $holds = collect($this->holds)
            ->reduce(fn (Money $sum, Money $hold) => $sum->plus($hold), money(0));

        return $this->balance->minus($holds);
    }

    protected function applyCreditsPurchased(CreditsPurchased $event): void
    {
        $this->balance = $this->balance->plus(money($event->amount));
    }

    protected function applyCreditsHeld(CreditsHeld $event): void
    {
        $this->holds[$event->generationId] = money($event->amount);
    }

    protected function applyHeldCreditsCharged(HeldCreditsCharged $event): void
    {
        $this->balance = $this->balance->minus(money($event->amount));
    }

    protected function applyHeldCreditsReleased(HeldCreditsReleased $event): void
    {
        unset($this->holds[$event->generationId]);
    }

    public function purchase(Money $amount): self
    {
        if ($amount->isNegativeOrZero()) {
            throw new \InvalidArgumentException('Amount must be greater than zero');
        }

        $this->recordThat(new CreditsPurchased($amount->out()));

        return $this;
    }

    public function hold(string $generationId, Money $amount): self
    {
        if (isset($this->holds[$generationId])) {
            return $this;
        }

        if ($amount->isGreaterThan($this->getAvailableBalance())) {
            throw new InsufficientCredits('Insufficient credit balance');
        }

        $this->recordThat(new CreditsHeld($generationId, $amount->out()));

        return $this;
    }

    public function charge(string $generationId, Money $amount): self
    {
        if (! isset($this->holds[$generationId])) {
            return $this;
        }

        $held = $this->holds[$generationId];

        $this->recordThat(new HeldCreditsCharged($generationId, $amount->out()));

        return $this->recordThat(new HeldCreditsReleased($generationId, $held->out()));
    }

    public function release(string $generationId): self
    {
        if (! isset($this->holds[$generationId])) {
            return $this;
        }
        $amount = $this->holds[$generationId];

        $this->recordThat(new HeldCreditsReleased($generationId, $amount->out()));

        return $this;
    }
}
