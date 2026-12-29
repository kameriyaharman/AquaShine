<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    /** key => [title, text]. No emojis: some WhatsApp apps show them as "�" when the text comes from a link. */
    public const DEFAULTS = [
        'received' => ['Vehicle received', 'Hi {name}, your {car} ({plate}) has been received at {shop}. Job {id}: {services}. Expected ready: {time}. Live status and photos: {link} Thank you!'],
        'ready' => ['Vehicle ready', 'Hi {name}, your {car} ({plate}) is ready. Bill: ₹{amt}. Photos, UPI payment, invoice and review link: {link} Thank you!'],
        'photos' => ['Photos', 'Hi {name}, here are the latest photos of your {car} ({plate}): {link} Thank you!'],
        'invoice' => ['Bill', 'Hi {name}, your bill {id} of ₹{amt} is here: {link} Thank you!'],
        'next_visit' => ['Next visit', 'Hi {name}, time for the next wash of your {car}! Due on {date}. Book your slot: {link} See you soon!'],
        'package_low' => ['Package low', 'Hi {name}, only {n} washes left in your {package}, valid till {date}. Book your next wash: {link} Thank you!'],
        'reschedule' => ['Missed appointment', 'Hi {name}, we missed you at your appointment. Pick a new slot here: {link} See you soon!'],
        'broadcast' => ['Broadcast', 'Hi {name}, {message} Book here: {link} Thank you!'],
        'otp' => ['Staff login OTP', '{code} is your verification code.'],
    ];

    protected $guarded = [];

    /** Templates that are already there, edited or not, stay as they are. */
    public static function addMissing(): void
    {
        foreach (self::DEFAULTS as $key => [$title, $body]) {
            static::firstOrCreate(['key' => $key], ['title' => $title, 'body' => $body]);
        }
    }
}
