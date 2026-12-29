<?php

use App\Models\Invoice;
use App\Models\JobSheet;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Setting;
use App\Services\JobFlow;
use App\Services\WhatsApp;
use Illuminate\Database\Migrations\Migration;

/** The hosting runs migrations but not the seeder, so a shop there could have no templates and its messages came out empty. */
return new class extends Migration
{
    private const OLD = [
        'received' => 'Hi {name} 👋 Your {car} ({plate}) has been received at {shop}. Job {id}: {services}. Expected ready: {time}. Live status and photos: {link} Thank you!',
        'ready' => 'Hi {name}, your {car} ({plate}) is ready ✨ Bill: ₹{amt}. Photos, UPI payment, invoice and review link: {link} Thank you!',
    ];

    public function up(): void
    {
        MessageTemplate::addMissing();

        // Emojis reach some customers as "�". Compared in PHP, because MySQL treats different emojis as equal. Edited or Meta-approved texts stay.
        foreach (MessageTemplate::whereIn('key', array_keys(self::OLD))->whereNull('meta_name')->get() as $t) {
            if ($t->body === self::OLD[$t->key]) {
                $t->update(['body' => MessageTemplate::DEFAULTS[$t->key][1]]);
            }
        }

        foreach (Message::with('customer')->where('status', 'pending')->where('template', '!=', 'otp')->get() as $m) {
            $body = $m->body === '' ? $this->write($m) : str_replace([' 👋 Your ', ' is ready ✨ '], [', your ', ' is ready. '], $m->body);
            if ($body !== null && $body !== $m->body) {
                $m->update(['body' => $body]);
            }
        }
    }

    /** Text for a waiting job or bill message that was saved empty. Null when what it said can't be known. */
    private function write(Message $m): ?string
    {
        $job = $m->job_sheet_id ? JobSheet::withoutGlobalScopes()->find($m->job_sheet_id) : null;
        $inv = $m->invoice_id ? Invoice::withoutGlobalScopes()->find($m->invoice_id) : null;
        if (! $m->customer) {
            return null;
        }
        if (in_array($m->template, ['received', 'ready', 'photos'], true) && $job?->vehicle) {
            $vars = JobFlow::vars($job) + ['amt' => $inv ? number_format($inv->due() ?: $inv->total) : null];
        } elseif ($m->template === 'invoice' && $inv) {
            $vars = ['id' => $inv->code(), 'amt' => number_format($inv->total), 'link' => url('/b/'.$inv->public_token)];
        } else {
            return null;
        }
        $vars += ['name' => strtok($m->customer->name, ' ') ?: $m->customer->name, 'shop' => Setting::get('business_name')];

        return WhatsApp::render(MessageTemplate::where('key', $m->template)->value('body'), $vars);
    }

    public function down(): void {}
};
