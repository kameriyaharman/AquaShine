<?php

namespace Tests\Feature;

use App\Models\CustomerPackage;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Message;
use App\Models\Package;
use App\Models\Setting;
use App\Models\StockItem;
use App\Services\Billing;
use App\Services\Payroll;
use Tests\TestCase;

class JobFlowTest extends TestCase
{
    private function sellGold(): CustomerPackage
    {
        $this->actingAs($this->owner)->postJson('/api/packages/sell', ['mobile' => '9800000001', 'name' => 'Ankit Verma', 'package_id' => Package::where('tier', 'gold')->value('id'), 'mode' => 'upi'])->assertOk();

        return CustomerPackage::first();
    }

    public function test_full_job_with_package_bills_stock_incentive_and_messages_once(): void
    {
        $washer = $this->staff('washer', '9000000011');
        $item = StockItem::create(['branch_id' => $this->owner->branch_id, 'name' => 'Foam shampoo', 'unit' => 'L', 'use_unit' => 'ml', 'factor' => 1000, 'use_per_job' => 120, 'cost_per_unit' => 150, 'stock' => 10, 'reorder_level' => 2]);
        $item->services()->attach($this->service('Foam wash'));
        $pack = $this->sellGold();

        $r = $this->checkIn($this->owner, ['washer_id' => $washer->id, 'use_package' => true, 'services' => [$this->service('Foam wash'), $this->service('Interior vacuum'), $this->service('Tyre polish')]])->assertOk();
        $this->assertSame('DL 3C AB 4521', $r['vehicle']['plate']);
        $this->assertSame([1, 1], $pack->items()->pluck('used')->all());
        $job = JobSheet::first();

        // Foam and interior are covered, tyre polish 149 + 18% GST = 175.82 -> 176
        foreach (['washing', 'qc', 'ready', 'qc', 'ready', 'delivered'] as $s) {
            $this->postJson("/api/jobs/{$job->id}/stage", ['stage' => $s])->assertOk();
        }
        $this->assertSame(1, Invoice::where('kind', 'job')->count());
        $inv = Invoice::where('kind', 'job')->first();
        $this->assertEquals([947, 798, 149, 26.82, 0.18, 176], [$inv->subtotal, $inv->package_discount, $inv->taxable, $inv->gst, $inv->round_off, $inv->total]);
        $this->assertEqualsWithDelta(9.88, $item->fresh()->stock, 0.0001);
        $this->assertEquals(25, $job->fresh()->incentive);
        $this->assertSame(['received', 'ready'], Message::orderBy('id')->pluck('template')->all());
        $this->assertSame(today()->addDays(15)->toDateString(), $job->vehicle->fresh()->next_due_at->toDateString());
        $this->postJson("/api/jobs/{$job->id}/stage", ['stage' => 'washing'])->assertStatus(422);
        $this->assertEquals(25, Payroll::for($washer, now())['incentive']);
    }

    public function test_package_wash_is_returned_on_cancel_and_never_oversold(): void
    {
        $pack = $this->sellGold();
        $foam = $pack->items()->where('service_id', $this->service('Foam wash'))->first();
        $foam->update(['used' => 9]);
        $this->checkIn($this->owner, ['use_package' => true])->assertOk();
        $this->assertSame(10, $foam->fresh()->used);
        $this->checkIn($this->owner, ['use_package' => true])->assertStatus(422)->assertJsonValidationErrors('vehicle_number'); // still open
        $r = $this->checkIn($this->owner, ['use_package' => true, 'vehicle_number' => 'DL1CZ5521'])->assertOk();
        $this->assertFalse($r['services'][0]['covered']);
        $this->assertSame(10, $foam->fresh()->used);
        $this->postJson('/api/jobs/'.JobSheet::first()->id.'/stage', ['stage' => 'cancelled'])->assertOk();
        $this->assertSame(9, $foam->fresh()->used);
    }

    public function test_paid_job_cannot_change_services_and_overpayment_is_refused(): void
    {
        $id = $this->checkIn($this->owner)->json('id');
        $this->postJson("/api/jobs/$id/stage", ['stage' => 'ready'])->assertOk();
        $inv = Invoice::first();
        $this->assertEquals(589, $inv->total); // 499 + 18%
        $this->putJson("/api/jobs/$id", ['services' => [$this->service('Wax polish')]])->assertOk();
        $this->assertEquals(1061, $inv->fresh()->total);
        $this->postJson("/api/invoices/{$inv->id}/pay", ['amount' => 2000, 'mode' => 'upi'])->assertStatus(422);
        $this->postJson("/api/invoices/{$inv->id}/pay", ['amount' => 61, 'mode' => 'cash'])->assertOk()->assertJson(['status' => 'partial', 'due' => 1000]);
        $this->postJson("/api/invoices/{$inv->id}/pay", ['amount' => 1000, 'mode' => 'upi'])->assertOk()->assertJson(['status' => 'paid']);
        $this->putJson("/api/jobs/$id", ['services' => [$this->service('Foam wash')]])->assertStatus(422);
    }

    public function test_draft_takes_no_package_wash_until_received(): void
    {
        $pack = $this->sellGold();
        $id = $this->checkIn($this->owner, ['use_package' => true, 'draft' => true])->json('id');
        $this->assertEquals(0, $pack->items()->sum('used'));
        $this->assertSame(0, Message::count());
        $this->postJson("/api/jobs/$id/stage", ['stage' => 'received'])->assertOk();
        $this->assertEquals(1, $pack->items()->sum('used'));
        $this->assertSame(1, Message::where('template', 'received')->count());
    }

    public function test_inclusive_gst_keeps_the_price(): void
    {
        Setting::put('gst_mode', 'inclusive');
        $t = Billing::totals(499);
        $this->assertEquals([422.88, 76.12, 499], [$t['taxable'], $t['gst'], $t['total']]);
    }
}
