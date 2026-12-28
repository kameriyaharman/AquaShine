<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function make(string $name, Closure $cb): void
    {
        Schema::create($name, function (Blueprint $t) use ($cb) {
            $t->id();
            $cb($t);
            $t->timestamps();
        });
    }

    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
        });
        Schema::create('counters', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->unsignedBigInteger('value');
        });

        $this->make('message_templates', function ($t) {
            $t->string('key')->unique();
            $t->string('title');
            $t->text('body');
            $t->string('meta_name')->nullable(); // approved template name in Meta Business
            $t->string('language', 10)->default('en');
        });

        $this->make('customers', function ($t) {
            $t->string('name');
            $t->string('mobile', 15)->unique();
            $t->string('email')->nullable();
            $t->string('type', 10)->default('individual'); // individual, b2b
            $t->json('tags')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('wa_opt_out')->default(false);
        });

        $this->make('vehicles', function ($t) {
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('number', 15)->unique(); // stored without spaces
            $t->string('type', 10)->default('sedan'); // hatch, sedan, suv, bike
            $t->string('model')->nullable();
            $t->string('color', 40)->nullable();
            $t->dateTime('last_visit_at')->nullable();
            $t->date('next_due_at')->nullable()->index();
        });

        $this->make('services', function ($t) {
            $t->string('name');
            $t->string('category', 12)->default('wash'); // wash, detailing
            foreach (['hatch', 'sedan', 'suv', 'bike'] as $v) {
                $t->decimal('price_'.$v, 10, 2)->nullable();
            }
            $t->unsignedInteger('minutes')->nullable();
            $t->unsignedInteger('remind_days')->default(15);
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('active')->default(true);
        });

        $this->make('packages', function ($t) {
            $t->string('name');
            $t->string('tier', 12); // silver, gold, platinum, bike
            $t->decimal('price', 10, 2);
            $t->boolean('monthly')->default(false);
            $t->unsignedInteger('validity_days');
            $t->string('vehicle_class', 5)->default('car'); // car, bike
            $t->boolean('active')->default(true);
        });
        $this->make('package_items', function ($t) {
            $t->foreignId('package_id')->constrained()->cascadeOnDelete();
            $t->foreignId('service_id')->constrained();
            $t->unsignedInteger('qty')->nullable(); // null = unlimited
        });

        $this->make('customer_packages', function ($t) {
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('package_id')->constrained();
            $t->date('bought_on');
            $t->date('expires_on')->index();
            $t->decimal('price', 10, 2);
        });
        $this->make('customer_package_items', function ($t) {
            $t->foreignId('customer_package_id')->constrained()->cascadeOnDelete();
            $t->foreignId('service_id')->constrained();
            $t->unsignedInteger('qty')->nullable();
            $t->unsignedInteger('used')->default(0);
        });

        $this->make('job_sheets', function ($t) {
            $t->foreignId('branch_id')->constrained();
            $t->unsignedBigInteger('number')->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('vehicle_id')->constrained();
            $t->string('stage', 12)->default('received')->index();
            $t->dateTime('stage_at');
            $t->dateTime('received_at')->nullable()->index();
            $t->dateTime('ready_at')->nullable();
            $t->dateTime('delivered_at')->nullable();
            $t->unsignedTinyInteger('bay')->nullable();
            $t->foreignId('washer_id')->nullable()->constrained('users');
            $t->foreignId('qc_by')->nullable()->constrained('users');
            $t->dateTime('promise_at')->nullable();
            $t->unsignedInteger('km')->nullable();
            $t->string('fuel', 20)->nullable();
            $t->string('belongings')->nullable();
            $t->json('damages')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('use_package')->default(false);
            $t->json('checklist')->nullable();
            $t->json('qc_checklist')->nullable();
            $t->decimal('incentive', 10, 2)->default(0);
            $t->boolean('stock_deducted')->default(false);
            $t->string('public_token', 40)->unique();
            $t->foreignId('created_by')->nullable()->constrained('users');
        });
        $this->make('job_services', function ($t) {
            $t->foreignId('job_sheet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('service_id')->constrained();
            $t->string('name');
            $t->decimal('price', 10, 2);
            $t->foreignId('customer_package_item_id')->nullable()->constrained();
        });
        $this->make('job_stage_logs', function ($t) {
            $t->foreignId('job_sheet_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 12);
            $t->dateTime('at');
            $t->foreignId('user_id')->nullable()->constrained();
        });

        $this->make('photos', function ($t) {
            $t->morphs('photoable');
            $t->string('label', 40);
            $t->string('path');
            $t->dateTime('shared_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
        });

        $this->make('stock_items', function ($t) {
            $t->foreignId('branch_id')->constrained();
            $t->string('name');
            $t->string('unit', 10);          // L, kg, pc, kit
            $t->string('use_unit', 10);      // ml, g, pc, kit
            $t->unsignedInteger('factor')->default(1); // use_units in one unit
            $t->decimal('stock', 12, 4)->default(0);
            $t->decimal('use_per_job', 10, 3)->default(0); // in use_unit
            $t->decimal('cost_per_unit', 10, 2)->default(0);
            $t->decimal('reorder_level', 12, 4)->default(0);
        });
        Schema::create('service_stock_item', function (Blueprint $t) {
            $t->foreignId('service_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $t->primary(['service_id', 'stock_item_id']);
        });
        $this->make('job_products', function ($t) {
            $t->foreignId('job_sheet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained();
            $t->decimal('qty', 10, 3); // in use_unit
            $t->decimal('cost', 10, 2);
        });
        $this->make('stock_moves', function ($t) {
            $t->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_sheet_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 10); // purchase, use, adjust
            $t->decimal('qty', 12, 4); // signed, in unit
            $t->decimal('cost', 10, 2)->default(0);
            $t->date('date')->index();
            $t->string('supplier')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
        });
        $this->make('expenses', function ($t) {
            $t->foreignId('branch_id')->constrained();
            $t->string('head', 40);
            $t->decimal('amount', 10, 2);
            $t->date('date')->index();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
        });

        $this->make('amc_contracts', function ($t) {
            $t->foreignId('branch_id')->constrained();
            $t->unsignedInteger('number')->unique();
            $t->foreignId('customer_id')->constrained();
            $t->string('plan');
            $t->unsignedInteger('vehicles')->default(1);
            $t->string('frequency', 12); // weekly, fortnightly, monthly
            $t->date('starts_on');
            $t->date('ends_on')->index();
            $t->decimal('value', 12, 2);
            $t->string('billing', 12)->default('quarterly'); // monthly, quarterly, yearly
            $t->string('sla')->default('Same day');
            $t->string('kit')->nullable();
            $t->json('team')->nullable(); // user ids
        });
        $this->make('amc_visits', function ($t) {
            $t->foreignId('amc_contract_id')->constrained()->cascadeOnDelete();
            $t->dateTime('visit_at')->index();
            $t->string('status', 12)->default('scheduled'); // scheduled, done, missed
            $t->unsignedInteger('cars_done')->nullable();
            $t->unsignedInteger('cars_absent')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
        });

        $this->make('invoices', function ($t) {
            $t->foreignId('branch_id')->constrained();
            $t->unsignedBigInteger('number')->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('job_sheet_id')->nullable()->unique()->constrained();
            $t->foreignId('customer_package_id')->nullable()->constrained();
            $t->foreignId('amc_contract_id')->nullable()->constrained();
            $t->string('kind', 10); // job, package, amc, other
            $t->date('date')->index();
            $t->decimal('subtotal', 12, 2);
            $t->decimal('package_discount', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('taxable', 12, 2);
            $t->decimal('gst_rate', 5, 2);
            $t->decimal('gst', 12, 2);
            $t->decimal('round_off', 6, 2)->default(0);
            $t->decimal('total', 12, 2);
            $t->decimal('paid', 12, 2)->default(0);
            $t->string('status', 10)->default('unpaid'); // unpaid, partial, paid
            $t->json('sent_via')->nullable();
            $t->dateTime('review_clicked_at')->nullable();
            $t->string('public_token', 40)->unique();
        });
        $this->make('invoice_lines', function ($t) {
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->decimal('amount', 12, 2);
        });
        $this->make('payments', function ($t) {
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->decimal('amount', 12, 2);
            $t->string('mode', 10); // upi, cash, card, bank
            $t->dateTime('paid_at')->index();
            $t->foreignId('user_id')->nullable()->constrained();
        });
        $this->make('ratings', function ($t) {
            $t->foreignId('job_sheet_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('stars');
            $t->string('comment', 500)->nullable();
        });

        $this->make('appointments', function ($t) {
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('customer_id')->nullable()->constrained();
            $t->foreignId('service_id')->nullable()->constrained();
            $t->string('name');
            $t->string('mobile', 15);
            $t->string('vehicle_number', 15)->nullable();
            $t->string('vehicle_model')->nullable();
            $t->string('vehicle_type', 10)->default('sedan');
            $t->unsignedInteger('cars')->default(1);
            $t->dateTime('starts_at')->index();
            $t->string('status', 12)->default('booked'); // booked, arrived, missed, cancelled
            $t->string('source', 10)->default('crm'); // crm, link, app
            $t->foreignId('job_sheet_id')->nullable()->constrained()->nullOnDelete();
            $t->string('public_token', 40)->unique();
        });

        $this->make('messages', function ($t) {
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('job_sheet_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('mobile', 15);
            $t->string('template', 30)->index();
            $t->text('body');
            $t->json('params')->nullable();
            $t->string('status', 10)->default('pending')->index(); // pending, sent, failed, skipped
            $t->string('error', 500)->nullable();
            $t->string('provider_id')->nullable();
            $t->unsignedInteger('photos')->default(0);
            $t->dateTime('sent_at')->nullable()->index();
        });

        $this->make('attendances', function ($t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->string('status', 10); // present, late, leave
            foreach (['in', 'out'] as $d) {
                $t->dateTime($d.'_at')->nullable();
                $t->decimal($d.'_lat', 10, 7)->nullable();
                $t->decimal($d.'_lng', 10, 7)->nullable();
                $t->unsignedInteger($d.'_distance')->nullable();
                $t->string($d.'_selfie')->nullable();
            }
            $t->unique(['user_id', 'date']);
        });
        $this->make('staff_requests', function ($t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10); // leave, advance
            $t->date('from_date');
            $t->date('to_date')->nullable();
            $t->decimal('amount', 10, 2)->nullable();
            $t->string('reason')->nullable();
            $t->string('status', 10)->default('pending'); // pending, approved, rejected
            $t->foreignId('decided_by')->nullable()->constrained('users');
        });

        $this->make('tickets', function ($t) {
            $t->foreignId('user_id')->constrained();
            $t->string('subject');
            $t->string('status', 10)->default('open');
        });
        $this->make('ticket_messages', function ($t) {
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->text('body');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['ticket_messages', 'tickets', 'staff_requests', 'attendances', 'messages', 'appointments', 'ratings', 'payments',
            'invoice_lines', 'invoices', 'amc_visits', 'amc_contracts', 'expenses', 'stock_moves', 'job_products', 'service_stock_item',
            'stock_items', 'photos', 'job_stage_logs', 'job_services', 'job_sheets', 'customer_package_items', 'customer_packages',
            'package_items', 'packages', 'services', 'vehicles', 'customers', 'message_templates', 'counters', 'settings'] as $x) {
            Schema::dropIfExists($x);
        }
        Schema::enableForeignKeyConstraints();
    }
};
