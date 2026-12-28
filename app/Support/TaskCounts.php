<?php

namespace App\Support;

use App\Console\Commands\AssignAmzListingVariationVerifyDailyTask;
use App\Console\Commands\AssignMissingMappingDailyTask;
use App\Http\Controllers\MarketPlace\AmzListingVariationVerifyController;
use App\Models\AutoChatEvent;
use App\Models\BadgeData;
use App\Models\Task;
use App\Support\Ace\AceBadgeProviders;
use App\Support\Ace\AceEngine;
use App\Support\Ace\AcePages;
use App\Support\Badges\BadgeCalculatorRegistry;
use App\Support\Badges\BadgeDataCatalog;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\LmpMissingChannelCounts;
use App\Support\Marketplace\MappingChannelCounts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Open Count / Close Count on tasks that come from a badge or counter.
 *
 * open_count is the counter when the task was created, close_count the same counter when it was
 * completed (Done or Partial). Difference is open_count - close_count.
 *
 * count_source remembers which counter a task follows: "marker:<link8>", "ace:<rule id>" or
 * "ace:<rule id>:<row id>".
 */
class TaskCounts
{
    public const SNAPSHOTS = 'ace_badge_snapshots';

    private const CLOSED = ['Done', 'Partial'];

    private const NUMERIC_OPS = ['gt', 'lt', 'gte', 'lte'];

    private static ?bool $ready = null;

    /** @var array<string, array{0: float|null, 1: int}> */
    private static array $live = [];

    /** @var array<int, AutoChatEvent|null> */
    private static array $rules = [];

    /** @var array<string, list<array<string, mixed>>|null> */
    private static array $pageRows = [];

