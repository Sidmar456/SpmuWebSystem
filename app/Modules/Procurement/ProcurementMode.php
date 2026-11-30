<?php

namespace App\Modules\Procurement;

/** How the BAC procures a PR (RA 12009): small value shopping or public bidding. */
enum ProcurementMode: string
{
    case Svp = 'svp';
    case Bidding = 'bidding';

    /** Shopping needs at least three quotations; a bidding goes on with one complete bid. */
    public function minQuotes(): int
    {
        return $this === self::Svp ? 3 : 1;
    }
}
