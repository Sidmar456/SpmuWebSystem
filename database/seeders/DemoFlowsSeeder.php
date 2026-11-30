<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Inspections\Inspection;
use App\Modules\Inspections\InspectionController;
use App\Modules\Procurement\Inquiry;
use App\Modules\Procurement\InquiryController;
use App\Modules\Procurement\PrStep;
use App\Modules\Procurement\PurchaseRequest;
use App\Modules\Procurement\PurchaseRequestController;
use App\Modules\Requests\ItemRequest;
use App\Modules\Requests\ItemRequestController;
use App\Modules\Requests\ItemRequestLine;
use App\Modules\Stocks\Item;
use App\Modules\Stocks\MovementType;
use App\Modules\Stocks\StockLedger;
use App\Modules\Suppliers\Supplier;
use App\Modules\Turnovers\Iirup;
use App\Modules\Turnovers\IirupController;
use App\Modules\Turnovers\Turnover;
use App\Modules\Turnovers\TurnoverController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Demo data for trying every flow by hand: each record is pushed through the real controllers,
 * so it is in a state the app itself can reach. Local only.
 *
 *   php artisan db:seed --class=DemoFlowsSeeder
 *
 * Logins (password "password"): admin@example.com (Supply Office), user@example.com (Ana, personnel),
 * ben@example.com (Ben, personnel), bac@example.com (Carla, BAC validator), pending@example.com (waiting for approval).
 */
class DemoFlowsSeeder extends Seeder
{
    private User $admin;

    private User $ana;

    private User $ben;

    private User $bac;

