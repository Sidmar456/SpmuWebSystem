<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quotation flow (UP procurement manual): the Supply Office enters quotations or bids, the BAC recommends
 * the lowest, the President approves. The old single "bid_awarded" step becomes "award_approved"; PRs already
 * past it get the new in-between steps on the same date, so the steps stay in order.
 */
return new class extends Migration
{
    private const ADDED = ['quotes_evaluated', 'award_recommended', 'contract_prepared'];

    public function up(): void
    {
        Schema::create('purchase_request_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('quoted_on');
            // {line id: unit price}; every line is priced, since the whole PR goes to one supplier.
            $table->json('prices');
            $table->decimal('total', 14, 2);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Named: the default name is over MySQL's 64-character limit.
            $table->unique(['purchase_request_id', 'supplier_id'], 'pr_quotations_pr_supplier_unique');
        });

        DB::transaction(function () {
            DB::table('purchase_request_steps')->where('step', 'bac_validated')->whereNull('details')->update(['details' => json_encode(['mode' => 'svp'])]);

            foreach (DB::table('purchase_request_steps')->where('step', 'bid_awarded')->get() as $award) {
                foreach (self::ADDED as $step) {
                    DB::table('purchase_request_steps')->insert([
                        'purchase_request_id' => $award->purchase_request_id,
                        'step' => $step,
                        'done_on' => $award->done_on,
                        'details' => $step === 'award_recommended' ? $award->details : null,
                        'remarks' => 'Added when the quotation flow was introduced.',
                        'recorded_by' => $award->recorded_by,
                        'created_at' => $award->created_at,
                        'updated_at' => $award->updated_at,
                    ]);
                }
            }
            DB::table('purchase_request_steps')->where('step', 'bid_awarded')->update(['step' => 'award_approved', 'details' => null]);
            DB::table('purchase_requests')->where('returned_at_step', 'bid_awarded')->update(['returned_at_step' => 'award_approved']);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (DB::table('purchase_request_steps')->where('step', 'award_approved')->get() as $approved) {
                $details = DB::table('purchase_request_steps')->where('purchase_request_id', $approved->purchase_request_id)->where('step', 'award_recommended')->value('details');
                DB::table('purchase_request_steps')->where('id', $approved->id)->update(['step' => 'bid_awarded', 'details' => $details]);
            }
            DB::table('purchase_request_steps')->whereIn('step', self::ADDED)->delete();
            DB::table('purchase_requests')->where('returned_at_step', 'award_approved')->update(['returned_at_step' => 'bid_awarded']);
            DB::table('purchase_requests')->whereIn('returned_at_step', self::ADDED)->update(['returned_at_step' => 'bac_validated']);
        });
        Schema::dropIfExists('purchase_request_quotations');
    }
};
