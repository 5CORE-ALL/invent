<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ChatWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class FollowupController extends Controller
{
    /** label shown in the dropdown, in this order */
    public const FREQUENCIES = [
        'hourly' => 'Hourly',
        'daily' => 'Daily',
        'bi-weekly' => 'Bi-weekly',
        'weekly' => 'Weekly',
        'fortnightly' => 'Fortnightly',
        'monthly' => 'Monthly',
    ];

    public function index(): View
    {
        return view('followup.index', ['frequencies' => self::FREQUENCIES]);
    }

    /** One row per active user: avatar and username, plus how long this viewer has minimized it. */
    public function data(): JsonResponse
    {
        $minimized = [];
        if (Schema::hasTable('followup_minimized')) {
            $minimized = DB::table('followup_minimized')
                ->where('user_id', Auth::id())
                ->where('hidden_until', '>', now())
                ->get(['member_id', 'frequency', 'hidden_until'])
                ->keyBy('member_id');
        }

        $remarks = Schema::hasTable('followup_remarks')
            ? DB::table('followup_remarks')->pluck('remarks', 'member_id')
            : collect();

        // CL R&R / CL Mgr / CL Gen: same flags the Task Summary page uses (cached briefly, the calculation is heavy).
        try {
            $flags = Cache::remember('followup_checklist_flags_'.Auth::id(), 60, fn () => app(TaskController::class)->checklistFlagsByUser());
        } catch (\Throwable $e) {
            report($e);
            $flags = [];
        }

        $rows = User::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'avatar', 'designation'])
            ->map(function (User $u) use ($minimized, $remarks, $flags) {
                $m = $minimized[$u->id] ?? null;
                $f = $flags[$u->id] ?? null;

                return [
                    'id' => $u->id,
                    'avatar' => ChatWorkspace::avatarUrl($u),
                    'username' => (string) $u->name,
                    'remarks' => (string) ($remarks[$u->id] ?? ''),
                    'designation' => $f['designation'] ?? trim((string) ($u->designation ?? '')),
                    'has_rr' => $f['has_rr'] ?? false,
                    'has_clrr' => $f['has_clrr'] ?? false,
                    'has_clmgr' => $f['has_clmgr'] ?? false,
                    'has_clgen' => $f['has_clgen'] ?? false,
                    'can_manage' => $f['can_manage'] ?? false,
                    'minimized_frequency' => $m->frequency ?? null,
                    'minimized_until' => $m ? \Carbon\Carbon::parse($m->hidden_until)->toIso8601String() : null,
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    /** Hide a row for the chosen period. */
    public function minimize(Request $request): JsonResponse
    {
        $data = $request->validate([
            'member_id' => 'required|integer|exists:users,id',
            'frequency' => 'required|string|in:'.implode(',', array_keys(self::FREQUENCIES)),
        ]);

        if (! Schema::hasTable('followup_minimized')) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (followup_minimized table is missing).'], 500);
        }

        $until = $this->untilFor($data['frequency']);
        $now = now();
        DB::table('followup_minimized')->updateOrInsert(
            ['user_id' => Auth::id(), 'member_id' => (int) $data['member_id']],
            ['frequency' => $data['frequency'], 'hidden_until' => $until, 'updated_at' => $now, 'created_at' => $now]
        );

        return response()->json([
            'success' => true,
            'member_id' => (int) $data['member_id'],
            'minimized_frequency' => $data['frequency'],
            'minimized_until' => $until->toIso8601String(),
        ]);
    }

    /** Save (or clear) the remark of one team member, max 180 characters. */
    public function saveRemarks(Request $request): JsonResponse
    {
        $data = $request->validate([
            'member_id' => 'required|integer|exists:users,id',
            'remarks' => 'nullable|string|max:180',
        ]);

        if (! Schema::hasTable('followup_remarks')) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (followup_remarks table is missing).'], 500);
        }

        $text = trim((string) ($data['remarks'] ?? ''));
        $memberId = (int) $data['member_id'];
        if ($text === '') {
            DB::table('followup_remarks')->where('member_id', $memberId)->delete();
        } else {
            $now = now();
            DB::table('followup_remarks')->updateOrInsert(
                ['member_id' => $memberId],
                ['remarks' => $text, 'updated_by' => Auth::id(), 'updated_at' => $now, 'created_at' => $now]
            );
        }

        return response()->json(['success' => true, 'member_id' => $memberId, 'remarks' => $text]);
    }

    /** Show a row again before its period ends. */
    public function restore(Request $request): JsonResponse
    {
        $data = $request->validate(['member_id' => 'required|integer']);

        if (Schema::hasTable('followup_minimized')) {
            DB::table('followup_minimized')
                ->where('user_id', Auth::id())
                ->where('member_id', (int) $data['member_id'])
                ->delete();
        }

        return response()->json(['success' => true, 'member_id' => (int) $data['member_id']]);
    }

    private function untilFor(string $frequency): \Carbon\Carbon
    {
        $now = now();

        return match ($frequency) {
            'hourly' => $now->copy()->addHour(),
            'daily' => $now->copy()->addDay(),
            'bi-weekly' => $now->copy()->addHours(84), // twice a week: every 3.5 days
            'weekly' => $now->copy()->addWeek(),
            'fortnightly' => $now->copy()->addWeeks(2),
            'monthly' => $now->copy()->addMonth(),
        };
    }
}
