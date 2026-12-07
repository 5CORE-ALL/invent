<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Floating "SOP" icon (every page): the SOP, Do's and Don'ts written for the page you are on.
 * Everyone logged in can read it; only 5Core team members can add / edit it.
 */
class PageSopController extends Controller
{
    private const TABLE = 'page_sops';

    private function canEdit(): bool
    {
        $user = Auth::user();

        return $user && method_exists($user, 'is5CoreMember') && $user->is5CoreMember();
    }

    private function key(?string $raw): string
    {
        return mb_substr(mb_strtolower(trim((string) $raw, " \t\n\r\0\x0B/")), 0, 255);
    }

    /** @return array<string, mixed> */
    private function payload(string $key): array
    {
        $row = Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->where('page_key', $key)->first() : null;
        $sop = trim((string) ($row->sop ?? ''));
        $dos = trim((string) ($row->dos ?? ''));
        $donts = trim((string) ($row->donts ?? ''));

        return [
            'success' => true,
            'page_key' => $key,
            'has_data' => $sop !== '' || $dos !== '' || $donts !== '',
            'sop' => $sop,
            'dos' => $dos,
            'donts' => $donts,
            'updated_by' => $row->updated_by ?? null,
            'updated_at' => ! empty($row->updated_at) ? \Illuminate\Support\Carbon::parse($row->updated_at)->format('d M Y, H:i') : null,
            'can_edit' => $this->canEdit(),
        ];
    }

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['key' => 'required|string|max:255']);

        return response()->json($this->payload($this->key($data['key'])));
    }

    public function save(Request $request): JsonResponse
    {
        if (! $this->canEdit()) {
            return response()->json(['success' => false, 'message' => 'Only 5Core users can edit the SOP.'], 403);
        }
        if (! Schema::hasTable(self::TABLE)) {
            return response()->json(['success' => false, 'message' => 'SOP is not set up on the server yet — run: php artisan migrate'], 500);
        }

        $data = $request->validate([
            'key' => 'required|string|max:255',
            'sop' => 'nullable|string|max:60000',
            'dos' => 'nullable|string|max:60000',
            'donts' => 'nullable|string|max:60000',
        ]);
        $key = $this->key($data['key']);

        DB::table(self::TABLE)->updateOrInsert(
            ['page_key' => $key],
            [
                'sop' => trim((string) ($data['sop'] ?? '')) ?: null,
                'dos' => trim((string) ($data['dos'] ?? '')) ?: null,
                'donts' => trim((string) ($data['donts'] ?? '')) ?: null,
                'updated_by' => trim((string) (Auth::user()->name ?? '')) ?: 'System',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json($this->payload($key));
    }
}
