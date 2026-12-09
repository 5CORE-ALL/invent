<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Floating "Rule Book" icon (every page): the company rules, shown in a modal and playable one by one
 * like a presentation. Everyone logged in can read; only president@5core.com and software5@5core.com
 * can create, edit, delete and re-order rules (enforced here, not just hidden in the UI).
 */
class RuleBookController extends Controller
{
    private const TABLE = 'rule_book_rules';

    /** Exact-email check — role, admin or superadmin status never grants edit power. */
    public const EDITOR_EMAILS = ['president@5core.com', 'software5@5core.com'];

    public static function canEdit(): bool
    {
        $user = Auth::user();

        return $user && in_array(strtolower(trim((string) $user->email)), self::EDITOR_EMAILS, true);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $rules = Schema::hasTable(self::TABLE)
            ? DB::table(self::TABLE)->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        return [
            'success' => true,
            'can_edit' => self::canEdit(),
            'rules' => $rules->map(fn ($r) => [
                'id' => (int) $r->id,
                'title' => (string) $r->title,
                'body' => (string) ($r->body ?? ''),
                'updated_by' => $r->updated_by ?: $r->created_by,
                'updated_at' => $r->updated_at ? \Illuminate\Support\Carbon::parse($r->updated_at)->format('d M Y, H:i') : null,
            ])->values()->all(),
        ];
    }

    private function deny(): ?JsonResponse
    {
        if (! self::canEdit()) {
            return response()->json(['success' => false, 'message' => 'Only the President and Software 5 can change the Rule Book.'], 403);
        }
        if (! Schema::hasTable(self::TABLE)) {
            return response()->json(['success' => false, 'message' => 'Rule Book is not set up on the server yet — run: php artisan migrate'], 500);
        }

        return null;
    }

    private function actor(): string
    {
        return trim((string) (Auth::user()->name ?? '')) ?: 'System';
    }

    public function index(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function store(Request $request): JsonResponse
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'nullable|string|max:20000',
        ]);

        DB::table(self::TABLE)->insert([
            'title' => trim($data['title']),
            'body' => trim((string) ($data['body'] ?? '')) ?: null,
            'sort_order' => ((int) DB::table(self::TABLE)->max('sort_order')) + 1,
            'created_by' => $this->actor(),
            'updated_by' => $this->actor(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json($this->payload());
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'nullable|string|max:20000',
        ]);

        $updated = DB::table(self::TABLE)->where('id', $id)->update([
            'title' => trim($data['title']),
            'body' => trim((string) ($data['body'] ?? '')) ?: null,
            'updated_by' => $this->actor(),
            'updated_at' => now(),
        ]);
        if (! $updated && ! DB::table(self::TABLE)->where('id', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Rule not found.'], 404);
        }

        return response()->json($this->payload());
    }

    public function destroy(int $id): JsonResponse
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        DB::table(self::TABLE)->where('id', $id)->delete();

        return response()->json($this->payload());
    }

    /** Move a rule one step up or down (swaps its position with its neighbour). */
    public function move(Request $request, int $id): JsonResponse
    {
        if ($deny = $this->deny()) {
            return $deny;
        }
        $data = $request->validate(['direction' => 'required|in:up,down']);

        DB::transaction(function () use ($id, $data) {
            $ids = DB::table(self::TABLE)->orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
            $i = array_search($id, $ids, true);
            if ($i === false) {
                return;
            }
            $j = $data['direction'] === 'up' ? $i - 1 : $i + 1;
            if ($j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            // renumber so equal / legacy sort_order values can never make a swap a no-op
            foreach ($ids as $pos => $rid) {
                DB::table(self::TABLE)->where('id', $rid)->update(['sort_order' => $pos + 1]);
            }
        });

        return response()->json($this->payload());
    }
}
