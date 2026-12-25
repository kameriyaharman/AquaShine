<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClearDemoTest extends TestCase
{
    public function test_only_sample_data_can_be_cleared_and_only_with_the_password(): void
    {
        Storage::fake();
        $owner = User::where('role', 'owner')->first();
        $owner->update(['password' => 'right-pass']);
        Customer::create(['name' => 'A', 'mobile' => '5111111111']);
        $this->actingAs($owner)->postJson('/api/settings/clear-demo', ['password' => 'right-pass'])->assertStatus(422);
        $this->assertSame(1, Customer::count());

        Setting::put('demo', '1');
        $this->postJson('/api/settings/clear-demo', ['password' => 'wrong'])->assertStatus(422);
        $this->assertSame(1, Customer::count());
        $this->postJson('/api/settings/clear-demo', ['password' => 'right-pass'])->assertOk()->assertJson(['demo' => false]);
        $this->assertSame(0, Customer::count());
        $this->assertTrue(User::whereKey($owner->id)->exists());
    }
}