    public function run(StockLedger $ledger): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoFlowsSeeder makes demo accounts with known passwords. Never run it on the server.');
        }
        if (Item::where('stock_no', 'DM-EQ-001')->exists()) {
            $this->command?->warn('Demo data is already there (DM-EQ-001 exists). Nothing added.');

            return;
        }

        $this->users();
        $items = $this->items($ledger);

        $this->requests($items);
        $this->unserviceableFlow($items);
        $this->procurement();
        $this->makeSomeOverdue();

        $this->command?->info('Demo data added. Log in as admin@example.com, user@example.com, ben@example.com or bac@example.com (password: password).');
    }

    private function users(): void
    {
        // The factory makes a random email; the one we look up by must win.
        $user = fn (string $email, array $attrs, bool $admin = false) => User::firstOrCreate(
            ['email' => $email],
            ($admin ? User::factory()->admin() : User::factory())->make(['email' => $email] + $attrs)->getAttributes(),
        );
        $this->admin = $user('admin@example.com', ['name' => 'Supply Officer'], admin: true);
        $this->ana = $user('user@example.com', ['name' => 'Ana Cruz']);
        $this->ben = $user('ben@example.com', ['name' => 'Ben Santos', 'office' => 'College of Information and Computing Sciences']);
        $this->bac = $user('bac@example.com', ['name' => 'Carla Reyes', 'office' => 'Bids and Awards Committee', 'role' => 'validator']);
        $user('pending@example.com', ['name' => 'Dan Lim', 'office' => 'Registrar', 'status' => 'pending']);
    }

    /** @return array<string, Item> */
    private function items(StockLedger $ledger): array
    {
        $rows = [
            'paper' => ['DM-OS-001', 'Bond paper, A4, 70 gsm', 'ream', 'consumable', 40, 10],
            'ink' => ['DM-OS-002', 'Printer ink, black', 'bottle', 'consumable', 3, 5],
            'folder' => ['DM-OS-003', 'Folder, long, brown', 'pack', 'consumable', 0, 5],
            'laptop' => ['DM-EQ-001', 'Laptop, 14-inch', 'unit', 'property', 4, 1],
            'projector' => ['DM-EQ-002', 'LCD projector', 'unit', 'property', 3, 1],
            'chair' => ['DM-EQ-003', 'Office chair, swivel', 'unit', 'property', 6, 2],
        ];
        $items = [];
        foreach ($rows as $key => [$no, $name, $unit, $type, $qty, $reorder]) {
            $item = Item::create(['stock_no' => $no, 'name' => $name, 'unit' => $unit, 'type' => $type, 'reorder_level' => $reorder, 'category' => 'Demo']);
            if ($qty > 0) {
                $ledger->move($item, $qty, MovementType::StockIn, $this->admin, remarks: 'Opening balance (demo)');
            }
            $items[$key] = $item;
        }

        return $items;
    }

    /** Requests in every status, and property in people's care for the turnover flows. */
    private function requests(array $items): void
    {
        $c = ItemRequestController::class;
        $new = fn (User $by, string $purpose, array $lines) => ItemRequest::find($this->act($c, 'store', $by, ['purpose' => $purpose, 'lines' => $lines])['request']['id']);
        $line = fn (string $key, int $qty) => ['item_id' => $items[$key]->id, 'quantity' => $qty];

        $new($this->ana, 'Handouts for the faculty seminar', [$line('paper', 5)]); // pending

        $approved = $new($this->ben, 'Lab printing', [$line('paper', 3), $line('ink', 1)]);
        $this->act($c, 'approve', $this->admin, [], $approved); // approved, waiting to be issued

        $rejected = $new($this->ben, 'Extra chairs for the lobby', [$line('chair', 4)]);
        $this->act($c, 'reject', $this->admin, ['remarks' => 'The lobby is handled by the Physical Plant Office.'], $rejected);

        $cancelled = $new($this->ana, 'Duplicate request', [$line('paper', 1)]);
        $this->act($c, 'cancel', $this->ana, [], $cancelled);

        // Issued: Ana now holds a laptop, a projector and 2 chairs; Ben holds a laptop.
        foreach ([[$this->ana, 'Classroom equipment', [$line('laptop', 1), $line('projector', 1), $line('chair', 2)]], [$this->ben, 'Faculty laptop', [$line('laptop', 1)]]] as [$by, $purpose, $lines]) {
            $issued = $new($by, $purpose, $lines);
            $this->act($c, 'approve', $this->admin, [], $issued);
            $this->act($c, 'issue', $this->admin, ['received_by' => $by->name], $issued);
        }
    }

    /** Pre-inspections, turnovers, the unserviceable register, IIRUP and disposal. */
    private function unserviceableFlow(array $items): void
    {
        $insp = InspectionController::class;
        $turn = TurnoverController::class;
        // The issued request line through which $u holds the item.
        $held = fn (User $u, string $key) => ItemRequestLine::where('item_id', $items[$key]->id)
            ->whereHas('request', fn ($q) => $q->where('user_id', $u->id)->where('status', 'issued'))->latest('id')->value('id');
        $request = fn (User $u, string $key, string $problem) => Inspection::find($this->act($insp, 'store', $u, ['item_request_line_id' => $held($u, $key), 'problem' => $problem])['inspection']['id']);
        $schedule = fn (Inspection $i) => $this->act($insp, 'schedule', $this->admin, ['scheduled_for' => now()->addDays(2)->toDateString()], $i);
        $report = fn (Inspection $i, string $outcome, string $findings) => $this->act($insp, 'report', $this->admin, ['outcome' => $outcome, 'findings' => $findings], $i);

        // 1. Requested, waiting for a date.
        $request($this->ana, 'laptop', 'Battery drains in 20 minutes.');

        // 2. Scheduled.
        $schedule($request($this->ana, 'chair', 'Wheel broken, seat tilts.'));

        // 3. Projector: unserviceable → turned over → received → ARE → IIRUP (submitted).
        $projector = $request($this->ana, 'projector', 'No power since Monday, serial PJ-8821.');
        $schedule($projector);
        $report($projector, 'unserviceable', 'Burnt power board; replacement costs more than a new unit.');
        $t = $this->turnover($this->ana, $held($this->ana, 'projector'), 'unserviceable', 'unserviceable', $projector->id);
        $this->act($turn, 'receive', $this->admin, [], $t);
        $this->act($turn, 'indexToAre', $this->admin, ['are_no' => 'ARE-2026-031'], $t);
        $this->act(IirupController::class, 'store', $this->admin, ['turnover_ids' => [$t->id], 'remarks' => 'Demo IIRUP']);

        // 4. Chair found broken at the counter → register → second IIRUP, scheduled and disposed.
        $chair = $this->turnover($this->ana, $held($this->ana, 'chair'), 'no_longer_needed', 'serviceable');
        $this->act($turn, 'receive', $this->admin, ['condition' => 'unserviceable', 'remarks' => 'Broken leg found at the counter.'], $chair);
        $this->act($turn, 'indexToAre', $this->admin, ['are_no' => 'ARE-2026-032'], $chair);
        $disposed = Iirup::find($this->act(IirupController::class, 'store', $this->admin, ['turnover_ids' => [$chair->id]])['iirup']['id']);
        $this->act(IirupController::class, 'schedule', $this->admin, ['disposal_date' => now()->toDateString()], $disposed);
        $this->act(IirupController::class, 'dispose', $this->admin, ['disposal_method' => 'sale', 'disposed_on' => now()->toDateString(), 'remarks' => 'Public auction'], $disposed);

        // 5. Ben's laptop: report says repair → parts PR (see procurement()).
        $report($request($this->ben, 'laptop', 'Keyboard keys stuck.'), 'repair', 'Keyboard needs replacement; rest of the unit is fine.');

        // 6. Turnovers waiting at the counter, and one not accepted.
        $this->turnover($this->ana, $held($this->ana, 'laptop'), 'transfer', 'serviceable'); // for receiving
        $notAccepted = $this->turnover($this->ana, $held($this->ana, 'chair'), 'no_longer_needed', 'serviceable');
        $this->act($turn, 'reject', $this->admin, ['remarks' => 'Seat cushion missing. Bring the complete chair.'], $notAccepted);

    }

    private function turnover(User $by, int $lineId, string $reason, string $condition, ?int $inspectionId = null): Turnover
    {
        $data = ['item_request_line_id' => $lineId, 'quantity' => 1, 'reason' => $reason, 'condition' => $condition] + ($inspectionId ? ['inspection_id' => $inspectionId] : []);

        return Turnover::find($this->act(TurnoverController::class, 'store', $by, $data)['turnover']['id']);
    }

    /** Availability inquiries and purchase requests at every stage, up to issue with ICS and PAR. */
    private function procurement(): void
    {
        $inq = InquiryController::class;
        $pr = PurchaseRequestController::class;

        // Pending inquiry.
        $this->act($inq, 'store', $this->ben, ['purpose' => 'Programming lab', 'lines' => [['description' => 'Network switch, 24-port', 'unit' => 'unit', 'quantity' => 2]]]);

        // Answered inquiry with 4 not-available lines; each becomes its own PR at a different stage.
        $needs = [
            ['Microscope, binocular, 1000x, LED', 'unit', 2, 12000],
            ['Centrifuge, benchtop, 6 x 50 mL', 'unit', 1, 85000],
            ['Lab gowns, medium', 'piece', 20, 350],
            ['pH meter, digital', 'unit', 3, 4500],
            ['Test tubes, 15 mL, box of 100', 'box', 5, 600],
        ];
        $inquiry = Inquiry::find($this->act($inq, 'store', $this->ana, [
            'purpose' => 'Biology laboratory, 2nd semester',
            'lines' => [['description' => 'Bond paper, A4', 'unit' => 'ream', 'quantity' => 5], ...array_map(fn ($n) => ['description' => $n[0], 'unit' => $n[1], 'quantity' => $n[2]], $needs)],
        ])['inquiry']['id']);
        $lines = $inquiry->lines()->orderBy('id')->get();
        $this->act($inq, 'answer', $this->admin, ['lines' => $lines->map(fn ($l, $i) => [
            'id' => $l->id, 'availability' => $i === 0 ? 'available' : 'not_available', 'remarks' => $i === 0 ? null : 'None in stock',
        ])->all()], $inquiry);

        $makePr = fn (int $i) => PurchaseRequest::find($this->act($pr, 'store', $this->ana, [
            'purpose' => 'Biology laboratory, 2nd semester', 'inquiry_id' => $inquiry->id,
            'lines' => [['inquiry_line_id' => $lines[$i + 1]->id, 'description' => $needs[$i][0], 'unit' => $needs[$i][1], 'quantity' => $needs[$i][2], 'unit_cost' => $needs[$i][3]]],
        ])['purchase_request']['id']);

        // PR A: issued (microscopes, ICS) — the whole flow.
        $a = $makePr(0);
        $this->steps($a, count(PrStep::cases()));
        $this->act($pr, 'recordDelivery', $this->admin, ['delivered_on' => now()->toDateString(), 'delivery_ref' => 'DR-5512'], $a);
        $line = $a->lines()->sole();
        $this->act($pr, 'recordIar', $this->admin, ['inspected_on' => now()->toDateString(), 'inspection_remarks' => 'One unit has a cracked lens, for replacement.', 'lines' => [['id' => $line->id, 'quantity_accepted' => 1]]], $a);
        $this->act($pr, 'issue', $this->admin, ['received_by' => 'Ana Cruz', 'lines' => [['id' => $line->id, 'new_item' => ['stock_no' => 'DM-EQ-010', 'name' => 'Microscope, binocular', 'type' => 'property']]]], $a);

        // PR B: delivered, waiting for the IAR (centrifuge, will be a PAR).
        $b = $makePr(1);
        $this->steps($b, count(PrStep::cases()));
        $this->act($pr, 'recordDelivery', $this->admin, ['delivered_on' => now()->toDateString(), 'delivery_ref' => 'DR-5520'], $b);

        // PR C: at the BAC (validator's turn).
        $this->steps($makePr(2), 2);

        // PR D: returned by the BAC for corrections.
        $d = $makePr(3);
        $this->steps($d, 2);
        $this->act($pr, 'returnForCorrections', $this->bac, ['step' => 'bac_validated', 'remarks' => 'Specifications name a brand. Use generic specifications.'], $d);

        // PR E: just submitted, waiting for the TWG.
        $e = $makePr(4);

        // PR G: validated for shopping, waiting for the Supply Office to enter quotations.
        $this->steps($this->copyPr($e, 'Chemistry laboratory, 2nd semester'), 3);

        // PR H: quotations closed (AOQ), waiting for the BAC to recommend the award.
        $this->steps($this->copyPr($e, 'Physics laboratory, 2nd semester'), 4);

        // PR F: parts for Ben's laptop, from the repair report.
        $repair = Inspection::where('user_id', $this->ben->id)->where('outcome', 'repair')->first();
        $this->act($pr, 'store', $this->ben, [
            'purpose' => 'Keyboard replacement per '.$repair->inspection_no, 'inspection_id' => $repair->id,
            'lines' => [['description' => 'Laptop keyboard, 14-inch, compatible', 'unit' => 'piece', 'quantity' => 1, 'unit_cost' => 1800]],
        ]);
    }

    /** Another PR with $pr's items (the SAI lines are already used, so this one is a free-text copy). */
    private function copyPr(PurchaseRequest $pr, string $purpose): PurchaseRequest
    {
        $copy = PurchaseRequest::create(['user_id' => $pr->user_id, 'office' => $pr->office, 'purpose' => $purpose]);
        $copy->lines()->createMany($pr->lines()->get(['description', 'unit', 'quantity', 'unit_cost'])->toArray());

        return $copy;
    }

    /** Record the first $count office steps, each by the role that owns it, with three quotations before the AOQ. */
    private function steps(PurchaseRequest $pr, int $count): void
    {
        $extra = ['series_assigned' => ['series_no' => '2026-11-0'.$pr->id], 'bac_validated' => ['mode' => 'svp'], 'burs_certified' => ['burs_no' => 'BURS-2026-11-0'.$pr->id], 'po_signed' => ['po_no' => 'PO-2026-01'.$pr->id]];
        foreach (array_slice(PrStep::cases(), 0, $count) as $step) {
            if ($step === PrStep::QuotesEvaluated) {
                foreach (['Mindanao Lab Supply' => 0.95, 'Zamboanga Scientific Trading' => 1.0, 'Peninsula Office Depot' => 1.04] as $name => $factor) {
                    $prices = $pr->lines()->get()->mapWithKeys(fn ($l) => [$l->id => round($l->unit_cost * $factor, 2)])->all();
                    $this->act(PurchaseRequestController::class, 'storeQuotation', $this->admin, ['supplier_id' => Supplier::firstOrCreate(['name' => $name])->id, 'quoted_on' => now()->toDateString(), 'prices' => $prices], $pr);
                }
            }
            $by = $step->role()->value === 'validator' ? $this->bac : $this->admin;
            $date = $by === $this->bac ? [] : ['done_on' => now()->toDateString()]; // BAC steps are dated today by the server.
            $this->act(PurchaseRequestController::class, 'recordStep', $by, ['step' => $step->value] + $date + ($extra[$step->value] ?? []), $pr);
        }
    }

    /** A few items waiting more than 3 days, so the dashboard shows "Overdue" and the reminder has something to say. */
    private function makeSomeOverdue(): void
    {
        $old = now()->subDays(5);
        ItemRequest::where('status', 'pending')->update(['created_at' => $old]);
        Inquiry::where('status', 'pending')->update(['created_at' => $old]);
        Inspection::where('status', 'requested')->update(['created_at' => $old, 'updated_at' => $old]);
    }

    /** Call a controller action as $user, the way the router would, and return its JSON. */
    private function act(string $controller, string $method, User $user, array $data = [], mixed ...$models): array
    {
        $request = Request::create('/', 'POST', $data);
        $request->headers->set('Accept', 'application/json');
        // Binding the request lets Laravel's auth set the user resolver, so set the user after it.
        app()->instance('request', $request);
        auth()->setUser($user);
        $request->setUserResolver(fn () => $user);
        // Like route model binding: each call gets the record as it is now, not a stale copy.
        $models = array_map(fn ($m) => $m instanceof Model ? $m->fresh() : $m, $models);

        // Seeders turn off mass-assignment protection; controllers rely on it (e.g. `lines` is not a column), so turn it back on.
        $unguarded = Model::isUnguarded();
        Model::reguard();
        try {
            return app($controller)->{$method}($request, ...$models)->getData(true);
        } catch (ValidationException $e) {
            throw new RuntimeException(class_basename($controller)."@{$method} refused: ".json_encode($e->errors()), previous: $e);
        } finally {
            if ($unguarded) {
                Model::unguard();
            }
        }
    }
}
