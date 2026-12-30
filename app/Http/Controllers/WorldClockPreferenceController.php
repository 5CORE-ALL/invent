<?php

namespace App\Http\Controllers;

use App\Models\UserWorldClockPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorldClockPreferenceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'clocks' => ['required', 'array', 'min:1', 'max:'.count(UserWorldClockPreference::CLOCKS)],
            'clocks.*' => ['required', 'string', 'distinct', Rule::in(UserWorldClockPreference::CLOCKS)],
            'scope' => ['nullable', 'string', Rule::in(UserWorldClockPreference::scopes())],
        ]);

        $clocks = UserWorldClockPreference::saveFor(
            (int) $request->user()->getAuthIdentifier(),
            $data['clocks'],
            $data['scope'] ?? UserWorldClockPreference::SCOPE_DEFAULT
        );

        return response()->json(['success' => true, 'clocks' => $clocks]);
    }
}
