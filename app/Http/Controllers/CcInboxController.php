<?php

namespace App\Http\Controllers;

use App\Models\CcInboxReply;
use App\Models\CcInboxThread;
use App\Models\CcMessagesPending;
use App\Models\ChannelMaster;
use App\Services\CustomerCare\MarketplaceInboxService;
use App\Services\CustomerCare\MarketplacePendingMessagesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Customer Care inbox: read marketplace conversations that are waiting for a
 * reply and answer them from the app (eBay accounts + Mirakl channels).
 */
class CcInboxController extends Controller
{
    public function __construct(
        protected MarketplaceInboxService $inbox,
        protected MarketplacePendingMessagesService $pending,
    ) {
    }

    public function index(Request $request): View
    {
        $ready = Schema::hasTable('cc_inbox_threads');

        $channels = [];
        $openCounts = $ready
            ? CcInboxThread::query()
                ->where('status', CcInboxThread::STATUS_OPEN)
                ->select('channel_id', DB::raw('COUNT(*) as c'))
                ->groupBy('channel_id')
                ->pluck('c', 'channel_id')
                ->all()
            : [];

        foreach (ChannelMaster::query()->where('status', 'Active')->orderBy('channel')->get(['id', 'channel', 'logo']) as $ch) {
            if ($this->inbox->marketplaceFor($ch) === null) {
                continue;
            }
            $channels[] = [
                'id' => (int) $ch->id,
                'name' => (string) $ch->channel,
                'logo' => $ch->logo,
                'open' => (int) ($openCounts[$ch->id] ?? 0),
            ];
        }

        return view('customer-care.inbox', [
            'channels' => $channels,
            'ready' => $ready,
            'selectedChannelId' => (int) $request->query('channel_id', 0),
        ]);
    }

    public function threads(Request $request): JsonResponse
    {
        if (! Schema::hasTable('cc_inbox_threads')) {
            return response()->json(['threads' => [], 'ready' => false]);
        }

        $query = CcInboxThread::query()->where('status', CcInboxThread::STATUS_OPEN);

        if ((int) $request->query('channel_id', 0) > 0) {
            $query->where('channel_id', (int) $request->query('channel_id'));
        }

        $term = trim((string) $request->query('q', ''));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(function ($w) use ($like) {
                $w->where('customer_name', 'like', $like)
                    ->orWhere('entity_ref', 'like', $like)
                    ->orWhere('entity_label', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhere('preview', 'like', $like);
            });
        }

        $names = ChannelMaster::query()->pluck('channel', 'id');

        $threads = $query->orderBy('waiting_since')->limit(500)->get()->map(fn (CcInboxThread $t) => [
            'id' => $t->id,
            'channel_id' => $t->channel_id,
            'channel' => (string) ($names[$t->channel_id] ?? $t->marketplace),
            'marketplace' => $t->marketplace,
            'customer' => $t->customer_name,
            'subject' => $t->subject,
            'entity_ref' => $t->entity_ref,
            'entity_label' => $t->entity_label,
            'topic' => $t->topic,
            'preview' => $t->preview,
            'waiting_since' => optional($t->waiting_since)->toIso8601String(),
            'last_message_at' => optional($t->last_message_at)->toIso8601String(),
        ])->values();

        return response()->json(['threads' => $threads, 'ready' => true]);
    }

    public function show(CcInboxThread $thread): JsonResponse
    {
        $conversation = $this->inbox->conversation($thread);

        return response()->json([
            'success' => $conversation['ok'],
            'message' => $conversation['error'],
            'warning' => $conversation['warning'] ?? null,
            'thread' => [
                'id' => $thread->id,
                'marketplace' => $thread->marketplace,
                'customer' => $thread->customer_name,
                'subject' => $thread->subject,
                'entity_ref' => $thread->entity_ref,
                'entity_label' => $thread->entity_label,
                'status' => $thread->status,
                'max_length' => MarketplaceInboxService::MAX_REPLY_LENGTH,
            ],
            'messages' => $conversation['messages'],
        ], $conversation['ok'] ? 200 : 502);
    }

    public function reply(Request $request, CcInboxThread $thread): JsonResponse
    {
        $validated = $request->validate([
            'body' => 'required|string|max:'.MarketplaceInboxService::MAX_REPLY_LENGTH,
        ]);
        $body = trim($validated['body']);
        if ($body === '') {
            return response()->json(['success' => false, 'message' => 'Reply cannot be empty.'], 422);
        }

        // Block a double click / double submit from sending the same reply twice.
        $recent = CcInboxReply::query()
            ->where('thread_id', $thread->id)
            ->where('status', 'sent')
            ->where('created_at', '>=', now()->subSeconds(15))
            ->exists();
        if ($recent) {
            return response()->json(['success' => false, 'message' => 'A reply was just sent on this conversation. Please wait a moment.'], 429);
        }

        $user = $request->user();
        $result = $this->inbox->reply($thread, $body);

        CcInboxReply::query()->create([
            'thread_id' => $thread->id,
            'channel_id' => $thread->channel_id,
            'marketplace' => $thread->marketplace,
            'thread_key' => $thread->thread_key,
            'body' => $body,
            'status' => $result['ok'] ? 'sent' : 'failed',
            'response_note' => $result['ok'] ? $result['note'] : $result['error'],
            'sent_by_user_id' => $user?->id,
            'sent_by_name' => $user?->name,
        ]);

        if (! $result['ok']) {
            return response()->json(['success' => false, 'message' => $result['error']], 502);
        }

        $thread->forceFill([
            'status' => CcInboxThread::STATUS_REPLIED,
            'replied_at' => now(),
            'replied_by_user_id' => $user?->id,
            'replied_by_name' => $user?->name,
        ])->save();

        $open = CcInboxThread::query()
            ->where('channel_id', $thread->channel_id)
            ->where('status', CcInboxThread::STATUS_OPEN)
            ->count();

        // Keep the Messages Pending column in step with the list.
        if (Schema::hasTable('cc_messages_pending')) {
            CcMessagesPending::query()
                ->where('channel_id', $thread->channel_id)
                ->where('fetch_status', 'ok')
                ->update(['pending_count' => $open]);
        }

        return response()->json(['success' => true, 'open' => $open, 'pending_total' => CcMessagesPending::pendingTotal()]);
    }

    public function sync(Request $request): JsonResponse
    {
        $validated = $request->validate(['channel_id' => 'required|integer|min:1']);

        $channel = ChannelMaster::query()->find((int) $validated['channel_id']);
        if ($channel === null) {
            return response()->json(['success' => false, 'message' => 'Channel not found.'], 422);
        }
        if ($this->inbox->marketplaceFor($channel) === null) {
            return response()->json(['success' => false, 'message' => 'This channel has no inbox API.'], 422);
        }

        $row = $this->pending->fetchAndStore($channel);

        return response()->json([
            'success' => ($row['fetch_status'] ?? '') === MarketplacePendingMessagesService::STATUS_OK,
            'message' => $row['fetch_note'] ?? null,
            'open' => (int) ($row['pending_count'] ?? 0),
        ]);
    }
}
