<?php

namespace App\Console\Commands;

use App\Http\Controllers\AppointmentController;
use App\Models\AmcVisit;
use App\Models\Appointment;
use App\Models\CustomerPackage;
use App\Models\JobSheet;
use App\Models\LoginOtp;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Vehicle;
use App\Services\WhatsApp;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'crm:reminders';

    protected $description = 'Daily reminders: next visit, package running low, missed appointments';

    public function handle(): int
    {
        LoginOtp::where('expires_at', '<', now())->delete();
        AmcVisit::where('status', 'scheduled')->where('visit_at', '<', today())->update(['status' => 'missed']);
        $on = Setting::get('reminders_on') === '1';

        foreach (Appointment::with('customer')->where('status', 'booked')->where('starts_at', '<', now()->subHours(2))->get() as $a) {
            $a->update(['status' => 'missed']);
            if ($on && $a->customer && $a->starts_at->gt(now()->subDays(3))) {
                WhatsApp::queue('reschedule', $a->customer, ['link' => url('/book?r='.$a->public_token)], ['branch_id' => $a->branch_id]);
            }
        }
        if (! $on) {
            return self::SUCCESS;
        }

        $n = 0;
        // One reminder per visit, from a day before it is due until a week after.
        foreach (Vehicle::with('customer')->whereNotNull('last_visit_at')->whereBetween('next_due_at', [today()->subDays(7), today()->addDay()])->get() as $v) {
            $done = Message::where('vehicle_id', $v->id)->where('template', 'next_visit')->where('created_at', '>', $v->last_visit_at)->exists()
                || Appointment::where('vehicle_number', $v->number)->where('status', 'booked')->where('starts_at', '>=', today())->exists();
            if (! $done) {
                $branch = JobSheet::where('vehicle_id', $v->id)->latest('id')->value('branch_id');
                $n += AppointmentController::nextVisitMessage($v, null, $branch) ? 1 : 0;
            }
        }
        // Weekly nudge while one wash is left or the pack is about to expire.
        foreach (CustomerPackage::with('customer', 'package', 'items')->live()->get()->filter(fn ($p) => $p->left() !== null && $p->status() === 'Renewal due') as $p) {
            if (! Message::where('customer_id', $p->customer_id)->where('template', 'package_low')->where('created_at', '>', now()->subDays(7))->exists()) {
                $branch = JobSheet::where('customer_id', $p->customer_id)->latest('id')->value('branch_id');
                $n += WhatsApp::queue('package_low', $p->customer, ['n' => $p->left(), 'package' => $p->package->name, 'date' => $p->expires_on->format('d M')], ['branch_id' => $branch]) ? 1 : 0;
            }
        }
        $this->info("$n reminders queued.");

        return self::SUCCESS;
    }
}
