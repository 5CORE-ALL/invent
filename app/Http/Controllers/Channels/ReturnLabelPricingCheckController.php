<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Models\ChannelMaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Return Label Pricing Check: every active channel from channel_master with an audit button.
 * An audit says whether the channel's return label pricing is high, moderate or low.
 */
class ReturnLabelPricingCheckController extends Controller
{
    public const RATINGS = ['high', 'moderate', 'low'];

    public function index()
    {
        return view('channels.return-label-pricing-check');
    }

    public function data(): JsonResponse
    {
        if (! Schema::hasTable('channel_master')) {
            return response()->json(['data' => []]);
        }

        $columns = ['id', 'channel'];
        if (Schema::hasColumn('channel_master', 'logo')) {
            $columns[] = 'logo';
        }
        $channels = ChannelMaster::query()
            ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
            ->whereNotNull('channel')->where('channel', '!=', '')
            ->orderBy('channel')
            ->get($columns);

        $history = collect();
        if (Schema::hasTable('return_label_price_audits')) {
            $history = DB::table('return_label_price_audits')->orderByDesc('id')->get()->groupBy('channel_id');
        }

        $data = $channels->map(function ($c) use ($history) {
            $rows = $history->get($c->id, collect());
            $latest = $rows->first();

            return [
                'id' => $c->id,
                'channel' => trim((string) $c->channel),
                'logo' => $c->logo ?? null,
                'rating' => $latest->rating ?? null,
                'note' => $latest->note ?? null,
                'audited_at' => $latest && $latest->created_at ? substr((string) $latest->created_at, 0, 16) : null,
                'audited_by' => $latest->user_name ?? null,
                'audits' => $rows->count(),
                'history' => $rows->map(fn ($h) => [
                    'rating' => $h->rating,
                    'note' => $h->note,
                    'by' => $h->user_name,
                    'at' => $h->created_at ? substr((string) $h->created_at, 0, 16) : null,
                ])->values()->all(),
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    public function save(Request $request): JsonResponse
    {
        if (! Schema::hasTable('return_label_price_audits')) {
            return response()->json(['ok' => false, 'message' => 'Run php artisan migrate first.'], 503);
        }

        $v = $request->validate([
            'channel_id' => ['required', 'integer', 'exists:channel_master,id'],
            'rating' => ['required', 'in:'.implode(',', self::RATINGS)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $channel = ChannelMaster::query()->findOrFail($v['channel_id']);
        $user = Auth::user();
        DB::table('return_label_price_audits')->insert([
            'channel_id' => $channel->id,
            'channel' => trim((string) $channel->channel),
            'rating' => $v['rating'],
            'note' => isset($v['note']) && trim($v['note']) !== '' ? trim($v['note']) : null,
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }
}
