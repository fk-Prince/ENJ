<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case EWallet = 'e_wallet';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';
}
