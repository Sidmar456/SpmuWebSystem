<?php

namespace App\Modules\Procurement;

use App\Models\User;
use App\Modules\Suppliers\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One supplier's quotation (SVP) or bid for a whole PR: a unit price for every line. */
class PurchaseRequestQuotation extends Model
{
    protected $fillable = ['supplier_id', 'quoted_on', 'prices', 'total', 'recorded_by'];

    protected function casts(): array
    {
        return ['quoted_on' => 'date:Y-m-d', 'prices' => 'array', 'total' => 'decimal:2'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
