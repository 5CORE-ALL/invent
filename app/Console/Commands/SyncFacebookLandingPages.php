<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Fills the "Landing page" column of /facebook-all-ads-sheet with the Website URL
 * each campaign's ads send people to (Ads Manager → ad → Destination → Website URL).
 *
 * One account-level call to /ads with the creative expanded covers every campaign.
 * Per campaign the most-used URL among its ACTIVE ads wins (falls back to any ad).
 * URLs typed by hand in the sheet (source = 'manual') are kept unless --overwrite.
 */
class SyncFacebookLandingPages extends Command
{
    protected $signature = 'facebook:sync-landing-pages
                            {--ad-account= : Meta ad account id (default: services.meta.sheet_ad_account_id)}
                            {--overwrite : Also replace URLs that were typed in manually}
                            {--dry-run : Print what would be saved, change nothing}';

    protected $description = 'Pull each campaign\'s Website URL (landing page) from its Meta ad creatives';

    public function handle(): int
    {
        if (! Schema::hasTable('facebook_campaign_landing_pages')) {
            $this->error('Table facebook_campaign_landing_pages is missing — run the migration first.');

            return 1;
        }

        $acct = trim((string) ($this->option('ad-account') ?: config('services.meta.sheet_ad_account_id')));
        if ($acct === '') {
            $this->error('No ad account given and services.meta.sheet_ad_account_id is empty.');

            return 1;
        }
        if (! str_starts_with($acct, 'act_')) {
            $acct = 'act_' . $acct;
        }

        $token   = config('services.meta.access_token');
        $baseUrl = config('services.meta.base_url', 'https://graph.facebook.com/' . config('services.meta.api_version', 'v21.0'));
        if (! $token) {
            $this->error('META_ACCESS_TOKEN is not configured.');

            return 1;
        }

        // campaign_id => [active => [url => count], other => [url => count]]
        $found     = [];
        $adsSeen   = 0;
        $adsNoUrl  = 0;
        $pages     = 0;
        $url       = "{$baseUrl}/{$acct}/ads";

        // Some creative sub-fields are rejected for certain tokens/apps with
        // "(#200) Provide valid app ID", which fails the whole request. Probe each one
        // on a tiny request and only ask for the ones this token is allowed to read.
        $creativeFields = $this->workingCreativeFields($baseUrl, $acct, $token);
        if ($creativeFields === []) {
            $this->error('Meta rejected every creative field for this token — cannot read the Website URL.');

            return 1;
        }
        $this->line('Reading creative fields: ' . implode(', ', $creativeFields));

        $params    = [
            'access_token' => $token,
            'fields'       => 'campaign_id,effective_status,creative{' . implode(',', $creativeFields) . '}',
            'limit'        => 100,
        ];

        do {
            $response = Http::timeout(120)->get($url, $params);
            if (! $response->successful()) {
                $msg = $response->json('error.message') ?? $response->body();
                Log::error('facebook:sync-landing-pages failed', ['body' => $response->body()]);
                $this->error("Meta API error: {$msg}");

                return 1;
            }

            foreach ($response->json('data') ?? [] as $ad) {
                $cid = trim((string) ($ad['campaign_id'] ?? ''));
                if ($cid === '') {
                    continue;
                }
                $adsSeen++;
                $landing = $this->extractUrl((array) ($ad['creative'] ?? []));
                if ($landing === null) {
                    $adsNoUrl++;
                    continue;
                }
                $bucket = strtoupper((string) ($ad['effective_status'] ?? '')) === 'ACTIVE' ? 'active' : 'other';
                $found[$cid][$bucket][$landing] = ($found[$cid][$bucket][$landing] ?? 0) + 1;
            }

            $url    = $response->json('paging.next');
            $params = [];   // the next URL already carries every parameter
        } while ($url && ++$pages < 200);

        $this->info("Read {$adsSeen} ad(s) from {$acct}; {$adsNoUrl} had no website URL in the creative.");

        $manual = $this->option('overwrite')
            ? []
            : DB::table('facebook_campaign_landing_pages')->where('source', 'manual')->pluck('campaign_id')->flip()->all();

        $saved = 0;
        $kept  = 0;
        foreach ($found as $cid => $buckets) {
            $counts = $buckets['active'] ?? $buckets['other'] ?? [];
            if ($counts === []) {
                continue;
            }
            arsort($counts);
            $landing = (string) array_key_first($counts);

            if (isset($manual[(string) $cid])) {
                $kept++;
                continue;
            }

            $this->line("  {$cid}  {$landing}");
            if (! $this->option('dry-run')) {
                DB::table('facebook_campaign_landing_pages')->updateOrInsert(
                    ['campaign_id' => (string) $cid],
                    ['url' => $landing, 'source' => 'auto', 'updated_at' => now()]
                );
            }
            $saved++;
        }

        $this->info(($this->option('dry-run') ? '[dry-run] would save ' : 'Saved ')
            . "{$saved} campaign landing page(s); {$kept} manual value(s) kept; "
            . count($found) . ' campaign(s) had at least one ad with a URL.');
        Log::info('facebook:sync-landing-pages done', compact('adsSeen', 'adsNoUrl', 'saved', 'kept'));

        return 0;
    }

    /**
     * @return list<string>  creative sub-fields Meta accepts for this token
     */
    private function workingCreativeFields(string $baseUrl, string $acct, string $token): array
    {
        $ok = [];
        foreach (['object_story_spec', 'object_url', 'asset_feed_spec', 'template_url_spec'] as $field) {
            $r = Http::timeout(60)->get("{$baseUrl}/{$acct}/ads", [
                'access_token' => $token,
                'fields'       => "campaign_id,creative{{$field}}",
                'limit'        => 5,
            ]);
            if ($r->successful()) {
                $ok[] = $field;
                $this->line("  creative.{$field}: ok");
            } else {
                $this->warn("  creative.{$field}: rejected — " . ($r->json('error.message') ?? $r->status()));
            }
        }

        return $ok;
    }

    /**
     * Website URL of one ad creative, checking every place Meta stores it.
     *
     * @param  array<string, mixed>  $creative
     */
    private function extractUrl(array $creative): ?string
    {
        $spec = (array) ($creative['object_story_spec'] ?? []);
        $link = (array) ($spec['link_data'] ?? []);
        $vid  = (array) ($spec['video_data'] ?? []);

        $candidates = [
            $link['link'] ?? null,
            $link['call_to_action']['value']['link'] ?? null,
            $vid['call_to_action']['value']['link'] ?? null,
            $creative['object_url'] ?? null,
            $creative['template_url_spec']['web']['url'] ?? null,
        ];
        foreach ((array) ($link['child_attachments'] ?? []) as $child) {
            $candidates[] = $child['link'] ?? null;
        }
        foreach ((array) ($creative['asset_feed_spec']['link_urls'] ?? []) as $lu) {
            $candidates[] = $lu['website_url'] ?? null;
        }

        foreach ($candidates as $c) {
            $c = trim((string) $c);
            if ($c !== '' && preg_match('#^https?://#i', $c)) {
                return $c;
            }
        }

        return null;
    }
}
