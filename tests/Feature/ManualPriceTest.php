<?php

namespace Tests\Feature;

use App\Models\JobSheet;
use App\Models\MessageTemplate;
use App\Models\Service;
use App\Models\Setting;
use App\Services\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualPriceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('price_mode', 'manual');
    }

    private function price(int $job, array $prices)
    {
        return $this->actingAs($this->owner)->putJson("/api/jobs/$job/prices", ['prices' => array_map(fn ($id, $p) => ['service_id' => $id, 'price' => $p], array_keys($prices), $prices)]);
    }

    private function stage(int $job, string $stage)
    {
        return $this->actingAs($this->owner)->postJson("/api/jobs/$job/stage", ['stage' => $stage]);
    }

    public function test_the_amount_typed_at_the_end_is_what_the_customer_pays(): void
    {
        $foam = $this->service('Foam wash');
        Service::whereKey($foam)->update(['price_sedan' => null]); // no list price needed
        $id = $this->checkIn($this->owner)->assertSuccessful()->assertJsonPath('priced', false)->json('id');
        $this->price($id, [$foam => 430])->assertOk()->assertJsonPath('bill.total', 430)->assertJsonPath('invoice', null);
        $j = $this->stage($id, 'ready')->assertOk()->json();
        $this->assertEquals([430, 364.41, 65.59, 'unpaid'], [$j['bill']['total'], round($j['bill']['total'] - $j['bill']['gst'], 2), $j['bill']['gst'], $j['bill']['status']]);
        $this->assertStringContainsString('₹430', collect($j['messages'])->firstWhere('template', 'ready')['body']);

        // Bargained down before paying, then locked once money is in.
        $this->price($id, [$foam => 400])->assertOk()->assertJsonPath('invoice.due', 400);
        $this->assertStringContainsString('₹400', JobSheet::find($id)->messages()->where('template', 'ready')->value('body'));
        $this->postJson('/api/invoices/'.$j['invoice']['id'].'/discount', ['discount' => 50])->assertOk()->assertJsonPath('total', 350)->assertJsonPath('gst_included', true);
        $this->postJson('/api/invoices/'.$j['invoice']['id'].'/pay', ['amount' => 350, 'mode' => 'cash'])->assertOk();
        $this->price($id, [$foam => 100])->assertStatus(422);
        $this->stage($id, 'delivered')->assertOk();
    }

    public function test_ready_without_an_amount_makes_no_bill_and_no_zero_in_the_message(): void
    {
        $foam = $this->service('Foam wash');
        $id = $this->checkIn($this->owner)->json('id');
        $j = $this->stage($id, 'ready')->assertOk()->assertJsonPath('invoice', null)->json();
        $body = collect($j['messages'])->firstWhere('template', 'ready')['body'];
        $this->assertStringNotContainsString('₹', $body);
        $this->assertStringContainsString('is ready', $body);
        $this->assertStringContainsString('/b/', $body);
        $this->stage($id, 'delivered')->assertStatus(422);
        $this->price($id, [$foam => 300])->assertOk()->assertJsonPath('invoice.due', 300);
        $this->stage($id, 'delivered')->assertOk();
    }

    public function test_changing_services_keeps_typed_amounts(): void
    {
        [$foam, $other] = [$this->service('Foam wash'), Service::where('name', '!=', 'Foam wash')->value('id')];
        $id = $this->checkIn($this->owner)->json('id');
        $this->price($id, [$foam => 300]);
        $this->stage($id, 'ready');
        $j = $this->actingAs($this->owner)->putJson("/api/jobs/$id", ['services' => [$foam, $other]])->assertOk()->assertJsonPath('priced', false)->json();
        $this->assertEquals(300, collect($j['services'])->firstWhere('service_id', $foam)['price']);
        $this->postJson('/api/invoices/'.$j['invoice']['id'].'/pay', ['amount' => 300, 'mode' => 'cash'])->assertStatus(422);
        $this->price($id, [$other => 200])->assertOk()->assertJsonPath('invoice.due', 500);
        // One total on a single service: the other is free, not missing.
        $this->price($id, [$foam => 450, $other => 0])->assertOk()->assertJsonPath('priced', true)->assertJsonPath('invoice.due', 450);
        $this->getJson('/api/board')->assertOk()->assertJsonPath('jobs.0.priced', true);
    }

    public function test_washers_cannot_set_the_amount_and_booking_page_hides_prices(): void
    {
        $id = $this->checkIn($this->owner)->json('id');
        $w = $this->staff('washer', '9000000011');
        JobSheet::whereKey($id)->update(['washer_id' => $w->id]);
        $this->actingAs($w)->putJson("/api/jobs/$id/prices", ['prices' => [['service_id' => $this->service('Foam wash'), 'price' => 1]]])->assertForbidden();
        $r = $this->getJson('/api/public/booking')->assertOk()->assertJsonPath('show_prices', false)->json();
        $this->assertArrayNotHasKey('price_sedan', $r['services'][0]);
    }

    public function test_shop_picture_shows_in_whatsapp_previews(): void
    {
        Storage::fake('local');
        $this->get('/book')->assertOk()->assertSee('/icons/icon-512.png');
        $this->actingAs($this->owner)->post('/api/settings/image/logo', ['image' => UploadedFile::fake()->image('l.png', 300, 200)], ['Accept' => 'application/json'])->assertOk();
        $this->get('/book')->assertSee('/shop/logo-wide.jpg?v=', false);
        $this->post('/api/settings/image/photo', ['image' => UploadedFile::fake()->image('p.jpg', 1600, 900)], ['Accept' => 'application/json'])->assertOk();
        $id = $this->checkIn($this->owner)->json('id');
        $this->get('/b/'.JobSheet::find($id)->public_token)->assertSee('/shop/photo-wide.jpg?v=', false);
        $r = $this->get('/shop/photo-wide.jpg')->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->assertSame([1200, 630], array_slice(getimagesizefromstring($r->streamedContent()), 0, 2));
        $this->get('/shop/secret.txt')->assertDontSee('secret');
        $this->post('/api/settings/image/logo', ['image' => UploadedFile::fake()->create('x.php', 5)], ['Accept' => 'application/json'])->assertStatus(422);
        $this->delete('/api/settings/image/photo')->assertOk();
        $this->get('/shop/photo-wide.jpg')->assertNotFound();
        $w = $this->staff('washer', '9000000012');
        $this->actingAs($w)->deleteJson('/api/settings/image/logo')->assertForbidden();
    }

    public function test_every_customer_message_has_the_link(): void
    {
        foreach (MessageTemplate::where('key', '!=', 'otp')->get() as $t) {
            $this->assertStringContainsString('{link}', $t->body, $t->key);
        }
        $this->assertSame('Ready. See: x', WhatsApp::render('Ready. Bill: ₹{amt}. See: {link}', ['amt' => null, 'link' => 'x']));
    }
}
