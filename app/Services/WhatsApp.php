<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Every customer message goes through here and is logged in `messages`.
 *
 * link mode:  the message waits as "pending" and staff send it with one tap from their own WhatsApp.
 * cloud mode: it is sent through Meta's WhatsApp Cloud API with the approved template.
 */
class WhatsApp
{
    /** Messages a customer can opt out of. */
    private const MARKETING = ['next_visit', 'package_low', 'broadcast'];

    public static function intl(string $mobile): string
    {
        $d = preg_replace('/\D/', '', $mobile);

        return strlen($d) === 10 ? '91'.$d : $d;
    }

    public static function render(string $body, array $vars): string
    {
        if (array_key_exists('amt', $vars) && $vars['amt'] === null) { // amount not decided yet: leave out the sentence about it
            $body = preg_replace('/(?<=[.!?✨]|^)(?:(?!\{link\})[^.!?✨\n])*\{amt\}(?:(?!\{link\})[^.!?✨\n])*[.!?]?/u', '', $body);
        }

        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), $body);
    }

    /** @param array $links message columns: job_sheet_id, invoice_id, vehicle_id, user_id, branch_id, body */
    public static function queue(string $key, Customer $customer, array $vars, array $links = []): ?Message
    {
        if ($customer->wa_opt_out && in_array($key, self::MARKETING, true)) {
            return null;
        }
        $tpl = MessageTemplate::where('key', $key)->first();
        $body = $links['body'] ?? $tpl?->body ?? MessageTemplate::DEFAULTS[$key][1] ?? '';
        unset($links['body']);
        preg_match_all('/\{(\w+)\}/', $body, $m);
        $vars += ['name' => strtok($customer->name, ' ') ?: $customer->name, 'shop' => Setting::get('business_name'), 'link' => url('/book')];

        $msg = Message::create($links + [
            'branch_id' => BranchContext::id(), 'customer_id' => $customer->id, 'mobile' => $customer->mobile, 'template' => $key,
            'body' => self::render($body, $vars),
            'params' => array_map(fn ($k) => (string) ($vars[$k] ?? ($k === 'amt' ? 'to be confirmed at pickup' : '')), $m[1]),
        ]);
        if (self::cloudReady() && $tpl?->meta_name) {
            $id = $msg->id;
            dispatch(fn () => self::deliver(Message::find($id)))->afterResponse();
        }

        return $msg;
    }

    /** Login code for staff. The code itself is not kept in the message log. */
    public static function otp(User $u, string $code): void
    {
        $msg = Message::create(['branch_id' => $u->branch_id, 'user_id' => $u->id, 'mobile' => $u->mobile, 'template' => 'otp', 'body' => 'Staff login OTP', 'status' => 'pending']);
        dispatch(function () use ($msg, $code) {
            $msg->params = [$code];
            self::deliver($msg);
            $msg->update(['params' => null]);
        })->afterResponse();
    }

    public static function cloudReady(): bool
    {
        return Setting::get('wa_mode') === 'cloud' && Setting::get('wa_phone_id') !== '' && Setting::get('wa_token') !== '';
    }

    /** Sends one logged message through the Cloud API and records the outcome. */
    public static function deliver(?Message $msg): void
    {
        if (! $msg || $msg->status === 'sent') {
            return;
        }
        $tpl = MessageTemplate::where('key', $msg->template)->first();
        if (! $tpl?->meta_name) {
            $msg->update(['status' => 'failed', 'error' => 'Is template ka approved Meta template name Settings me nahi hai.']);

            return;
        }
        // Meta rejects line breaks, tabs and long runs of spaces inside a parameter.
        $params = array_map(fn ($p) => ['type' => 'text', 'text' => preg_replace('/\s+/', ' ', $p) ?: '-'], $msg->params ?? []);
        $components = $params ? [['type' => 'body', 'parameters' => $params]] : [];
        if ($msg->template !== 'otp' && Setting::get('wa_header') === '1' && ($image = ShopImage::preview())) {
            array_unshift($components, ['type' => 'header', 'parameters' => [['type' => 'image', 'image' => ['link' => $image]]]]);
        }
        if ($msg->template === 'otp') { // authentication templates repeat the code in the copy button
            $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [$params[0]]];
        }
        try {
            $r = Http::withToken(Setting::get('wa_token'))->timeout(15)->post(
                'https://graph.facebook.com/'.Setting::get('wa_version').'/'.Setting::get('wa_phone_id').'/messages',
                ['messaging_product' => 'whatsapp', 'to' => self::intl($msg->mobile), 'type' => 'template',
                    'template' => ['name' => $tpl->meta_name, 'language' => ['code' => $tpl->language], 'components' => $components]]
            );
            if ($r->successful()) {
                $msg->update(['provider_id' => $r->json('messages.0.id')]);
                self::markSent($msg);
            } else {
                $msg->update(['status' => 'failed', 'error' => mb_substr($r->json('error.message') ?? 'HTTP '.$r->status(), 0, 500)]);
            }
        } catch (Throwable $e) {
            $msg->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
        }
    }

    public static function markSent(Message $msg): void
    {
        $photos = 0;
        if ($msg->job_sheet_id) { // the message carries the link on which the photos are visible
            $photos = Photo::where('photoable_type', 'App\Models\JobSheet')->where('photoable_id', $msg->job_sheet_id)
                ->whereNull('shared_at')->update(['shared_at' => now()]);
        }
        $msg->update(['status' => 'sent', 'error' => null, 'sent_at' => now(), 'photos' => $photos]);
        if ($msg->invoice_id && ($inv = Invoice::withoutGlobalScopes()->find($msg->invoice_id))) {
            $inv->markSent('whatsapp');
        }
    }
}
