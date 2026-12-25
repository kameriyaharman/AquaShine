<?php

namespace App\Http\Controllers;

use App\Models\JobSheet;
use App\Models\Message;
use App\Services\WhatsApp;
use App\Support\BranchContext;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public static function row(?Message $m, bool $withNumber = true): ?array
    {
        return $m ? ['id' => $m->id, 'template' => $m->template, 'body' => $m->body, 'status' => $m->status, 'error' => $m->error, 'mobile' => $withNumber ? $m->mobile : null,
            'name' => $m->customer?->name, 'created_at' => $m->created_at, 'sent_at' => $m->sent_at, 'job_id' => $m->job_sheet_id, 'link' => $m->status === 'sent' ? null : $m->link()] : null;
    }

    public function index(Request $r)
    {
        $d = $r->validate(['status' => 'nullable|in:pending,sent,failed,skipped']);

        return Message::with('customer')->where('template', '!=', 'otp')->where(fn ($q) => $q->where('branch_id', BranchContext::id())->orWhereNull('branch_id'))
            ->where('status', $d['status'] ?? 'pending')->latest('id')->limit(200)->get()->map(fn ($m) => self::row($m));
    }

    private function guard(Request $r, Message $m): void
    {
        abort_if($m->template === 'otp', 404);
        if ($r->user()->canOpen('jobs')) {
            abort_unless($m->branch_id === null || $m->branch_id === BranchContext::id(), 404);

            return;
        }
        $job = $m->job_sheet_id ? JobSheet::find($m->job_sheet_id) : null;
        abort_unless($job !== null, 403);
        JobController::guard($r, $job);
    }

    /** The person pressed send and WhatsApp opened with this message. */
    public function sent(Request $r, Message $message)
    {
        $this->guard($r, $message);
        if ($message->status !== 'sent') {
            $message->user_id = $r->user()->id;
            WhatsApp::markSent($message);
        }

        return self::row($message);
    }

    public function retry(Request $r, Message $message)
    {
        $this->guard($r, $message);
        abort_unless(WhatsApp::cloudReady(), 422, 'WhatsApp API connect nahi hai.');
        WhatsApp::deliver($message);

        return self::row($message->fresh());
    }

    public function skip(Request $r, Message $message)
    {
        $this->guard($r, $message);
        abort_if($message->status === 'sent', 422, 'Message ja chuka hai.');
        $message->update(['status' => 'skipped']);

        return ['ok' => true];
    }
}
