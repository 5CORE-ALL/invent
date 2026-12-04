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
                            {--dry-run : Print what would be saved, change nothing}
                            {--guess-missing : After the sync, fill still-empty campaigns by product keywords in their name (saved as source=guess)}
                            {--audit : Only list saved landing pages that disagree with the product named in the campaign}
                            {--probe : Only test which /ads requests Meta accepts (diagnostics)}';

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

        if ($this->option('audit')) {
            return $this->audit($acct);
        }

        if ($this->option('probe')) {
            return $this->probe($baseUrl, $acct, $token);
        }

        // Step 1 — every ad: its campaign, status and creative id (light request).
        $ads   = [];   // [campaign_id, active(bool), creative_id]
        $pages  = 0;
        $url    = "{$baseUrl}/{$acct}/ads";
        $after  = null;
        do {
            // Paginate with the `after` cursor on the same request (Meta's ready-made
            // paging.next link is rejected with "(#200) Provide valid app ID" here).
            $params = [
                'access_token' => $token,
                'fields'       => 'campaign_id,effective_status,creative{id}',
                'limit'        => 100,
                // /ads hides archived ads by default — ask for every status.
                'effective_status' => json_encode([
                    'ACTIVE', 'PAUSED', 'ARCHIVED', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED', 'IN_PROCESS',
                    'PENDING_REVIEW', 'DISAPPROVED', 'PREAPPROVED', 'PENDING_BILLING_INFO', 'WITH_ISSUES',
                ]),
            ];
            if ($after) {
                $params['after'] = $after;
            }
            $response = $this->getWithRetry($url, $params);
            if (! $response->successful()) {
                $msg = $response->json('error.message') ?? $response->body();
                Log::error('facebook:sync-landing-pages ads list failed', ['body' => $response->body()]);
                $this->error("Meta API error (ads list, page " . ($pages + 1) . ', ' . count($ads) . ' ads so far): ' . $msg);
                $this->line('  ' . substr((string) $response->body(), 0, 400));

                return 1;
            }
            foreach ($response->json('data') ?? [] as $ad) {
                $cid = trim((string) ($ad['campaign_id'] ?? ''));
                $crt = trim((string) ($ad['creative']['id'] ?? ''));
                if ($cid === '' || $crt === '') {
                    continue;
                }
                $ads[] = [$cid, strtoupper((string) ($ad['effective_status'] ?? '')) === 'ACTIVE', $crt];
            }
            $after = $response->json('paging.next') ? $response->json('paging.cursors.after') : null;
        } while ($after && ++$pages < 500);

        // Step 2 — read the creatives in small batches. A batch Meta rejects
        // ("(#200) Provide valid app ID" on some creatives) is split in half until
        // the single bad creative is isolated and skipped; the rest still load.
        $creativeIds = array_values(array_unique(array_column($ads, 2)));
        $this->info(count($ads) . ' ad(s), ' . count($creativeIds) . ' creative(s) in ' . $acct . '.');
        $urlByCreative = [];
        $badCreatives  = [];
        $storyByCreative = [];
        foreach (array_chunk($creativeIds, 25) as $chunk) {
            $this->readCreatives($baseUrl, $token, $chunk, $urlByCreative, $badCreatives, $storyByCreative);
        }

        // Fallback — ads built from an existing Page post carry no URL in the creative;
        // the destination is on the post's attachment ("unshimmed_url" = the real link).
        $fromPost = 0;
        $storyIds = array_values(array_unique($storyByCreative));
        $urlByStory = [];
        foreach (array_chunk($storyIds, 25) as $chunk) {
            $this->readPosts($baseUrl, $token, $chunk, $urlByStory);
        }
        foreach ($storyByCreative as $crt => $story) {
            if (isset($urlByStory[$story])) {
                $urlByCreative[$crt] = $urlByStory[$story];
                $fromPost++;
            }
        }
        $this->info("Post fallback: " . count($storyByCreative) . " creative(s) without a URL, {$fromPost} resolved from their post.");
        if ($badCreatives !== []) {
            $this->warn(count($badCreatives) . ' creative(s) were rejected by Meta and skipped: '
                . implode(', ', array_slice($badCreatives, 0, 10)) . (count($badCreatives) > 10 ? ' …' : ''));
        }

        // campaign_id => [active => [url => count], other => [url => count]]
        $found    = [];
        $adsSeen  = count($ads);
        $adsNoUrl = 0;
        foreach ($ads as [$cid, $isActive, $crt]) {
            $landing = $urlByCreative[$crt] ?? null;
            if ($landing === null) {
                $adsNoUrl++;
                continue;
            }
            $bucket = $isActive ? 'active' : 'other';
            $found[$cid][$bucket][$landing] = ($found[$cid][$bucket][$landing] ?? 0) + 1;
        }

        $this->info("Read {$adsSeen} ad(s) from {$acct}; {$adsNoUrl} had no website URL in the creative.");

        $this->syncMedia($baseUrl, $token, $ads, $creativeIds, $acct);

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

        if ($this->option('guess-missing')) {
            $this->guessMissing($acct);
        }

        return 0;
    }

    /**
     * Product keyword (in the campaign name) => collection page already used by other
     * campaigns. First match wins, so specific phrases come before general ones.
     */
    private const NAME_RULES = [
        '/music\s*schools?/i'                      => '/pages/music-school-partner-2',
        '/dropship/i'                              => '/pages/dropshipping',
        '/wholesale/i'                             => '/pages/wholesale',
        '/wire?less\s*mic|wirles\s*mic/i'          => '/collections/wireless-microphone',
        '/instru(mental)?\s*mic|congo/i'           => '/collections/instrumental-microphone',
        '/drum\s*mic/i'                            => '/collections/drum-mic-kits',
        '/dy[a-z]*nm?[a-z]*\s*mic/i'               => '/collections/dynamic-microphone',
        '/mic\s*st(a)?nd/i'                        => '/collections/mic-stand-2',
        '/mixers?/i'                               => '/collections/audio-mixer-mx-l',
        '/speaker\s*stands?|spk\s*stnd/i'         => '/collections/speaker-stand',
        '/car\s*audio/i'                           => '/collections/passive-speaker',
        '/guitar\s*accessor|^GA\s/i'              => '/collections/guitar-accessories',
        '/guitar\s*stools?/i'                      => '/collections/guitar-stools',
        '/guitar\s*stands?|gitr\s*snd|\bGSS\b|\bGSH\b/i' => '/collections/guitar-stand',
        '/keyboard|kybrd|piano\s*bench|pin\s*bnch|\bKS\s*2X/i' => '/collections/keyboard-bench',
        '/drum\s*throne|^(parent\s+)?DS\b/i'      => '/collections/drum-stools',
        '/drum\s*setup/i'                          => '/collections/drum-collection',
    ];

    /** Fill campaigns that still have no landing page from the keyword rules above. */
    private function guessMissing(string $acct): void
    {
        $accId = DB::table('meta_ad_accounts')->where('meta_id', $acct)->value('id');
        if (! $accId) {
            $this->warn("Ad account {$acct} is not in meta_ad_accounts — no guesses made.");

            return;
        }

        $have = DB::table('facebook_campaign_landing_pages')->pluck('campaign_id')->flip()->all();
        $made = 0;
        $skipped = [];
        foreach (DB::table('meta_campaigns')->where('ad_account_id', $accId)->orderByDesc('synced_at')->get(['meta_id', 'name'])->unique('meta_id') as $c) {
            $cid = (string) $c->meta_id;
            if (isset($have[$cid])) {
                continue;
            }
            $guess = null;
            foreach (self::NAME_RULES as $re => $path) {
                if (preg_match($re, (string) $c->name)) {
                    $guess = 'https://www.5core.com' . $path;
                    break;
                }
            }
            if ($guess === null) {
                $skipped[] = $c->name;
                continue;
            }
            $this->line("  guess {$cid}  {$guess}   <- {$c->name}");
            if (! $this->option('dry-run')) {
                DB::table('facebook_campaign_landing_pages')->updateOrInsert(
                    ['campaign_id' => $cid],
                    ['url' => $guess, 'source' => 'guess', 'updated_at' => now()]
                );
            }
            $made++;
        }
        $this->info("Guessed {$made} landing page(s) from campaign names; " . count($skipped) . ' left blank (no clear product in the name).');
    }

    /**
     * Media column: every picture / video of the campaign's ads (carousel cards, multi-image
     * and multi-video ads included), small thumbnails only, capped per campaign.
     *
     * @param  list<array{0: string, 1: bool, 2: string}>  $ads
     * @param  list<string>  $creativeIds
     */
    private function syncMedia(string $baseUrl, string $token, array $ads, array $creativeIds, string $acct): void
    {
        if (! Schema::hasTable('facebook_campaign_media')) {
            $this->warn('Table facebook_campaign_media is missing — run the migration to fill the Media column.');

            return;
        }
        $hasItems = Schema::hasColumn('facebook_campaign_media', 'items');

        $info = [];
        $bad  = [];
        foreach (array_chunk($creativeIds, 25) as $chunk) {
            $this->readMedia($baseUrl, $token, $chunk, $info, $bad);
        }
        $this->resolveMediaThumbs($baseUrl, $token, $acct, $info);

        // Per campaign: ACTIVE ads first, each distinct creative once, items de-duplicated.
        $byCampaign = [];
        foreach ($ads as [$cid, $isActive, $crt]) {
            if (isset($info[$crt])) {
                $byCampaign[$cid][] = [$isActive, $crt];
            }
        }

        $saved = 0;
        $multi = 0;
        $types = [];
        foreach ($byCampaign as $cid => $list) {
            usort($list, fn ($a, $b) => (int) $b[0] <=> (int) $a[0]);
            $first = $info[$list[0][1]];
            $items = [];
            $seen  = [];
            $used  = [];
            foreach ($list as [, $crt]) {
                if (isset($used[$crt])) {
                    continue;
                }
                $used[$crt] = true;
                foreach ($info[$crt]['items'] as $it) {
                    $key = $it['video_id'] ?: $it['thumb'];
                    if ($key === null || isset($seen[$key]) || count($items) >= 12) {
                        continue;
                    }
                    $seen[$key] = true;
                    $items[] = $it;
                }
            }
            if ($items === []) {
                continue;
            }
            $types[$first['media_type']] = ($types[$first['media_type']] ?? 0) + 1;
            if (count($items) > 1) {
                $multi++;
            }
            if (! $this->option('dry-run')) {
                $row = [
                    'creative_id'   => $list[0][1],
                    'media_type'    => $first['media_type'],
                    'thumbnail_url' => $items[0]['thumb'],
                    'image_url'     => $items[0]['full'],
                    'video_id'      => $items[0]['video_id'],
                    'media_count'   => count($items),
                    'updated_at'    => now(),
                ];
                if ($hasItems) {
                    $row['items'] = json_encode($items);
                }
                DB::table('facebook_campaign_media')->updateOrInsert(['campaign_id' => (string) $cid], $row);
            }
            $saved++;
        }
        $this->info(($this->option('dry-run') ? '[dry-run] would save ' : 'Saved ')
            . "media for {$saved} campaign(s) ({$multi} with several items) " . json_encode($types)
            . (count($bad) ? '; ' . count($bad) . ' creative(s) unreadable' : '') . '.');
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, array<string, mixed>>  $info
     * @param  list<string>  $bad
     */
    private function readMedia(string $baseUrl, string $token, array $ids, array &$info, array &$bad): void
    {
        $r = $this->getWithRetry($baseUrl . '/', [
            'access_token'     => $token,
            'ids'              => implode(',', $ids),
            'fields'           => 'thumbnail_url,image_url,video_id,object_type,object_story_spec,asset_feed_spec',
            'thumbnail_width'  => 240,
            'thumbnail_height' => 240,
        ], count($ids) === 1 ? 1 : 3);

        if ($r->successful()) {
            foreach ((array) $r->json() as $id => $c) {
                $c      = (array) $c;
                $spec   = (array) ($c['object_story_spec'] ?? []);
                $link   = (array) ($spec['link_data'] ?? []);
                $vid    = (array) ($spec['video_data'] ?? []);
                $feed   = (array) ($c['asset_feed_spec'] ?? []);
                $kids   = (array) ($link['child_attachments'] ?? []);
                $videoId = (string) ($c['video_id'] ?? $vid['video_id'] ?? '');

                $items = [];
                $mk = fn (string $type, ?string $thumb, ?string $full = null, ?string $video = null, ?string $hash = null) => [
                    'type' => $type, 'thumb' => $thumb, 'full' => $full ?: $thumb, 'video_id' => $video ?: null, 'hash' => $hash ?: null,
                ];

                if (count($kids) > 1) {                       // carousel cards
                    $type = 'carousel';
                    foreach ($kids as $k) {
                        $kv = (string) ($k['video_id'] ?? '');
                        $items[] = $mk($kv !== '' ? 'video' : 'image', $k['picture'] ?? null, $k['picture'] ?? null, $kv, $k['image_hash'] ?? null);
                    }
                } elseif ((array) ($feed['images'] ?? []) !== [] || (array) ($feed['videos'] ?? []) !== []) {   // multi-media ad
                    foreach ((array) ($feed['videos'] ?? []) as $v) {
                        $items[] = $mk('video', $v['thumbnail_url'] ?? null, $v['thumbnail_url'] ?? null, (string) ($v['video_id'] ?? ''));
                    }
                    foreach ((array) ($feed['images'] ?? []) as $im) {
                        $items[] = $mk('image', $im['url'] ?? null, $im['url'] ?? null, null, $im['hash'] ?? null);
                    }
                    $type = count($items) > 1 ? 'carousel' : ($videoId !== '' || ($items[0]['type'] ?? '') === 'video' ? 'video' : 'image');
                } else {                                      // single image / video
                    $isVideo = $videoId !== '' || strtoupper((string) ($c['object_type'] ?? '')) === 'VIDEO';
                    $type    = $isVideo ? 'video' : 'image';
                    $thumb   = $c['thumbnail_url'] ?? $vid['image_url'] ?? $link['picture'] ?? $c['image_url'] ?? null;
                    $items[] = $mk($type, $thumb, $c['image_url'] ?? $link['picture'] ?? $vid['image_url'] ?? $thumb, $videoId, $link['image_hash'] ?? null);
                }

                $info[(string) $id] = ['media_type' => $type, 'items' => $items];
            }

            return;
        }

        if (count($ids) === 1) {
            $bad[] = $ids[0];

            return;
        }
        $half = intdiv(count($ids), 2);
        $this->readMedia($baseUrl, $token, array_slice($ids, 0, $half), $info, $bad);
        $this->readMedia($baseUrl, $token, array_slice($ids, $half), $info, $bad);
    }

    /**
     * Small (≈128px) pictures for items that only carry an image hash or a video id, so a
     * row with 10 cards stays light. Fills thumb/full in place and drops items with no picture.
     *
     * @param  array<string, array<string, mixed>>  $info
     */
    private function resolveMediaThumbs(string $baseUrl, string $token, string $acct, array &$info): void
    {
        $hashes = [];
        $videos = [];
        foreach ($info as $row) {
            foreach ($row['items'] as $it) {
                if ($it['hash']) {
                    $hashes[$it['hash']] = true;
                }
                if ($it['video_id'] && ! $it['thumb']) {
                    $videos[$it['video_id']] = true;
                }
            }
        }

        $byHash = [];
        foreach (array_chunk(array_keys($hashes), 50) as $chunk) {
            $r = $this->getWithRetry("{$baseUrl}/{$acct}/adimages", [
                'access_token' => $token,
                'hashes'       => json_encode($chunk),
                'fields'       => 'hash,url_128,url',
                'limit'        => 100,
            ], 2);
            foreach ($r->successful() ? (array) $r->json('data') : [] as $im) {
                $byHash[(string) ($im['hash'] ?? '')] = $im;
            }
        }

        $byVideo = [];
        foreach (array_chunk(array_keys($videos), 25) as $chunk) {
            $r = $this->getWithRetry($baseUrl . '/', ['access_token' => $token, 'ids' => implode(',', $chunk), 'fields' => 'picture'], 2);
            if ($r->successful()) {
                foreach ((array) $r->json() as $vid => $v) {
                    $byVideo[(string) $vid] = $v['picture'] ?? null;
                }
            }
        }

        foreach ($info as $id => $row) {
            $out = [];
            foreach ($row['items'] as $it) {
                if ($it['hash'] && isset($byHash[$it['hash']])) {
                    $im = $byHash[$it['hash']];
                    $it['thumb'] = $im['url_128'] ?? $im['url'] ?? $it['thumb'];
                    $it['full']  = $im['url'] ?? $it['full'] ?? $it['thumb'];
                }
                if ($it['video_id'] && ! $it['thumb']) {
                    $it['thumb'] = $byVideo[$it['video_id']] ?? null;
                    $it['full']  = $it['full'] ?: $it['thumb'];
                }
                if ($it['thumb'] || $it['video_id']) {
                    unset($it['hash']);
                    $out[] = $it;
                }
            }
            $info[$id]['items'] = $out;
        }
    }

    /** Report saved URLs whose page does not match the product written in the campaign name. */
    private function audit(string $acct): int
    {
        $accId = DB::table('meta_ad_accounts')->where('meta_id', $acct)->value('id');
        $saved = DB::table('facebook_campaign_landing_pages')->get(['campaign_id', 'url', 'source'])->keyBy('campaign_id');
        $mismatch = 0;
        $home = 0;
        $checked = 0;
        foreach (DB::table('meta_campaigns')->where('ad_account_id', $accId)->orderByDesc('synced_at')->get(['meta_id', 'name', 'effective_status'])->unique('meta_id') as $c) {
            $row = $saved[(string) $c->meta_id] ?? null;
            if (! $row) {
                continue;
            }
            $path = rtrim((string) parse_url($row->url, PHP_URL_PATH), '/');
            if ($path === '') {
                $home++;
                $this->line("  HOME     [{$row->source}] {$c->meta_id}  {$c->name}  ({$c->effective_status})");
                continue;
            }
            $expected = null;
            foreach (self::NAME_RULES as $re => $p) {
                if (preg_match($re, (string) $c->name)) {
                    $expected = $p;
                    break;
                }
            }
            if ($expected === null) {
                continue;
            }
            $checked++;
            // same family = same first slug words (drum-stools vs drum-throne-backrest still differ on purpose)
            if (rtrim($path, '/') !== $expected && rtrim($path, '-2') !== $expected) {
                $mismatch++;
                $this->line("  DIFFERS  [{$row->source}] {$c->meta_id}  {$c->name}  ({$c->effective_status})\n             saved: {$path}   name suggests: {$expected}");
            }
        }
        $this->info("Checked {$checked} campaign(s) against their name: {$mismatch} differ; {$home} point at the home page.");

        return 0;
    }

    /** GET with backoff — Meta answers "User request limit reached" when the account is busy. */
    private function getWithRetry(string $url, array $params, int $attempts = 5): \Illuminate\Http\Client\Response
    {
        $r = null;
        for ($i = 1; $i <= $attempts; $i++) {
            $r = Http::timeout(120)->get($url, $params);
            if ($r->successful()) {
                return $r;
            }
            $msg = (string) ($r->json('error.message') ?? '');
            // Rate limit / transient errors are worth waiting for; (#200) on one bad creative is not.
            if ($i < $attempts && (stripos($msg, 'limit') !== false || stripos($msg, 'valid app ID') !== false || stripos($msg, 'try again') !== false || $r->serverError())) {
                $this->warn("  Meta busy ({$msg}) — waiting " . (10 * $i) . 's, retry ' . ($i + 1) . "/{$attempts}");
                sleep(10 * $i);
                continue;
            }
            break;
        }

        return $r;
    }

    /** Diagnostics: show which /ads field/limit combinations Meta accepts. */
    private function probe(string $baseUrl, string $acct, string $token): int
    {
        foreach ([
            ['campaign_id,effective_status', 200],
            ['campaign_id,effective_status,creative{id}', 5],
            ['campaign_id,effective_status,creative{id}', 25],
            ['campaign_id,effective_status,creative{id}', 100],
            ['campaign_id,effective_status,creative', 25],
            ['campaign_id,effective_status,adcreatives{id}', 25],
            ['campaign_id,effective_status,creative{object_story_spec}', 25],
        ] as [$fields, $limit]) {
            $r = Http::timeout(120)->get("{$baseUrl}/{$acct}/ads", [
                'access_token' => $token, 'fields' => $fields, 'limit' => $limit,
            ]);
            $this->line(str_pad($fields, 62) . " limit {$limit}: " . ($r->successful()
                ? 'ok (' . count((array) $r->json('data')) . ' rows, next page: ' . ($r->json('paging.next') ? 'yes' : 'no') . ')'
                : 'ERROR ' . ($r->json('error.message') ?? $r->status())));
        }

        return 0;
    }

    /**
     * Destination link of Page posts (bisects on error like readCreatives).
     *
     * @param  list<string>  $ids
     * @param  array<string, string>  $urlByStory
     */
    private function readPosts(string $baseUrl, string $token, array $ids, array &$urlByStory): void
    {
        $r = $this->getWithRetry($baseUrl . '/', [
            'access_token' => $token,
            'ids'          => implode(',', $ids),
            'fields'       => 'attachments{unshimmed_url,url,subattachments{unshimmed_url,url}}',
        ], count($ids) === 1 ? 1 : 3);

        if ($r->successful()) {
            foreach ((array) $r->json() as $id => $post) {
                $att = (array) ($post['attachments']['data'][0] ?? []);
                $candidates = [$att['unshimmed_url'] ?? null];
                foreach ((array) ($att['subattachments']['data'] ?? []) as $sub) {
                    $candidates[] = $sub['unshimmed_url'] ?? null;
                }
                $candidates[] = $att['url'] ?? null;
                foreach ($candidates as $c) {
                    $c = trim((string) $c);
                    // skip facebook.com permalinks — only an external website counts
                    if ($c !== '' && preg_match('#^https?://#i', $c) && ! preg_match('#^https?://([a-z0-9-]+\.)?(facebook|instagram|fb)\.com#i', $c)) {
                        $urlByStory[(string) $id] = preg_replace('/[?#].*$/', '', $c);
                        break;
                    }
                }
            }

            return;
        }

        if (count($ids) === 1) {
            return;   // post not readable with this token — leave the campaign blank
        }
        $half = intdiv(count($ids), 2);
        $this->readPosts($baseUrl, $token, array_slice($ids, 0, $half), $urlByStory);
        $this->readPosts($baseUrl, $token, array_slice($ids, $half), $urlByStory);
    }

    /**
     * Fetch a batch of creatives by id; on an API error split the batch and retry
     * so a single bad creative cannot fail the whole run.
     *
     * @param  list<string>  $ids
     * @param  array<string, string>  $urlByCreative
     * @param  list<string>  $bad
     */
    private function readCreatives(string $baseUrl, string $token, array $ids, array &$urlByCreative, array &$bad, array &$storyByCreative = []): void
    {
        $r = $this->getWithRetry($baseUrl . '/', [
            'access_token' => $token,
            'ids'          => implode(',', $ids),
            'fields'       => 'object_story_spec,object_url,asset_feed_spec,template_url_spec,effective_object_story_id',
        ], count($ids) === 1 ? 1 : 3);

        if ($r->successful()) {
            foreach ((array) $r->json() as $id => $creative) {
                $landing = $this->extractUrl((array) $creative);
                if ($landing !== null) {
                    $urlByCreative[(string) $id] = $landing;
                } elseif (! empty($creative['effective_object_story_id'])) {
                    $storyByCreative[(string) $id] = (string) $creative['effective_object_story_id'];
                }
            }

            return;
        }

        if (count($ids) === 1) {
            $bad[] = $ids[0] . ' (' . ($r->json('error.message') ?? $r->status()) . ')';

            return;
        }

        $half = intdiv(count($ids), 2);
        $this->readCreatives($baseUrl, $token, array_slice($ids, 0, $half), $urlByCreative, $bad, $storyByCreative);
        $this->readCreatives($baseUrl, $token, array_slice($ids, $half), $urlByCreative, $bad, $storyByCreative);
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
                // Ads Manager shows the Website URL without ?utm… (those sit under "Tracking").
                return preg_replace('/[?#].*$/', '', $c);
            }
        }

        return null;
    }
}
