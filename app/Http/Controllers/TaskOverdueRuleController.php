<?php

namespace App\Http\Controllers;

use App\Models\TaskOverdueRule;
use App\Models\User;
use App\Support\SuperAdminAccess;
use App\Support\TaskOverdueRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class TaskOverdueRuleController extends Controller
{
    public function index(): View
    {
        $ready = $this->tablesReady();
        $rules = $ready ? $this->rulePayload() : [];
        $tagged = [];
        foreach ($rules as $rule) {
            foreach ($rule['executives'] as $exec) {
                $tagged[] = $exec['user_id'];
            }
        }

        $executives = User::query()
            ->activeOrIds($tagged)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'designation'])
            ->map(fn (User $user) => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'designation' => (string) ($user->designation ?? ''),
            ])
            ->values();

        return view('tasks.overdue-rules', [
            'rules' => $rules,
            'executives' => $executives,
            'canEdit' => SuperAdminAccess::isTaskAdmin(Auth::user()),
            'tableReady' => $ready,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, TaskOverdueRule $rule): JsonResponse
    {
        return $this->save($request, $rule);
    }

    public function destroy(TaskOverdueRule $rule): JsonResponse
    {
        if (! SuperAdminAccess::isTaskAdmin(Auth::user())) {
            return response()->json(['message' => 'You are not allowed to change overdue rules.'], 403);
        }

        $rule->executives()->delete();
        $rule->delete();
        TaskOverdueRules::flush();

        return response()->json([
            'message' => 'Rule deleted.',
            'rules' => $this->rulePayload(),
        ]);
    }

    private function save(Request $request, ?TaskOverdueRule $rule): JsonResponse
    {
        if (! SuperAdminAccess::isTaskAdmin(Auth::user())) {
            return response()->json(['message' => 'You are not allowed to change overdue rules.'], 403);
        }
        if (! $this->tablesReady()) {
            return response()->json(['message' => 'Overdue rules are not installed yet. Run the database migration.'], 500);
        }

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'color' => strtolower(trim((string) $request->input('color'))),
        ]);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'color' => ['required', 'regex:/^#[0-9a-f]{6}$/'],
            'executives' => 'required|array|min:1',
            'executives.*.user_id' => 'required|integer|exists:users,id',
            'executives.*.allowed_days' => 'required|integer|min:0|max:365',
        ]);

        $execs = [];
        $seen = [];
        foreach ($data['executives'] as $row) {
            $id = (int) $row['user_id'];
            if (isset($seen[$id])) {
                return response()->json(['message' => 'Each executive can be tagged once on a rule.'], 422);
            }
            $seen[$id] = true;
            $execs[] = [
                'user_id' => $id,
                'allowed_days' => (int) $row['allowed_days'],
            ];
        }

        $conflict = DB::table('task_overdue_rule_users as u')
            ->join('task_overdue_rules as r', 'r.id', '=', 'u.rule_id')
            ->whereIn('u.user_id', array_keys($seen))
            ->when($rule, fn ($q) => $q->where('u.rule_id', '!=', $rule->id))
            ->get(['u.user_id', 'r.name']);
        if ($conflict->isNotEmpty()) {
            $bits = [];
            foreach ($conflict->groupBy('name') as $ruleName => $rows) {
                $names = User::query()->whereIn('id', $rows->pluck('user_id'))->orderBy('name')->pluck('name')->implode(', ');
                $bits[] = $names.' ('.$ruleName.')';
            }

            return response()->json([
                'message' => 'Already tagged on another rule: '.implode('; ', $bits).'. Each executive can have one overdue time.',
            ], 422);
        }

        DB::transaction(function () use (&$rule, $data, $execs, $request) {
            if (! $rule) {
                $rule = new TaskOverdueRule();
                $rule->created_by = Auth::id();
            }
            $rule->name = $data['name'];
            $rule->color = $data['color'];
            $rule->is_active = $request->boolean('is_active');
            $rule->save();
            $rule->executives()->delete();
            $rule->executives()->createMany($execs);
        });

        TaskOverdueRules::flush();

        return response()->json([
            'message' => 'Rule saved.',
            'rules' => $this->rulePayload(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rulePayload(): array
    {
        return TaskOverdueRule::query()
            ->with(['executives.user:id,name,email,designation'])
            ->orderBy('name')
            ->get()
            ->map(function (TaskOverdueRule $rule) {
                return [
                    'id' => (int) $rule->id,
                    'name' => (string) $rule->name,
                    'color' => (string) $rule->color,
                    'is_active' => (bool) $rule->is_active,
                    'updated_at' => optional($rule->updated_at)->format('d M Y') ?: '',
                    'executives' => $rule->executives->map(function ($row) {
                        $user = $row->user;

                        return [
                            'user_id' => (int) $row->user_id,
                            'name' => (string) ($user->name ?? 'Unknown'),
                            'email' => (string) ($user->email ?? ''),
                            'designation' => (string) ($user->designation ?? ''),
                            'allowed_days' => (int) $row->allowed_days,
                        ];
                    })->values()->all(),
                ];
            })
            ->all();
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('task_overdue_rules') && Schema::hasTable('task_overdue_rule_users');
    }
}
