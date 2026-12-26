<?php

namespace Tests;

use App\Models\Branch;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected function setUp(): void
    {
        putenv('OWNER_MOBILE=5000000001');
        putenv('OWNER_PASSWORD=secret-pass-1');
        putenv('SEED_DEMO=false');
        $_ENV['OWNER_MOBILE'] = $_SERVER['OWNER_MOBILE'] = '5000000001';
        $_ENV['OWNER_PASSWORD'] = $_SERVER['OWNER_PASSWORD'] = 'secret-pass-1';
        $_ENV['SEED_DEMO'] = $_SERVER['SEED_DEMO'] = 'false';
        parent::setUp();
        BranchContext::set(null);
        $this->seed();
        Setting::put('price_mode', 'list'); // the manual price tests switch it themselves
        $this->owner = User::where('role', 'owner')->first();
    }

    protected function staff(string $role, string $mobile, ?Branch $b = null): User
    {
        return User::create(['branch_id' => ($b ?? Branch::first())->id, 'name' => ucfirst($role), 'mobile' => $mobile, 'role' => $role, 'base_salary' => 26000])->fresh();
    }

    protected function service(string $name): int
    {
        return Service::where('name', $name)->value('id');
    }

    protected function checkIn(User $as, array $more = [])
    {
        return $this->actingAs($as)->postJson('/api/jobs', $more + ['vehicle_number' => 'dl 3c ab 4521', 'vehicle_type' => 'sedan', 'model' => 'Honda City', 'customer_name' => 'Ankit Verma', 'mobile' => '9800000001', 'services' => [$this->service('Foam wash')]]);
    }
}
