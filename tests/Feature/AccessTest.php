<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Setting;
use App\Services\Reports;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_guests_get_nothing(): void
    {
        foreach (['me', 'dashboard', 'board', 'customers', 'settings', 'photos/1'] as $u) {
            $this->getJson("/api/$u")->assertUnauthorized();
        }
    }

    public function test_roles_follow_the_design(): void
    {
        $can = ['manager' => [200, 200, 200, 403, 403, 403], 'front_desk' => [403, 200, 403, 403, 403, 403], 'washer' => [403, 403, 403, 403, 403, 403]];
        $n = 0;
        foreach ($can as $role => $codes) {
            $u = $this->staff($role, '900000010'.$n++);
            foreach (['dashboard', 'invoices', 'staff', 'reports', 'settings', 'stock'] as $i => $url) {
                $this->actingAs($u)->getJson("/api/$url")->assertStatus($codes[$i]);
            }
        }
    }

    public function test_washer_sees_only_own_jobs_and_no_mobile(): void
    {
        [$a, $b] = [$this->staff('washer', '9000000011'), $this->staff('washer', '9000000012')];
        $id = $this->checkIn($a)->assertOk()->json('id');
        $this->assertSame($a->id, JobSheet::first()->washer_id);
        $r = $this->getJson("/api/jobs/$id")->assertOk();
        $this->assertArrayNotHasKey('mobile', $r['customer']);
        $this->postJson("/api/jobs/$id/stage", ['stage' => 'delivered'])->assertForbidden();
        $this->actingAs($b)->getJson("/api/jobs/$id")->assertForbidden();
        $this->actingAs($b)->postJson("/api/jobs/$id/stage", ['stage' => 'washing'])->assertForbidden();
    }

    public function test_branches_are_separate(): void
    {
        $b2 = Branch::create(['name' => 'Second']);
        $m2 = $this->staff('manager', '9000000021', $b2);
        $id = $this->checkIn($this->owner)->json('id');
        $this->postJson("/api/jobs/$id/stage", ['stage' => 'ready']);
        $inv = Invoice::first()->id;
        $this->actingAs($m2)->getJson("/api/jobs/$id")->assertNotFound();
        $this->actingAs($m2)->getJson("/api/invoices/$inv")->assertNotFound();
        $this->actingAs($m2)->postJson("/api/invoices/$inv/pay", ['amount' => 1, 'mode' => 'cash'])->assertNotFound();
        $this->assertCount(0, $this->actingAs($m2)->getJson('/api/board')->json('jobs'));
    }

    public function test_manager_cannot_promote_or_edit_managers(): void
    {
        $m = $this->staff('manager', '9000000031');
        $body = ['name' => 'X', 'mobile' => '9000000032', 'role' => 'manager', 'base_salary' => 1, 'shift_start' => '09:00', 'shift_end' => '19:00'];
        $this->actingAs($m)->postJson('/api/staff', $body)->assertStatus(422);
        $this->actingAs($m)->putJson("/api/staff/{$this->owner->id}", $body)->assertForbidden();
        $this->actingAs($m)->postJson('/api/staff', ['role' => 'washer'] + $body)->assertOk();
    }

    public function test_otp_login_and_lockout(): void
    {
        $w = $this->staff('washer', '9000000041');
        $this->postJson('/api/otp', ['mobile' => '9999999999'])->assertOk()->assertExactJson(['via' => 'manager']);
        $this->postJson('/api/otp', ['mobile' => $w->mobile])->assertOk()->assertExactJson(['via' => 'manager']);
        $code = $w->otp()->first()->code;
        $bad = $code === '1111' ? '2222' : '1111';
        $this->postJson('/api/otp/verify', ['mobile' => $w->mobile, 'code' => $bad])->assertStatus(422);
        $row = collect($this->actingAs($this->owner)->getJson('/api/staff')->json('rows'))->firstWhere('id', $w->id);
        $this->assertSame($code, $row['login_code']);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/otp/verify', ['mobile' => $w->mobile, 'code' => $code])->assertOk()->assertJson(['name' => 'Washer']);
        $this->postJson('/api/otp/verify', ['mobile' => $w->mobile, 'code' => $code])->assertStatus(422);
    }

    public function test_public_bill_photos_rating_and_privacy(): void
    {
        Storage::fake('local');
        $id = $this->checkIn($this->owner)->json('id');
        $this->post("/api/jobs/$id/photos", ['photo' => UploadedFile::fake()->image('a.jpg'), 'label' => 'Before'], ['Accept' => 'application/json'])->assertCreated();
        $this->post("/api/jobs/$id/photos", ['photo' => UploadedFile::fake()->create('x.php', 5, 'text/x-php'), 'label' => 'Before'], ['Accept' => 'application/json'])->assertStatus(422);
        $token = JobSheet::first()->public_token;
        $this->app['auth']->forgetGuards();
        $r = $this->getJson("/api/public/bill/$token")->assertOk();
        $this->assertStringNotContainsString('9800000001', $r->getContent());
        $this->get($r['job']['photos'][0]['url'])->assertOk();
        $this->getJson('/api/photos/1')->assertUnauthorized();
        $this->postJson("/api/public/bill/$token/rate", ['stars' => 5])->assertStatus(422);
        $this->getJson('/api/public/bill/wrong-token')->assertNotFound();
        $this->actingAs($this->owner)->postJson("/api/jobs/$id/stage", ['stage' => 'ready'])->assertOk();
        $this->postJson("/api/public/bill/$token/rate", ['stars' => 5])->assertOk();
        $this->get("/api/public/bill/$token/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_attendance_needs_to_be_at_the_shop(): void
    {
        Storage::fake('local');
        Branch::first()->update(['lat' => 28.5921, 'lng' => 77.0460, 'radius_m' => 50]);
        $w = $this->staff('washer', '9000000051');
        $mark = fn ($lat, $dir = 'in') => $this->actingAs($w)->post('/api/staff-app/attendance', ['dir' => $dir, 'lat' => $lat, 'lng' => 77.0460, 'selfie' => UploadedFile::fake()->image('s.jpg')], ['Accept' => 'application/json']);
        $mark(28.6021)->assertStatus(422);
        $mark(28.5921, 'out')->assertStatus(422);
        $mark(28.59215)->assertSuccessful();
        $mark(28.5921)->assertStatus(422);
        $mark(28.5921, 'out')->assertSuccessful();
    }

    public function test_booking_respects_capacity(): void
    {
        Branch::first()->update(['cars_per_hour' => 1]);
        $slot = $this->getJson('/api/public/booking?date='.today()->addDay()->toDateString())->assertOk()->json('slots.0');
        $body = ['branch' => Branch::value('id'), 'name' => 'Neha', 'mobile' => '9800000009', 'vehicle_type' => 'hatch', 'starts_at' => $slot['at']];
        $this->postJson('/api/public/booking', $body)->assertOk();
        $this->postJson('/api/public/booking', $body)->assertStatus(422);
        $this->assertSame(today()->addDay()->toDateString().' 09:00', Appointment::first()->starts_at->format('Y-m-d H:i'));
    }

    public function test_cloud_whatsapp_sends_template_and_hides_token(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $this->actingAs($this->owner)->putJson('/api/settings', ['settings' => ['wa_mode' => 'cloud', 'wa_phone_id' => '123', 'wa_token' => 'tok-secret'], 'templates' => [['key' => 'received', 'body' => 'Hi {name}, job {id}. Thank you!', 'meta_name' => 'vehicle_received', 'language' => 'en']]])
            ->assertOk()->assertDontSee('tok-secret')->assertJsonPath('settings.wa_token_set', true);
        $this->assertStringNotContainsString('tok-secret', (string) \DB::table('settings')->where('key', 'wa_token')->value('value'));
        $this->assertSame('tok-secret', Setting::get('wa_token'));
        $this->checkIn($this->owner)->assertOk();
        $this->app->terminate();
        Http::assertSent(fn ($r) => $r['to'] === '919800000001' && $r['template']['name'] === 'vehicle_received' && $r['template']['components'][0]['parameters'][0]['text'] === 'Ankit');
        $this->assertDatabaseHas('messages', ['template' => 'received', 'status' => 'sent', 'provider_id' => 'wamid.1']);
    }

    public function test_every_report_downloads(): void
    {
        $id = $this->checkIn($this->owner)->json('id');
        $this->postJson("/api/jobs/$id/stage", ['stage' => 'ready']);
        $q = '?from='.today()->startOfMonth()->toDateString().'&to='.today()->toDateString();
        foreach (array_keys(Reports::ALL) as $k) {
            $x = $this->get("/api/reports/$k/xlsx$q")->assertOk();
            $this->assertStringStartsWith('PK', $x->getContent());
            $this->get("/api/reports/$k/pdf$q")->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        foreach (['dashboard', 'reports', 'stock', 'staff', 'amc', 'packages', 'customers', 'customers/'.JobSheet::value('customer_id'), 'appointments?from='.today()->toDateString(), 'alerts', 'search?q=4521', 'salary-sheet', 'invoices/'.Invoice::value('id'), 'messages', 'staff-app/home', 'staff-app/jobs', 'staff-app/earnings', 'staff-app/attendance', 'tickets', 'services', 'lookup/vehicle?number=DL3CAB4521'] as $u) {
            $this->get("/api/$u", ['Accept' => 'application/json'])->assertOk();
        }
    }
}
