<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Promoted Stores charges for eBay 1 / 2 / 3.
 *
 * The Marketing API does not support Promoted Stores ("Promoted Display") campaigns, so the only source is the
 * billing record: Trading API GetAccount, entry type PromotedDisplayFee. Its memo carries the campaign id, click
 * date, clicks and average CPC. Read-only on eBay.
 */
class EbayPromotedStoreChargeService
{
    public const ACCOUNTS = [
        'ebay1' => EbayApiService::class,
        'ebay2' => Ebay2ApiService::class,
        'ebay3' => EbayThreeApiService::class,
    ];

    public const ENTRY_TYPES = ['PromotedDisplayFee', 'PromotedDisplayFeeCredit'];

    public const MAX_DAYS = 90;

    private const WINDOW_DAYS = 30;

    /** Fetch the last $days of charges for one account and save them. Returns the number of charges eBay returned. */
    public function sync(string $account, int $days = 30): int
    {
        $service = self::ACCOUNTS[$account] ?? null;
        if (! $service) {
            throw new RuntimeException("Unknown eBay account: {$account}");
        }
        $token = app($service)->generateBearerToken();
        if (! $token) {
            throw new RuntimeException("No eBay token for {$account}");
        }

        $days = max(1, min(self::MAX_DAYS, $days));
        $to = CarbonImmutable::now('UTC')->subMinutes(2);
        $start = $to->subDays($days);
        $saved = 0;

        while ($to->greaterThan($start)) {
            $from = $to->subDays(self::WINDOW_DAYS)->max($start);
            $page = 1;
            do {
                $result = self::parseResponse($this->getAccount($token, $from, $to, $page));
                $saved += $this->save($account, $result['entries']);
                $page++;
            } while ($page <= $result['pages']);
            $to = $from;
        }

        return $saved;
    }

    private function getAccount(string $token, CarbonImmutable $from, CarbonImmutable $to, int $page): string
    {
        $format = 'Y-m-d\TH:i:s.000\Z';
        $xml = '<?xml version="1.0" encoding="utf-8"?><GetAccountRequest xmlns="urn:ebay:apis:eBLBaseComponents">'
            .'<AccountHistorySelection>BetweenSpecifiedDates</AccountHistorySelection>'
            .'<BeginDate>'.$from->format($format).'</BeginDate><EndDate>'.$to->format($format).'</EndDate>'
            .'<ExcludeBalance>true</ExcludeBalance>'
            ."<Pagination><EntriesPerPage>2000</EntriesPerPage><PageNumber>{$page}</PageNumber></Pagination>"
            .'</GetAccountRequest>';

        $response = Http::withHeaders([
            'X-EBAY-API-CALL-NAME' => 'GetAccount',
            'X-EBAY-API-SITEID' => '0',
            'X-EBAY-API-COMPATIBILITY-LEVEL' => '1189',
            'X-EBAY-API-IAF-TOKEN' => $token,
        ])->timeout(90)->withBody($xml, 'text/xml')->post('https://api.ebay.com/ws/api.dll');

        if (! $response->successful()) {
            throw new RuntimeException('eBay GetAccount HTTP '.$response->status());
        }

        return $response->body();
    }

    /**
     * @return array{pages: int, entries: list<array<string, string>>} only the Promoted Stores entries, every field as eBay sent it
     */
    public static function parseResponse(string $body): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            throw new RuntimeException('eBay GetAccount returned an unreadable response');
        }
        if ((string) $xml->Ack === 'Failure') {
            throw new RuntimeException('eBay GetAccount: '.((string) $xml->Errors->LongMessage ?: 'request failed'));
        }

        $entries = [];
        foreach ($xml->AccountEntries->AccountEntry ?? [] as $entry) {
            if (! in_array((string) $entry->AccountDetailsEntryType, self::ENTRY_TYPES, true)) {
                continue;
            }
            $raw = [];
            foreach ($entry->children() as $name => $node) {
                $raw[$name] = $node->count() ? json_encode($node) : (string) $node;
                if (isset($node['currencyID'])) {
                    $raw['Currency'] = (string) $node['currencyID'];
                }
            }
            $entries[] = $raw;
        }

        return ['pages' => max(1, (int) ($xml->PaginationResult->TotalNumberOfPages ?? 1)), 'entries' => $entries];
    }

    /**
     * Table columns for one raw entry.
     *
     * @param  array<string, string>  $raw
     * @return array<string, mixed>
     */
    public static function toRow(string $account, array $raw): array
    {
        $memo = $raw['Memo'] ?? '';
        $find = fn (string $pattern) => preg_match($pattern, $memo, $m) ? str_replace(',', '', $m[1]) : null;

        $type = $raw['AccountDetailsEntryType'] ?? '';
        $amount = (float) ($raw['GrossDetailAmount'] ?? 0);
        if (str_ends_with($type, 'Credit')) {
            $amount = -abs($amount);
        }

        $reference = $raw['RefNumber'] ?? '';
        $key = ($reference !== '' && $reference !== '0')
            ? $reference
            : sha1(implode('|', [$raw['Date'] ?? '', $type, $raw['GrossDetailAmount'] ?? '', $memo]));

        return [
            'account' => $account,
            'entry_key' => $key,
            'entry_date' => isset($raw['Date']) ? CarbonImmutable::parse($raw['Date'])->utc()->format('Y-m-d H:i:s') : null,
            'entry_type' => $type,
            'campaign_id' => $find('/Campaign:\s*(\d+)/'),
            'click_date' => $find('/Clicks Date:\s*(\d{4}-\d{2}-\d{2})/'),
            'clicks' => $find('/Total Clicks:\s*([\d,]+)/'),
            'avg_cpc' => $find('/Average CPC:\s*\$?([\d,]*\.?\d+)/'),
            'amount' => $amount,
            'raw' => json_encode($raw),
        ];
    }

    /** @param  list<array<string, string>>  $entries */
    private function save(string $account, array $entries): int
    {
        if (! $entries) {
            return 0;
        }
        $now = now();
        $rows = array_map(
            fn (array $raw) => self::toRow($account, $raw) + ['created_at' => $now, 'updated_at' => $now],
            $entries
        );
        DB::table('ebay_promoted_store_charges')->upsert(
            $rows,
            ['account', 'entry_key'],
            ['entry_date', 'entry_type', 'campaign_id', 'click_date', 'clicks', 'avg_cpc', 'amount', 'raw', 'updated_at']
        );

        return count($rows);
    }
}
