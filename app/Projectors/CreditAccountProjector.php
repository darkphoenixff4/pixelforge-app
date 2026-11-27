<?php

namespace App\Projectors;

use App\Enums\CreditTransactionType;
use App\Models\CreditAccount;
use App\Models\CreditTransaction;
use App\Models\User;
use App\StorableEvents\Credits\CreditsHeld;
use App\StorableEvents\Credits\CreditsPurchased;
use App\StorableEvents\Credits\HeldCreditsCharged;
use App\StorableEvents\Credits\HeldCreditsReleased;
use Spatie\EventSourcing\EventHandlers\Projectors\Projector;

class CreditAccountProjector extends Projector
{
    private function getCreditAccount(string $uuid): CreditAccount
    {
        $user = User::where('uuid', $uuid)->firstOrFail();

        return CreditAccount::firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => money(0), 'held' => money(0)]
        );
    }

    public function onCreditsPurchased(CreditsPurchased $event): void
    {
        $creditAccount = $this->getCreditAccount($event->aggregateRootUuid());
        $creditAccount->balance = $creditAccount->balance->plus(money($event->amount));
        $creditAccount->save();

        CreditTransaction::create([
            'user_id' => $creditAccount->user_id,
            'type' => CreditTransactionType::Purchase,
            'amount' => money($event->amount),
        ]);
    }

    public function onCreditsHeld(CreditsHeld $event): void
    {
        $creditAccount = $this->getCreditAccount($event->aggregateRootUuid());
        $creditAccount->held = $creditAccount->held->plus(money($event->amount));
        $creditAccount->save();

        CreditTransaction::create([
            'user_id' => $creditAccount->user_id,
            'generation_id' => $event->generationId,
            'type' => CreditTransactionType::Hold,
            'amount' => money(-$event->amount),
        ]);
    }

    public function onHeldCreditsCharged(HeldCreditsCharged $event): void
    {
        $creditAccount = $this->getCreditAccount($event->aggregateRootUuid());
        $creditAccount->balance = $creditAccount->balance->minus(money($event->amount));
        $creditAccount->save();

        CreditTransaction::create([
            'user_id' => $creditAccount->user_id,
            'generation_id' => $event->generationId,
            'type' => CreditTransactionType::Charge,
            'amount' => money(-$event->amount),
        ]);
    }

    public function onHeldCreditsReleased(HeldCreditsReleased $event): void
    {
        $creditAccount = $this->getCreditAccount($event->aggregateRootUuid());
        $creditAccount->held = $creditAccount->held->minus(money($event->amount));
        $creditAccount->save();

        CreditTransaction::create([
            'user_id' => $creditAccount->user_id,
            'generation_id' => $event->generationId,
            'type' => CreditTransactionType::Release,
            'amount' => money($event->amount),
        ]);
    }

    public function resetState(?string $aggregateUuid): void
    {
        if ($aggregateUuid === null) {
            CreditTransaction::query()->delete();
            CreditAccount::query()->delete();

            return;
        }

        $userId = User::where('uuid', $aggregateUuid)->value('id');

        CreditTransaction::where('user_id', $userId)->delete();
        CreditAccount::where('user_id', $userId)->delete();
    }
}