    public static function ready(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            if (SchemaMemo::hasColumn('tasks', 'count_source') && SchemaMemo::hasTable(self::SNAPSHOTS)) {
                return self::$ready = true;
            }
            if (app()->runningUnitTests()) {
                return self::$ready = false;
            }
            if (DB::transactionLevel() > 0) {
                return false;
            }
            self::ensureSchema();
            SchemaMemo::flush();
            self::$ready = Schema::hasColumn('tasks', 'count_source');
            if (self::$ready) {
                self::backfillAll();
            }

            return self::$ready;
        } catch (\Throwable $e) {
            Log::warning('TaskCounts schema failed: '.$e->getMessage());

            return self::$ready = Schema::hasColumn('tasks', 'count_source');
        }
    }

    public static function ensureSchema(): void
    {
        $add = array_values(array_filter(['open_count', 'close_count', 'count_source'], fn ($c) => ! Schema::hasColumn('tasks', $c)));
        if ($add !== []) {
            Schema::table('tasks', function (Blueprint $table) use ($add) {
                foreach ($add as $col) {
                    if ($col === 'count_source') {
                        $table->string('count_source', 191)->nullable();
                    } else {
                        $table->decimal($col, 16, 2)->nullable();
                    }
                }
            });
        }
        if (! Schema::hasTable(self::SNAPSHOTS)) {
            Schema::create(self::SNAPSHOTS, function (Blueprint $table) {
                $table->string('page', 64)->primary();
                $table->json('values');
                $table->timestamp('updated_at')->nullable();
            });
        }
    }

    // ------------------------------------------------------------------
    // Creation
    // ------------------------------------------------------------------

    /**
     * Add the open count to a task row about to be inserted from an automated template.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function forInsert(array $data, ?object $template = null): array
    {
        try {
            if (! self::ready()) {
                return $data;
            }
            $marker = (string) ($template->link8 ?? '');
            if (! self::isMarker($marker)) {
                $marker = (string) ($data['link8'] ?? '');
            }
            $title = (string) ($data['title'] ?? '');

            if (self::isMarker($marker)) {
                $source = 'marker:'.$marker;
                $open = self::markerFromTitle($marker, $title) ?? self::live($source);
            } else {
                $aceId = (int) ($template->ace_id ?? 0);
                $ace = $aceId > 0 ? self::rule($aceId) : null;
                if (! $ace || $ace->trigger_type !== 'badge' || ! self::condition($ace)) {
                    return $data;
                }
                $source = 'ace:'.$aceId;
                $open = self::live($source) ?? self::aceFromTitle($ace, $title);
            }

            if ($open !== null) {
                $data['open_count'] = $open;
                $data['count_source'] = $source;
            }
        } catch (\Throwable $e) {
            Log::warning('TaskCounts open count failed: '.$e->getMessage());
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function markerInsert(string $marker, int|float $count): array
    {
        return self::ready() ? ['open_count' => $count, 'count_source' => 'marker:'.$marker] : [];
    }

    /**
     * Stamp the open count on the tasks an ATE rule just created.
     *
     * @param  list<int>  $taskIds
     * @param  array<string, mixed>  $row
     */
    public static function forAceTasks(AutoChatEvent $ace, array $taskIds, array $row): void
    {
        try {
            if ($taskIds === [] || ! self::ready()) {
                return;
            }
            $cond = self::condition($ace, $row);
            if (! $cond) {
                return;
            }
            $open = self::number(self::rowValue($row, $cond));
            if ($open === null) {
                return;
            }
            $source = 'ace:'.$ace->id;
            if ($ace->trigger_type !== 'badge') {
                $source .= ':'.AcePages::rowId($row);
            }
            DB::table('tasks')->whereIn('id', $taskIds)->update(['open_count' => $open, 'count_source' => mb_substr($source, 0, 191)]);
        } catch (\Throwable $e) {
            Log::warning('TaskCounts ATE open count failed: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Completion
    // ------------------------------------------------------------------

    public static function onStatusChange(Task $task): void
    {
        if (! $task->isDirty('status')) {
            return;
        }
        $new = (string) $task->status;
        $old = (string) $task->getOriginal('status');
        if (in_array($new, self::CLOSED, true)) {
            self::recordClose($task);

            return;
        }
        if (in_array($old, self::CLOSED, true) && $new !== 'Archived' && array_key_exists('close_count', $task->getAttributes())) {
            $task->setAttribute('close_count', null);
        }
    }

    public static function recordClose(Task $task): void
    {
        try {
            if (! self::ready()) {
                return;
            }
            $attrs = $task->getAttributes();
            if (! array_key_exists('open_count', $attrs)) {
                $stored = DB::table('tasks')->where('id', $task->id)->first(['open_count', 'close_count', 'count_source']);
                if (! $stored) {
                    return;
                }
                foreach ((array) $stored as $k => $v) {
                    $task->setAttribute($k, $v);
                }
                $attrs = $task->getAttributes();
            }
            $source = (string) ($attrs['count_source'] ?? '');
            if ($source === '') {
                $source = (string) self::deriveSource($attrs);
                if ($source === '') {
                    return;
                }
            }
            if ($attrs['open_count'] === null) {
                $open = self::fromTitle($source, (string) ($attrs['title'] ?? ''));
                if ($open === null) {
                    return;
                }
                $task->setAttribute('open_count', $open);
            }
            $task->setAttribute('count_source', $source);
            $close = self::live($source);
            if ($close !== null) {
                $task->setAttribute('close_count', $close);
            }
        } catch (\Throwable $e) {
            Log::warning('TaskCounts close count failed: '.$e->getMessage(), ['task_id' => $task->id]);
        }
    }

    // ------------------------------------------------------------------
    // Backfill for tasks created before counts were recorded
    // ------------------------------------------------------------------

    public static function backfillAll(): void
    {
        try {
            $markers = self::markers();
            $aceTemplates = self::aceTemplates();
            $hasRun = Schema::hasColumn('tasks', 'ace_run_id');
            DB::table('tasks')
                ->whereNull('open_count')
                ->where(function ($q) use ($markers, $aceTemplates, $hasRun) {
                    $q->whereIn('link8', $markers);
                    if ($aceTemplates !== []) {
                        $q->orWhereIn('automate_task_id', array_keys($aceTemplates));
                    }
                    if ($hasRun) {
                        $q->orWhereNotNull('ace_run_id');
                    }
                })
                ->select(array_merge(['id', 'title', 'link8', 'automate_task_id'], $hasRun ? ['ace_run_id'] : []))
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($aceTemplates, $hasRun) {
                    $runs = [];
                    if ($hasRun) {
                        $runIds = $rows->pluck('ace_run_id')->filter()->unique()->all();
                        if ($runIds !== [] && AceEngine::ready()) {
                            $runs = DB::table('auto_chat_event_runs')->whereIn('id', $runIds)->get(['id', 'ace_id', 'subject_key'])->keyBy('id')->all();
                        }
                    }
                    foreach ($rows as $r) {
                        $source = self::sourceFrom($r->link8, $aceTemplates[(int) $r->automate_task_id] ?? 0, $runs[$r->ace_run_id ?? 0] ?? null);
                        if ($source === null) {
                            continue;
                        }
                        $open = self::fromTitle($source, (string) $r->title);
                        if ($open !== null) {
                            DB::table('tasks')->where('id', $r->id)->update(['open_count' => $open, 'count_source' => $source]);
                        }
                    }
                });
        } catch (\Throwable $e) {
            Log::warning('TaskCounts backfill failed: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Browser badge snapshots
    // ------------------------------------------------------------------

    /** @param  list<array{key: string, label?: string, value: mixed}>  $values */
    public static function rememberBadges(string $page, array $values): void
    {
        try {
            if ($page === '' || $values === [] || ! self::ready()) {
                return;
            }
            $map = self::snapshot($page);
            foreach ($values as $b) {
                $n = self::number($b['value'] ?? null);
                if ($n !== null && ! empty($b['key'])) {
                    $map[(string) $b['key']] = ['label' => (string) ($b['label'] ?? ''), 'value' => $n];
                }
            }
            DB::table(self::SNAPSHOTS)->updateOrInsert(['page' => $page], ['values' => json_encode($map), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('TaskCounts badge snapshot failed: '.$e->getMessage());
        }
    }

    /** @return array<string, array{label: string, value: float}> */
    private static function snapshot(string $page): array
    {
        $raw = DB::table(self::SNAPSHOTS)->where('page', $page)->value('values');
        $map = $raw ? json_decode((string) $raw, true) : [];

        return is_array($map) ? $map : [];
    }

    // ------------------------------------------------------------------
    // Live values
    // ------------------------------------------------------------------

    public static function live(string $source): ?float
    {
        if (isset(self::$live[$source]) && time() - self::$live[$source][1] < 60) {
            return self::$live[$source][0];
        }
        $value = null;
        try {
            if (str_starts_with($source, 'marker:')) {
                $value = self::markerLive(substr($source, 7));
            } elseif (str_starts_with($source, 'ace:')) {
                [$aceId, $rowId] = self::splitAce($source);
                $ace = self::rule($aceId);
                if ($ace) {
                    $value = $ace->trigger_type === 'badge' ? self::badgeLive($ace) : self::rowLive($ace, $rowId);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('TaskCounts live value failed for '.$source.': '.$e->getMessage());
        }

        self::$live[$source] = [$value, time()];

        return $value;
    }

    private static function markerLive(string $marker): ?float
    {
        switch ($marker) {
            case LmpMissingDailyAutomatedTask::MARKER:
                return (float) LmpMissingChannelCounts::totalMissing(false);
            case MissingListingDailyAutomatedTask::MARKER:
                $totals = ListingChannelCounts::knownMissingLTotals();

                return $totals === null ? null : (float) $totals['all'];
            case AssignMissingMappingDailyTask::DEDUP_MARKER:
                return (float) MappingChannelCounts::cachedTotalOrZero();
            case AssignAmzListingVariationVerifyDailyTask::DEDUP_MARKER:
                return (float) AmzListingVariationVerifyController::freshMismatchCount();
        }

        return null;
    }

    private static function badgeLive(AutoChatEvent $ace): ?float
    {
        $cond = self::condition($ace);
        if (! $cond) {
            return null;
        }
        $page = (string) $ace->page;
        $key = $cond['column_key'];

        if (AceBadgeProviders::has($page)) {
            foreach (AceBadgeProviders::values($page) ?? [] as $b) {
                if ((string) $b['key'] === $key) {
                    return self::number($b['value']);
                }
            }

            return null;
        }

        $catalog = self::catalogLive($page, (string) ($cond['label'] ?? ''));
        if ($catalog !== null) {
            return $catalog;
        }

        $snap = self::snapshot($page)[$key] ?? null;

        return $snap ? self::number($snap['value'] ?? null) : null;
    }

    /** A badge the app already calculates server-side for the same page and label. */
    private static function catalogLive(string $page, string $label): ?float
    {
        $want = self::alias($label);
        if ($want === '') {
            return null;
        }
        foreach (BadgeDataCatalog::fieldLabels() as $catalogPage => $fields) {
            if (AcePages::pageKey($catalogPage) !== $page) {
                continue;
            }
            foreach ($fields as $field => $fieldLabel) {
                if (strtolower(self::alias($fieldLabel)) !== strtolower($want)) {
                    continue;
                }
                $calculator = BadgeCalculatorRegistry::find($catalogPage);
                $data = $calculator ? $calculator::calculate() : BadgeData::dataForPage($catalogPage);

                return self::number($data[$field] ?? null);
            }
        }

        return null;
    }

    private static function rowLive(AutoChatEvent $ace, string $rowId): ?float
    {
        if ($rowId === '') {
            return null;
        }
        $cacheKey = (string) $ace->page.'|'.(string) $ace->source_url.'|'.(int) $ace->created_by;
        if (! array_key_exists($cacheKey, self::$pageRows)) {
            self::$pageRows[$cacheKey] = null;
            self::$pageRows[$cacheKey] = AcePages::rows((string) $ace->page, $ace->source_url ?: null, $ace->created_by ? (int) $ace->created_by : null);
        }
        foreach (self::$pageRows[$cacheKey] ?? [] as $row) {
            if (AcePages::rowId($row) === $rowId) {
                $cond = self::condition($ace, $row);

                return $cond ? self::number(self::rowValue($row, $cond)) : null;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Sources
    // ------------------------------------------------------------------

    /** @return list<string> */
    private static function markers(): array
    {
        return [
            LmpMissingDailyAutomatedTask::MARKER,
            MissingListingDailyAutomatedTask::MARKER,
            AssignMissingMappingDailyTask::DEDUP_MARKER,
            AssignAmzListingVariationVerifyDailyTask::DEDUP_MARKER,
        ];
    }

    private static function isMarker(string $marker): bool
    {
        return in_array($marker, self::markers(), true);
    }

    /** @param  array<string, mixed>  $attrs */
    private static function deriveSource(array $attrs): ?string
    {
        $marker = (string) ($attrs['link8'] ?? '');
        if (self::isMarker($marker)) {
            return 'marker:'.$marker;
        }
        $aceId = 0;
        $autoId = (int) ($attrs['automate_task_id'] ?? 0);
        if ($autoId > 0 && SchemaMemo::hasColumn('automate_tasks', 'ace_id')) {
            $aceId = (int) DB::table('automate_tasks')->where('id', $autoId)->value('ace_id');
        }
        $run = null;
        $runId = (int) ($attrs['ace_run_id'] ?? 0);
        if ($aceId < 1 && $runId > 0 && AceEngine::ready()) {
            $run = DB::table('auto_chat_event_runs')->where('id', $runId)->first(['ace_id', 'subject_key']);
        }

        return self::sourceFrom($marker, $aceId, $run);
    }

    private static function sourceFrom(?string $marker, int $templateAceId, ?object $run): ?string
    {
        if (self::isMarker((string) $marker)) {
            return 'marker:'.$marker;
        }
        $aceId = $templateAceId > 0 ? $templateAceId : (int) ($run->ace_id ?? 0);
        $ace = $aceId > 0 ? self::rule($aceId) : null;
        if (! $ace || ! self::condition($ace)) {
            return null;
        }
        if ($ace->trigger_type === 'badge') {
            return 'ace:'.$aceId;
        }
        $subject = (string) ($run->subject_key ?? '');
        if (! str_starts_with($subject, 'row:')) {
            return null;
        }
        $rowId = (string) preg_replace('/:d:\d{4}-\d{2}-\d{2}$/', '', substr($subject, 4));

        return mb_substr('ace:'.$aceId.':'.$rowId, 0, 191);
    }

    /** @return array<int, int> */
    private static function aceTemplates(): array
    {
        if (! Schema::hasTable('automate_tasks') || ! Schema::hasColumn('automate_tasks', 'ace_id')) {
            return [];
        }

        return DB::table('automate_tasks')->where('ace_id', '>', 0)->pluck('ace_id', 'id')->map(fn ($v) => (int) $v)->all();
    }

    /** @return array{0: int, 1: string} */
    private static function splitAce(string $source): array
    {
        $parts = explode(':', $source, 3);

        return [(int) ($parts[1] ?? 0), (string) ($parts[2] ?? '')];
    }

    private static function rule(int $id): ?AutoChatEvent
    {
        if (! array_key_exists($id, self::$rules)) {
            self::$rules[$id] = AceEngine::ready() ? AutoChatEvent::query()->find($id) : null;
        }

        return self::$rules[$id];
    }

    /**
     * The condition whose value is the task's count.
     *
     * @param  array<string, mixed>|null  $row
     * @return array<string, mixed>|null
     */
    private static function condition(AutoChatEvent $ace, ?array $row = null): ?array
    {
        $conditions = AceEngine::conditionsOf($ace);
        if ($ace->trigger_type === 'badge') {
            return $conditions[0] ?? null;
        }
        if (! in_array($ace->trigger_type, ['column', 'chat_column'], true)) {
            return null;
        }
        foreach ($conditions as $c) {
            if (in_array($c['operator'], self::NUMERIC_OPS, true) && ($row === null || self::number(self::rowValue($row, $c)) !== null)) {
                return $c;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $row  @param  array<string, mixed>  $cond */
    private static function rowValue(array $row, array $cond): mixed
    {
        $key = (string) $cond['column_key'];
        foreach ([$key, self::alias((string) ($cond['label'] ?? '')), self::alias($key)] as $k) {
            if ($k !== '' && array_key_exists($k, $row)) {
                return $row[$k];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Counts written into titles
    // ------------------------------------------------------------------

    private static function fromTitle(string $source, string $title): ?float
    {
        if (str_starts_with($source, 'marker:')) {
            return self::markerFromTitle(substr($source, 7), $title);
        }
        [$aceId] = self::splitAce($source);
        $ace = self::rule($aceId);

        return $ace ? self::aceFromTitle($ace, $title) : null;
    }

    private static function markerFromTitle(string $marker, string $title): ?float
    {
        $prefix = match ($marker) {
            LmpMissingDailyAutomatedTask::MARKER => LmpMissingDailyAutomatedTask::TITLE.':',
            MissingListingDailyAutomatedTask::MARKER => MissingListingDailyAutomatedTask::TITLE.':',
            AssignMissingMappingDailyTask::DEDUP_MARKER => AssignMissingMappingDailyTask::TITLE_BASE.':',
            AssignAmzListingVariationVerifyDailyTask::DEDUP_MARKER => '(MISMATCH:',
            default => null,
        };
        if ($prefix === null || ! preg_match('/'.preg_quote($prefix, '/').'\s*([\d,]+)/i', $title, $m)) {
            return null;
        }

        return self::number($m[1]);
    }

    private static function aceFromTitle(AutoChatEvent $ace, string $title): ?float
    {
        $cond = self::condition($ace);
        if (! $cond) {
            return null;
        }
        $names = array_filter([self::alias((string) ($cond['label'] ?? '')), self::alias((string) $cond['column_key'])]);
        $title = trim((string) preg_replace('/\s*\[Auto:[^\]]*\]\s*$/i', '', $title));
        $opt = is_array($ace->task_options) ? $ace->task_options : [];
        $templates = array_merge([(string) $ace->task_title], array_map('strval', (array) ($opt['titles'] ?? [])));

        foreach (array_unique($templates) as $tpl) {
            $tpl = trim($tpl);
            $parts = preg_split('/(\{[a-z0-9_]+\})/i', $tpl, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
            $regex = '';
            $found = false;
            foreach ($parts as $part) {
                if (preg_match('/^\{([a-z0-9_]+)\}$/i', $part, $m)) {
                    if (! $found && in_array($m[1], $names, true)) {
                        $regex .= '(-?\d[\d,]*(?:\.\d+)?)';
                        $found = true;
                    } else {
                        $regex .= '.*?';
                    }
                } else {
                    $regex .= preg_quote($part, '/');
                }
            }
            if ($found && preg_match('/^'.$regex.'$/u', $title, $m)) {
                return self::number($m[1]);
            }
        }

        return null;
    }

    private static function alias(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9_]+/i', '_', $name), '_');
    }

    private static function number(mixed $value): ?float
    {
        if ($value === null || is_bool($value) || ! is_scalar($value)) {
            return null;
        }
        $text = str_replace(',', '', trim((string) $value));

        return is_numeric($text) ? round((float) $text, 2) : null;
    }
}
