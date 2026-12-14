<?php

namespace App\Http\Controllers\ProductMaster;

use App\Http\Controllers\Controller;
use App\Models\ToOrderIssueReport;
use App\Models\ToOrderIssueReportHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Issue reports raised from the "Packaging & QC" panel on /to-order-analysis.
 * Each SKU can hold many reports (issue text, screenshot, video, corrective action);
 * every create / edit / delete is written to a history table with the acting user.
 */
class ToOrderIssueReportController extends Controller
{
    private const UPLOAD_DIR = 'uploads/to-order-issues';

    private const FIELD_LABELS = [
        'issue_text' => 'Issue',
        'corrective_action' => 'Corrective action',
        'screenshot_path' => 'Screenshot',
        'video_path' => 'Video',
    ];

    /** GET /to-order-analysis/issue-reports?sku= */
    public function index(Request $request)
    {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }

        return response()->json([
            'success' => true,
            'data' => $this->reportsForSku($sku),
        ]);
    }

    /** POST /to-order-analysis/issue-reports  (id present => edit, otherwise create) */
    public function save(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:191',
            'id' => 'nullable|integer',
            'issue_text' => 'required|string|max:5000',
            'corrective_action' => 'nullable|string|max:5000',
            'screenshot' => 'nullable|file|image|max:10240',
            'video' => 'nullable|file|mimetypes:video/mp4,video/quicktime,video/webm,video/x-matroska,video/x-msvideo,video/mpeg|max:102400',
            'remove_screenshot' => 'nullable|boolean',
            'remove_video' => 'nullable|boolean',
        ]);

        $sku = trim($validated['sku']);
        $user = auth()->user();
        $userName = $user->name ?? 'System';
        $userId = $user->id ?? null;

        try {
            $report = null;
            if (! empty($validated['id'])) {
                $report = ToOrderIssueReport::query()
                    ->where('id', $validated['id'])
                    ->where('sku', $sku)
                    ->first();
                if (! $report) {
                    return response()->json(['success' => false, 'message' => 'Issue not found.'], 404);
                }
            }

            $new = [
                'issue_text' => trim($validated['issue_text']),
                'corrective_action' => trim((string) ($validated['corrective_action'] ?? '')) ?: null,
                'screenshot_path' => $report?->screenshot_path,
                'video_path' => $report?->video_path,
            ];

            if ($request->boolean('remove_screenshot')) {
                $new['screenshot_path'] = null;
            }
            if ($request->boolean('remove_video')) {
                $new['video_path'] = null;
            }
            if ($request->hasFile('screenshot')) {
                $new['screenshot_path'] = $this->storeUpload($request->file('screenshot'), $sku, 'shot');
            }
            if ($request->hasFile('video')) {
                $new['video_path'] = $this->storeUpload($request->file('video'), $sku, 'vid');
            }

            if (! $report) {
                $report = ToOrderIssueReport::create($new + [
                    'sku' => $sku,
                    'created_by' => $userName,
                    'created_by_id' => $userId,
                    'updated_by' => $userName,
                    'updated_by_id' => $userId,
                ]);
                $this->writeHistory($report, 'created', $this->diff([], $new), $userName, $userId);
            } else {
                $changes = $this->diff($report->only(array_keys(self::FIELD_LABELS)), $new);
                if ($changes === []) {
                    return response()->json([
                        'success' => true,
                        'message' => 'No changes to save.',
                        'data' => $this->formatReport($report->fresh(), $this->historyFor([$report->id])),
                    ]);
                }
                $report->fill($new + [
                    'updated_by' => $userName,
                    'updated_by_id' => $userId,
                ])->save();
                $this->writeHistory($report, 'updated', $changes, $userName, $userId);
            }

            return response()->json([
                'success' => true,
                'message' => 'Saved.',
                'data' => $this->formatReport($report->fresh(), $this->historyFor([$report->id])),
            ]);
        } catch (\Throwable $e) {
            Log::error('To Order issue report save failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to save: '.$e->getMessage()], 500);
        }
    }

    /** POST /to-order-analysis/issue-reports/{id}/delete */
    public function destroy(Request $request, int $id)
    {
        $report = ToOrderIssueReport::query()->find($id);
        if (! $report) {
            return response()->json(['success' => false, 'message' => 'Issue not found.'], 404);
        }

        $user = auth()->user();
        $this->writeHistory($report, 'deleted', [], $user->name ?? 'System', $user->id ?? null);
        $report->update([
            'updated_by' => $user->name ?? 'System',
            'updated_by_id' => $user->id ?? null,
        ]);
        $report->delete();

        return response()->json(['success' => true, 'message' => 'Deleted.']);
    }

    private function reportsForSku(string $sku): array
    {
        $reports = ToOrderIssueReport::query()
            ->where('sku', $sku)
            ->orderBy('id')
            ->get();
        $histories = $this->historyFor($reports->pluck('id')->all());

        return $reports->map(fn ($r) => $this->formatReport($r, $histories))->values()->all();
    }

    /** @return array<int, array<int, array<string, mixed>>> report_id => history rows (newest first) */
    private function historyFor(array $reportIds): array
    {
        if ($reportIds === []) {
            return [];
        }

        $out = [];
        ToOrderIssueReportHistory::query()
            ->whereIn('report_id', $reportIds)
            ->orderByDesc('id')
            ->get()
            ->each(function ($h) use (&$out) {
                $out[$h->report_id][] = [
                    'action' => $h->action,
                    'user' => $h->user_name ?: 'System',
                    'at' => $this->fmt($h->created_at),
                    'changes' => array_map(function ($c) {
                        return [
                            'label' => $c['label'] ?? ($c['field'] ?? ''),
                            'old' => $this->displayValue($c['field'] ?? '', $c['old'] ?? null),
                            'new' => $this->displayValue($c['field'] ?? '', $c['new'] ?? null),
                        ];
                    }, is_array($h->changes) ? $h->changes : []),
                ];
            });

        return $out;
    }

    private function formatReport(ToOrderIssueReport $r, array $histories): array
    {
        return [
            'id' => $r->id,
            'sku' => $r->sku,
            'issue_text' => (string) $r->issue_text,
            'corrective_action' => (string) ($r->corrective_action ?? ''),
            'screenshot_url' => $this->publicUrl($r->screenshot_path),
            'video_url' => $this->publicUrl($r->video_path),
            'created_by' => $r->created_by ?: 'System',
            'created_at' => $this->fmt($r->created_at),
            'updated_by' => $r->updated_by ?: ($r->created_by ?: 'System'),
            'updated_at' => $this->fmt($r->updated_at),
            'history' => $histories[$r->id] ?? [],
        ];
    }

    /** @return array<int, array{field: string, label: string, old: mixed, new: mixed}> */
    private function diff(array $old, array $new): array
    {
        $changes = [];
        foreach (self::FIELD_LABELS as $field => $label) {
            $o = trim((string) ($old[$field] ?? ''));
            $n = trim((string) ($new[$field] ?? ''));
            if ($o !== $n) {
                $changes[] = ['field' => $field, 'label' => $label, 'old' => $o === '' ? null : $o, 'new' => $n === '' ? null : $n];
            }
        }

        return $changes;
    }

    private function writeHistory(ToOrderIssueReport $report, string $action, array $changes, string $userName, $userId): void
    {
        ToOrderIssueReportHistory::create([
            'report_id' => $report->id,
            'sku' => $report->sku,
            'action' => $action,
            'changes' => $changes ?: null,
            'user_name' => $userName,
            'user_id' => $userId,
        ]);
    }

    /** Stores under public/uploads/to-order-issues and returns the path relative to public/. */
    private function storeUpload($file, string $sku, string $kind): string
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        $name = Str::slug($sku) ?: 'sku';
        $name .= '-'.$kind.'-'.now()->format('YmdHis').'-'.Str::random(6).'.'.$ext;

        $dir = public_path(self::UPLOAD_DIR);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $file->move($dir, $name);

        return self::UPLOAD_DIR.'/'.$name;
    }

    private function publicUrl(?string $path): ?string
    {
        $p = trim((string) $path);

        return $p === '' ? null : '/'.ltrim($p, '/');
    }

    private function displayValue(string $field, $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($field === 'screenshot_path' || $field === 'video_path') {
            return basename((string) $value);
        }

        return (string) $value;
    }

    private function fmt($ts): string
    {
        return $ts ? $ts->copy()->timezone('America/Los_Angeles')->format('j M Y, g:i A') : '';
    }
}
