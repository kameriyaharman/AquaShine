<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    public const DEFAULTS = [
        'business_name' => 'BeuniqueS2 Car Wash', 'gstin' => '', 'phone' => '', 'upi_id' => '',
        'gst_rate' => '18', 'gst_mode' => 'exclusive', // exclusive | inclusive
        'price_mode' => 'manual', // manual = staff type what the customer pays at the end, list = price list by vehicle type
        'wa_image' => 'photo', // photo | logo: the picture shown with WhatsApp messages
        'wa_header' => '0', // 1 = the approved Meta templates have an image header
        'google_review' => '', 'instagram' => '', 'facebook' => '',
        'incentive_wash' => '25', 'incentive_detailing' => '150', 'incentive_qc' => '0', 'work_days' => '26', 'late_grace_min' => '15', 'payout_day' => '1',
        'wa_mode' => 'link', // link = staff taps send in WhatsApp, cloud = Meta WhatsApp Cloud API
        'wa_phone_id' => '', 'wa_token' => '', 'wa_version' => 'v26.0', 'reminders_on' => '1',
        'support_phone' => '', 'support_email' => '',
    ];

    public const SECRET = ['wa_token'];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    public static function get(string $key): string
    {
        $v = static::query()->whereKey($key)->value('value');
        if ($v === null || $v === '') {
            return $v ?? self::DEFAULTS[$key] ?? '';
        }

        return in_array($key, self::SECRET, true) ? Crypt::decryptString($v) : $v;
    }

    public static function put(string $key, ?string $value): void
    {
        $value = (string) $value;
        if ($value !== '' && in_array($key, self::SECRET, true)) {
            $value = Crypt::encryptString($value);
        }
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** All settings, with secrets reduced to "is it set". */
    public static function forClient(): array
    {
        $all = static::pluck('value', 'key')->all() + self::DEFAULTS;
        foreach (self::SECRET as $s) {
            $all[$s.'_set'] = $all[$s] !== '';
            unset($all[$s]);
        }

        return $all;
    }
}
