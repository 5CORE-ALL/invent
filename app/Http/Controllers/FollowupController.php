<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ChatWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class FollowupController extends Controller
{
    public function index(): View
    {
        return view('followup.index');
    }

    /** One row per active user: avatar and username. */
    public function data(): JsonResponse
    {
        $rows = User::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'avatar'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'avatar' => ChatWorkspace::avatarUrl($u),
                'username' => (string) $u->name,
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }
}
