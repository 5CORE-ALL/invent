<?php

namespace App\Http\Controllers\MarketPlace\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Columns deleted from a category tab on a channel whose category defines the attributes itself (Temu).
 * The marketplace still lists the attribute for the category, so the deletion is remembered per tab and the
 * column stays off every SKU of that tab until somebody adds it again.
 *
 * Needs the host controller's t(), categoryHash() and aspectKey().
 */
trait RemembersDeletedColumns
{
    /** @var array<string, array<string, true>> category hash => keys of the columns deleted from that tab */
    private array $removedMemo = [];

    private ?bool $removedTableReady = null;

    /** The table of deleted columns is created the first time it is needed (a deploy is git pull, not always migrate). */
    private function removedTable(): ?string
    {
        $table = $this->t('removed_columns');
        if ($this->removedTableReady === null) {
            try {
                if (! Schema::hasTable($table)) {
                    Schema::create($table, function (\Illuminate\Database\Schema\Blueprint $blueprint) {
                        $blueprint->id();
                        $blueprint->char('category_hash', 40);
                        $blueprint->string('category', 500)->nullable();
                        $blueprint->string('name', 191);
                        $blueprint->string('name_key', 191);
                        $blueprint->unsignedBigInteger('removed_by')->nullable();
                        $blueprint->timestamps();
                        $blueprint->unique(['category_hash', 'name_key']);
                    });
                }
                $this->removedTableReady = Schema::hasTable($table);
            } catch (\Throwable $e) {
                Log::warning('Deleted columns table could not be created', ['table' => $table, 'error' => $e->getMessage()]);
                $this->removedTableReady = false;
            }
        }

        return $this->removedTableReady ? $table : null;
    }

    /** @return array<string, true> */
    private function removedKeys(string $category): array
    {
        $hash = $this->categoryHash($category);
        if (! isset($this->removedMemo[$hash])) {
            $this->removedMemo[$hash] = [];
            $table = $this->removedTable();
            if ($table !== null) {
                foreach (DB::table($table)->where('category_hash', $hash)->pluck('name_key') as $key) {
                    $this->removedMemo[$hash][(string) $key] = true;
                }
            }
        }

        return $this->removedMemo[$hash];
    }

    /**
     * @param  array<string, mixed>  $specifics
     * @param  array<string, true>  $removed
     * @return array<string, mixed>
     */
    private function withoutRemoved(array $specifics, array $removed): array
    {
        if ($removed === []) {
            return $specifics;
        }
        foreach (array_keys($specifics) as $name) {
            if (isset($removed[$this->aspectKey((string) $name)])) {
                unset($specifics[$name]);
            }
        }

        return $specifics;
    }

    /** Remembers the columns just deleted from the tab of $category. @param array<string, string> $names name key => name */
    private function rememberRemoved(Request $request, string $category, array $names): void
    {
        $table = $this->removedTable();
        if ($table === null) {
            return;
        }
        $category = trim($category);
        $hash = $this->categoryHash($category);
        foreach ($names as $nameKey => $name) {
            if (! DB::table($table)->where('category_hash', $hash)->where('name_key', $nameKey)->exists()) {
                DB::table($table)->insert([
                    'category_hash' => $hash,
                    'category' => mb_substr($category, 0, 500),
                    'name' => $name,
                    'name_key' => $nameKey,
                    'removed_by' => $request->user()?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
        unset($this->removedMemo[$hash]);
    }

    /** A column added again by hand is wanted on the tab again. */
    public function addColumn(Request $request)
    {
        $table = $this->removedTable();
        if ($table !== null) {
            $category = trim((string) $request->input('category', ''));
            $keys = [];
            foreach (array_merge((array) $request->input('names', []), $request->filled('name') ? [$request->input('name')] : []) as $candidate) {
                $key = $this->aspectKey(trim((string) $candidate));
                if ($key !== '') {
                    $keys[] = $key;
                }
            }
            if ($keys !== []) {
                $hash = $this->categoryHash($category);
                DB::table($table)->where('category_hash', $hash)->whereIn('name_key', $keys)->delete();
                unset($this->removedMemo[$hash]);
            }
        }

        return parent::addColumn($request);
    }
}
