<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\MessageTemplate;
use App\Models\Package;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Safe to run on every deploy: it only adds what is missing. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::first() ?? Branch::create(['name' => 'Main branch']);

        if (! User::where('role', 'owner')->exists()) {
            [$mobile, $pass] = [(string) env('OWNER_MOBILE'), (string) env('OWNER_PASSWORD')];
            if (! preg_match('/^\d{10}$/', $mobile) || strlen($pass) < 8) {
                throw new \RuntimeException('Set OWNER_MOBILE (10 digits) and OWNER_PASSWORD (8+ characters) in .env, then run: php artisan db:seed');
            }
            User::create(['branch_id' => $branch->id, 'name' => env('OWNER_NAME') ?: 'Owner', 'mobile' => $mobile, 'password' => $pass, 'role' => 'owner', 'job_title' => 'Owner']);
        }

        foreach ([
            ['received', 'Vehicle received', 'Hi {name} 👋 Your {car} ({plate}) has been received at {shop}. Job {id}: {services}. Expected ready: {time}. Live status and photos: {link} Thank you!'],
            ['ready', 'Vehicle ready', 'Hi {name}, your {car} ({plate}) is ready ✨ Bill: ₹{amt}. Photos, UPI payment, invoice and review link: {link} Thank you!'],
            ['photos', 'Photos', 'Hi {name}, here are the latest photos of your {car} ({plate}): {link} Thank you!'],
            ['invoice', 'Bill', 'Hi {name}, your bill {id} of ₹{amt} is here: {link} Thank you!'],
            ['next_visit', 'Next visit', 'Hi {name}, time for the next wash of your {car}! Due on {date}. Book your slot: {link} See you soon!'],
            ['package_low', 'Package low', 'Hi {name}, only {n} washes left in your {package}, valid till {date}. Book your next wash: {link} Thank you!'],
            ['reschedule', 'Missed appointment', 'Hi {name}, we missed you at your appointment. Pick a new slot here: {link} See you soon!'],
            ['broadcast', 'Broadcast', 'Hi {name}, {message} Book here: {link} Thank you!'],
            ['otp', 'Staff login OTP', '{code} is your verification code.'],
        ] as [$key, $title, $body]) {
            MessageTemplate::firstOrCreate(['key' => $key], ['title' => $title, 'body' => $body]);
        }

        if (! Service::exists()) {
            foreach ([ // name, category, hatch, sedan, suv, bike, minutes, remind after days
                ['Foam wash', 'wash', 399, 499, 599, 149, 30, 15], ['Interior vacuum', 'wash', 249, 299, 399, null, 20, 15],
                ['Wax polish', 'detailing', 799, 899, 1099, 299, 45, 30], ['Ceramic coating', 'detailing', 6999, 7999, 9999, 2499, 1440, 90],
                ['Engine bay clean', 'wash', 349, 399, 499, 199, 30, 60], ['Tyre polish', 'wash', 129, 149, 179, 79, 10, 15],
                ['Full detailing', 'detailing', 2499, 2999, 3999, 999, 240, 60],
            ] as $i => [$n, $c, $h, $s, $u, $b, $m, $d]) {
                Service::create(['name' => $n, 'category' => $c, 'price_hatch' => $h, 'price_sedan' => $s, 'price_suv' => $u, 'price_bike' => $b, 'minutes' => $m, 'remind_days' => $d, 'sort' => $i]);
            }
        }

        if (! Package::exists()) {
            $s = Service::pluck('id', 'name');
            foreach ([
                ['Silver Pack', 'silver', 2199, false, 60, 'car', ['Foam wash' => 5]], ['Gold Pack', 'gold', 4499, false, 120, 'car', ['Foam wash' => 10, 'Interior vacuum' => 2]],
                ['Platinum Monthly', 'platinum', 2999, true, 30, 'car', ['Foam wash' => null, 'Full detailing' => 1]], ['Bike Pack', 'bike', 699, false, 90, 'bike', ['Foam wash' => 8]],
            ] as [$n, $t, $p, $mo, $v, $c, $items]) {
                $pk = Package::create(['name' => $n, 'tier' => $t, 'price' => $p, 'monthly' => $mo, 'validity_days' => $v, 'vehicle_class' => $c]);
                foreach ($items as $name => $qty) {
                    if (isset($s[$name])) {
                        $pk->items()->create(['service_id' => $s[$name], 'qty' => $qty]);
                    }
                }
            }
        }

        if (filter_var(env('SEED_DEMO'), FILTER_VALIDATE_BOOL)) {
            $this->call(DemoSeeder::class);
        }
    }
}
