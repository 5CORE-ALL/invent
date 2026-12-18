<?php

namespace App\Http\Controllers;

use App\Models\ChannelMaster;
use App\Models\CcMessageAudit;
use App\Models\User;
use App\Support\SuperAdminAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Senior audit of the customer-care executive's messages on a channel
 * (/customer-care/cc-messages-returns → Audit column).
 */
class CcMessageAuditController extends Controller
{
    /** Checkpoints a senior ticks while auditing a channel's messages. */
    public const CHECKPOINTS = [
        'timely_reply'      => 'Customers replied to within the TAT (no message left waiting)',
        'correct_answer'    => 'Answers are correct and complete (the customer\'s question is actually solved)',
        'tone'              => 'Professional, polite and empathetic tone; spelling and grammar are fine',
        'policy'            => 'Marketplace policy and company templates followed (no wrong promises or refunds)',
        'details_verified'  => 'Order / tracking / item details checked before replying',
        'escalation'        => 'Issues escalated or posted on Follow Up when not solved by the executive',
        'documented'        => 'Activity documented for corrective actions',
        'no_pending'        => 'No unread or unanswered messages pending on the channel',
    ];

    private const RESULTS = ['pass', 'fail', 'na'];

    public const MAX_SNAPSHOTS = 5;

    /** Same seniority rule as the Scope of Improvement page. */
    private function canAudit(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));
        if (in_array($email, ['president@5core.com', 'mgr-operations@5core.com'], true)) {
            return true;
        }
        if (SuperAdminAccess::is($user) || SuperAdminAccess::isTaskAdmin($user)) {
            return true;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($role, ['senior', 'director', 'admin', 'manager', 'superadmin'], true)) {
            return true;
        }

        $org = strtolower(trim((string) ($user->org_level ?? '')));
        if (in_array($org, ['director', 'mgr'], true)) {
            return true;
        }

        $designation = strtolower(trim((string) ($user->designation ?? '')));

        return $designation !== ''
            && preg_match('/\b(senior|sr\.?\s*manager|manager|management|director)\b/', $designation) === 1;
    }

    /** Create the table on first use so a plain `git pull` is enough to deploy. */
    private function ensureSchema(): bool
    {
        try {
            if (! Schema::hasTable('cc_message_audit_checkpoints')) {
                Schema::create('cc_message_audit_checkpoints', function ($table) {
                    $table->id();
                    $table->string('label', 255);
                    $table->boolean('active')->default(true);
                    $table->string('created_by_name')->nullable();
                    $table->timestamps();
                });
            }
        } catch (\Throwable $e) {
            report($e);
        }

        if (Schema::hasTable('cc_message_audits')) {
            // Older installs: add the snapshots column (paths of attached screenshots).
            try {
                if (! Schema::hasColumn('cc_message_audits', 'snapshots')) {
                    Schema::table('cc_message_audits', function ($table) {
                        $table->json('snapshots')->nullable();
                    });
                }
            } catch (\Throwable $e) {
                report($e);
            }

            return true;
        }

        try {
            Schema::create('cc_message_audits', function ($table) {
                $table->id();
                $table->unsignedBigInteger('channel_id')->index();
                $table->string('channel')->nullable();
                $table->unsignedBigInteger('auditor_user_id')->nullable();
                $table->string('auditor_name')->nullable();
                $table->unsignedBigInteger('executive_user_id')->nullable();
                $table->string('executive_name')->nullable();
                $table->unsignedInteger('messages_checked')->nullable();
                $table->json('checks');
                $table->unsignedSmallInteger('pass_count')->default(0);
                $table->unsignedSmallInteger('fail_count')->default(0);
                $table->unsignedSmallInteger('na_count')->default(0);
                $table->unsignedTinyInteger('score')->nullable();
                $table->text('remark')->nullable();
                $table->json('snapshots')->nullable();
                $table->timestamps();
            });
        } catch (\Throwable $e) {
            report($e);
        }

        return Schema::hasTable('cc_message_audits');
    }

    /**
     * Built-in checkpoints plus the ones seniors added (key "c{id}").
     *
     * @return array{active: array<int, array<string, mixed>>, labels: array<string, string>}
     */
    private function checkpointSet(): array
    {
        $active = [];
        $labels = [];
        foreach (self::CHECKPOINTS as $key => $label) {
            $active[] = ['key' => $key, 'label' => $label, 'custom' => false];
            $labels[$key] = $label;
        }
        if (Schema::hasTable('cc_message_audit_checkpoints')) {
            foreach (\Illuminate\Support\Facades\DB::table('cc_message_audit_checkpoints')->orderBy('id')->get() as $c) {
                $key = 'c' . $c->id;
                $labels[$key] = (string) $c->label;
                if ($c->active) {
                    $active[] = ['key' => $key, 'label' => (string) $c->label, 'custom' => true];
                }
            }
        }

        return ['active' => $active, 'labels' => $labels];
    }

    public function addCheckpoint(Request $request): JsonResponse
    {
        if (! $this->canAudit()) {
            return response()->json(['success' => false, 'message' => 'Only seniors can add check points.'], 403);
        }
        $this->ensureSchema();
        $validated = $request->validate(['label' => 'required|string|min:3|max:255']);
        $label = trim(preg_replace('/\s+/', ' ', $validated['label']));

        foreach ($this->checkpointSet()['active'] as $cp) {
            if (strcasecmp($cp['label'], $label) === 0) {
                return response()->json(['success' => false, 'message' => 'That check point already exists.'], 422);
            }
        }

        $user = Auth::user();
        $id = \Illuminate\Support\Facades\DB::table('cc_message_audit_checkpoints')->insertGetId([
            'label'           => $label,
            'active'          => true,
            'created_by_name' => trim((string) ($user->name ?? '')) ?: strtok((string) ($user->email ?? ''), '@'),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return response()->json(['success' => true, 'checkpoint' => ['key' => 'c' . $id, 'label' => $label, 'custom' => true]]);
    }

    public function removeCheckpoint(int $id): JsonResponse
    {
        if (! $this->canAudit()) {
            return response()->json(['success' => false, 'message' => 'Only seniors can remove check points.'], 403);
        }
        if (Schema::hasTable('cc_message_audit_checkpoints')) {
            // Soft remove: old audits keep showing the label.
            \Illuminate\Support\Facades\DB::table('cc_message_audit_checkpoints')
                ->where('id', $id)->update(['active' => false, 'updated_at' => now()]);
        }

        return response()->json(['success' => true]);
    }

    private function row(CcMessageAudit $a): array
    {
        return [
            'id'               => $a->id,
            'channel_id'       => $a->channel_id,
            'auditor_name'     => $a->auditor_name,
            'executive_name'   => $a->executive_name,
            'messages_checked' => $a->messages_checked,
            'checks'           => $a->checks ?? [],
            'pass_count'       => (int) $a->pass_count,
            'fail_count'       => (int) $a->fail_count,
            'na_count'         => (int) $a->na_count,
            'score'            => $a->score !== null ? (int) $a->score : null,
            'remark'           => $a->remark,
            'snapshots'        => collect($a->snapshots ?? [])->keys()->map(
                fn ($i) => route('customer.care.cc.messages.returns.audit.snapshot', ['id' => $a->id, 'n' => $i])
            )->values()->all(),
            'audited_at'       => optional($a->created_at)->toIso8601String(),
        ];
    }

    /** Save pasted / dropped screenshots (data URLs, already shrunk by the browser) and return their paths. */
    private function saveSnapshots(array $dataUrls): array
    {
        $paths = [];
        foreach (array_slice($dataUrls, 0, self::MAX_SNAPSHOTS) as $url) {
            if (! is_string($url) || ! preg_match('#^data:image/(png|jpe?g|webp);base64,(.+)$#s', $url, $m)) {
                continue;
            }
            $bytes = base64_decode($m[2], true);
            if ($bytes === false || $bytes === '' || strlen($bytes) > 4 * 1024 * 1024) {
                continue;
            }
            $info = @getimagesizefromstring($bytes);
            if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
                continue; // not a real image
            }
            $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]];
            $path = 'cc-audit/' . now()->format('Ym') . '/' . Str::random(40) . '.' . $ext;
            Storage::disk('local')->put($path, $bytes);
            $paths[] = $path;
        }

        return $paths;
    }

    /** Show one attached snapshot (login required, same as the page itself). */
    public function snapshot(int $id, int $n)
    {
        $audit = Schema::hasTable('cc_message_audits') ? CcMessageAudit::query()->find($id) : null;
        $path = $audit ? (($audit->snapshots ?? [])[$n] ?? null) : null;
        if (! $path || ! str_starts_with($path, 'cc-audit/') || str_contains($path, '..') || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Checkpoints, executives, permission and the latest audit of every channel (page load). */
    public function meta(): JsonResponse
    {
        $this->ensureSchema();

        $latest = [];
        $total = [];
        if (Schema::hasTable('cc_message_audits')) {
            $ids = CcMessageAudit::query()->selectRaw('MAX(id) AS id')->groupBy('channel_id')->pluck('id')->all();
            if ($ids) {
                CcMessageAudit::query()->whereIn('id', $ids)->get()->each(function ($a) use (&$latest) {
                    $latest[(int) $a->channel_id] = $this->row($a);
                });
            }
            $total = CcMessageAudit::query()
                ->selectRaw('channel_id, COUNT(*) AS n')
                ->groupBy('channel_id')
                ->pluck('n', 'channel_id')
                ->all();
        }

        return response()->json([
            'success'     => true,
            'can_audit'   => $this->canAudit(),
            'checkpoints' => $this->checkpointSet()['active'],
            'labels'      => (object) $this->checkpointSet()['labels'],
            'executives'  => User::active()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'latest'      => (object) $latest,
            'totals'      => (object) $total,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->canAudit()) {
            return response()->json(['success' => false, 'message' => 'Only seniors can audit.'], 403);
        }
        if (! $this->ensureSchema()) {
            return response()->json(['success' => false, 'message' => 'Could not create audit storage — run: php artisan migrate'], 500);
        }

        $validated = $request->validate([
            'channel_id'        => 'required|integer|exists:channel_master,id',
            'executive_user_id' => 'nullable|integer|exists:users,id',
            'messages_checked'  => 'nullable|integer|min:0|max:100000',
            'checks'            => 'required|array',
            'checks.*'          => 'nullable|string|in:' . implode(',', self::RESULTS),
            'remark'            => 'nullable|string|max:3000',
            'snapshots'         => 'nullable|array|max:' . self::MAX_SNAPSHOTS,
            'snapshots.*'       => 'nullable|string',
        ]);

        $checks = [];
        foreach (array_column($this->checkpointSet()['active'], 'key') as $key) {
            $value = $validated['checks'][$key] ?? null;
            if (! in_array($value, self::RESULTS, true)) {
                return response()->json(['success' => false, 'message' => 'Mark every checkpoint as Pass, Fail or N/A.'], 422);
            }
            $checks[$key] = $value;
        }

        $pass = count(array_filter($checks, fn ($v) => $v === 'pass'));
        $fail = count(array_filter($checks, fn ($v) => $v === 'fail'));
        $na = count($checks) - $pass - $fail;
        $remark = trim((string) ($validated['remark'] ?? ''));
        if ($fail > 0 && $remark === '') {
            return response()->json(['success' => false, 'message' => 'Add a remark explaining the failed checkpoint(s).'], 422);
        }

        $channel = ChannelMaster::query()->findOrFail((int) $validated['channel_id']);
        $executive = ! empty($validated['executive_user_id']) ? User::find((int) $validated['executive_user_id']) : null;
        $auditor = Auth::user();

        $audit = CcMessageAudit::create([
            'channel_id'        => $channel->id,
            'channel'           => $channel->channel,
            'auditor_user_id'   => $auditor?->id,
            'auditor_name'      => trim((string) ($auditor->name ?? '')) ?: strtok((string) ($auditor->email ?? ''), '@'),
            'executive_user_id' => $executive?->id,
            'executive_name'    => $executive?->name,
            'messages_checked'  => $validated['messages_checked'] ?? null,
            'checks'            => $checks,
            'pass_count'        => $pass,
            'fail_count'        => $fail,
            'na_count'          => $na,
            'score'             => ($pass + $fail) > 0 ? (int) round($pass / ($pass + $fail) * 100) : null,
            'remark'            => $remark !== '' ? $remark : null,
            'snapshots'         => ($snaps = $this->saveSnapshots((array) ($validated['snapshots'] ?? []))) ? $snaps : null,
        ]);

        return response()->json([
            'success' => true,
            'row'     => $this->row($audit),
            'total'   => CcMessageAudit::query()->where('channel_id', $channel->id)->count(),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'channel_id' => 'required|integer|exists:channel_master,id',
        ]);

        $rows = [];
        if (Schema::hasTable('cc_message_audits')) {
            $rows = CcMessageAudit::query()
                ->where('channel_id', (int) $validated['channel_id'])
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn ($a) => $this->row($a))
                ->all();
        }

        return response()->json(['success' => true, 'rows' => $rows]);
    }
}
