<?php

namespace App\Enums;

use App\Concerns\HasTextLabel;
use App\Concerns\UseTextHelpers;

enum LedgerView: string implements HasTextLabel
{
    use UseTextHelpers;

    case Balance = 'balance';
    case Available = 'available';

    public function label(): string
    {
        return match ($this) {
            self::Balance => 'Balance',
            self::Available => 'Available',
        };
    }

    /**
     * @return array<CreditTransactionType>
     */
    public function transactionType(): array
    {
        return match ($this) {
            self::Balance => [CreditTransactionType::Purchase, CreditTransactionType::Charge],
            self::Available => [CreditTransactionType::Purchase, CreditTransactionType::Hold, CreditTransactionType::Charge, CreditTransactionType::Release],
        };
    }
}
