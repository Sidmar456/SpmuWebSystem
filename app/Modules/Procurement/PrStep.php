<?php

namespace App\Modules\Procurement;

use App\Modules\Accounts\Role;
use Illuminate\Validation\Rule;

/**
 * Office steps of a PR, in order (PR.jpg, with the UP procurement manual's quotation flow).
 * The BAC validator records its own steps; the Supply Office records the rest for offices without accounts.
 * Only the first step not yet done can be recorded.
 */
enum PrStep: string
{
    case TwgVerified = 'twg_verified';
    case SeriesAssigned = 'series_assigned';
    // BAC checks the PR and sets the mode of procurement: shopping (SVP) or public bidding.
    case BacValidated = 'bac_validated';
    // Supply Office has entered the quotations (SVP) or bids; the AOQ/AOB can be printed.
    case QuotesEvaluated = 'quotes_evaluated';
    // BAC recommends the lowest complete quotation to the President.
    case AwardRecommended = 'award_recommended';
    case AwardApproved = 'award_approved';
    case ContractPrepared = 'contract_prepared';
    case BursCertified = 'burs_certified';
    case FundsCertified = 'funds_certified';
    case ContractApproved = 'contract_approved';
    case PoSigned = 'po_signed';

    public function role(): Role
    {
        return in_array($this, [self::BacValidated, self::AwardRecommended], true) ? Role::Validator : Role::Admin;
    }

    /** Offices that check the PR may send it back to the end user; so may a President who does not approve the award. */
    public function canReturn(): bool
    {
        return in_array($this, [self::TwgVerified, self::SeriesAssigned, self::BacValidated, self::AwardRecommended, self::AwardApproved], true);
    }

    /** Positions of the BAC's steps, for the "waiting for BAC" queue (steps are recorded in order). */
    public static function validatorPositions(): array
    {
        return array_keys(array_filter(self::cases(), fn (self $s) => $s->role() === Role::Validator));
    }

    /** Extra fields this step records. */
    public function rules(): array
    {
        return match ($this) {
            self::SeriesAssigned => ['series_no' => ['required', 'string', 'max:50']],
            self::BacValidated => ['mode' => ['required', Rule::enum(ProcurementMode::class)]],
            self::BursCertified => ['burs_no' => ['required', 'string', 'max:50']],
            self::PoSigned => ['po_no' => ['required', 'string', 'max:50']],
            default => [],
        };
    }
}
