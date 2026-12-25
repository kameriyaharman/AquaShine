<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ClearDemo extends Command
{
    protected $signature = 'crm:clear-demo {--force : Do not ask}';

    protected $description = 'Remove the sample data and start with an empty shop (keeps owner, services, packages, templates)';

    private const TABLES = ['ticket_messages', 'tickets', 'staff_requests', 'attendances', 'messages', 'appointments', 'ratings', 'payments', 'invoice_lines', 'invoices', 'amc_visits', 'amc_contracts',
        'expenses', 'stock_moves', 'job_products', 'service_stock_item', 'stock_items', 'photos', 'job_stage_logs', 'job_services', 'job_sheets', 'customer_package_items', 'customer_packages', 'vehicles', 'customers', 'counters'];

    public function handle(): int
    {
        if (! Setting::whereKey('demo')->where('value', '1')->exists()) {
            $this->error('This shop has no sample data, so nothing was removed.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('This deletes ALL jobs, bills, customers and staff, including any you added yourself. Continue?')) {
            return self::FAILURE;
        }
        Schema::disableForeignKeyConstraints();
        foreach (self::TABLES as $t) {
            DB::table($t)->delete();
        }
        Schema::enableForeignKeyConstraints();
        User::where('role', '!=', 'owner')->delete();
        // Kept as 0 so that a later deploy with SEED_DEMO=true does not fill the shop again.
        Setting::put('demo', '0');
        Branch::where('phone', '5000000000')->update(['phone' => null, 'address' => null]);
        Setting::whereIn('key', ['gstin', 'upi_id', 'google_review', 'instagram', 'facebook', 'incentive_qc'])->delete();
        Storage::deleteDirectory('photos');
        Storage::deleteDirectory('selfies');
        $this->info('Sample data removed.');

        return self::SUCCESS;
    }
}
