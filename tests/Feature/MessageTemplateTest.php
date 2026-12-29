<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\MessageTemplate;
use Tests\TestCase;

class MessageTemplateTest extends TestCase
{
    private function migrateAgain(): void
    {
        (require database_path('migrations/2026_12_29_000000_add_missing_message_templates.php'))->up();
    }

    public function test_a_shop_without_templates_still_writes_messages(): void
    {
        MessageTemplate::query()->delete();
        $this->checkIn($this->owner)->assertSuccessful();
        $this->assertStringContainsString('Hi Ankit, your Honda City', Message::first()->body);
    }

    public function test_migration_brings_templates_back_and_fills_waiting_empty_messages(): void
    {
        $id = $this->checkIn($this->owner)->json('id');
        $this->postJson("/api/jobs/$id/stage", ['stage' => 'ready'])->assertOk();
        $want = Message::orderBy('id')->pluck('body')->all();
        $this->assertCount(2, $want);
        Message::query()->update(['body' => '']);
        MessageTemplate::query()->delete();

        $this->migrateAgain();

        $this->assertSame($want, Message::orderBy('id')->pluck('body')->all());
        $this->assertCount(9, $this->getJson('/api/settings')->assertOk()->json('templates'));
    }

    public function test_migration_keeps_edited_templates_and_removes_only_the_default_emojis(): void
    {
        $old = 'Hi {name}, your {car} ({plate}) is ready ✨ Bill: ₹{amt}. Photos, UPI payment, invoice and review link: {link} Thank you!';
        MessageTemplate::where('key', 'ready')->update(['body' => $old]);
        MessageTemplate::where('key', 'received')->update(['body' => 'Namaste {name} 👋 {link}']);
        $this->migrateAgain();
        $this->assertSame(MessageTemplate::DEFAULTS['ready'][1], MessageTemplate::where('key', 'ready')->value('body'));
        $this->assertSame('Namaste {name} 👋 {link}', MessageTemplate::where('key', 'received')->value('body'));

        MessageTemplate::where('key', 'ready')->update(['body' => str_replace('✨', '🚗', $old)]);
        $this->migrateAgain();
        $this->assertStringContainsString('🚗', MessageTemplate::where('key', 'ready')->value('body'));
    }
}
