<?php

namespace App\Enums;

enum Billability: string
{
    case Billable = 'billable';
    case NonBillable = 'non_billable';
    case Configurable = 'configurable';

    /**
     * The plain wording shown on the Activities pages.
     */
    public function label(): string
    {
        return match ($this) {
            self::Billable => 'Billable',
            self::NonBillable => 'Non-billable',
            self::Configurable => 'Configurable per project',
        };
    }
}
