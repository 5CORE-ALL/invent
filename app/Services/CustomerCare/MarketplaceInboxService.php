<?php

namespace App\Services\CustomerCare;

use App\Models\CcInboxThread;
use App\Models\ChannelMaster;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reads, syncs and replies to marketplace conversations for the Customer Care
 * inbox (/customer-care/inbox).
 *
 * Supported marketplaces:
 *  - Mirakl channels (BestBuy, Macy's, Purchasing Power): /api/inbox/threads
 *  - eBay accounts (ebay, ebay2, ebay3): Trading API GetMemberMessages / AddMemberMessageRTQ
 *
 * The sync methods double as the source of the "Messages Pending" count, so the
 * count on /customer-care/cc-messages-returns always equals the open inbox list.
 */
class MarketplaceInboxService
{
    public const MIRAKL = ['bestbuy', 'macy', 'purchasingpower'];

    public const EBAY = ['ebay', 'ebay2', 'ebay3'];

    /** eBay "Unanswered" look-back; a longer window times out on the Trading API. */
    private const EBAY_WINDOW_DAYS = 90;

    /** Mirakl: a reply-needed thread counts as "unread" while it is newer than this. */
    private const MIRAKL_UNREAD_HOURS = 48;

    public const MAX_REPLY_LENGTH = 2000;

    public function __construct(protected MarketplacePendingMessagesService $pending)
    {
    }

    public static function supports(?string $marketplace): bool
    {
        return $marketplace !== null
            && (in_array($marketplace, self::MIRAKL, true) || in_array($marketplace, self::EBAY, true));
    }

    /**
     * Inbox marketplace key for a channel, or null when the channel has no
     * readable/replyable inbox API.
     */
    public function marketplaceFor(ChannelMaster $channel): ?string
    {
        $driver = $this->pending->driverFor($channel);
        if ($driver === null) {
            return null;
        }
        if (str_starts_with($driver, 'mirakl:')) {
            $driver = substr($driver, 7);
        }

        return self::supports($driver) ? $driver : null;
    }

    // ------------------------------------------------------------------
    // Sync (feeds cc_inbox_threads + the pending count)
    // ------------------------------------------------------------------

    /**
     * Scan every Mirakl inbox thread and record those waiting for a shop reply.
     *
     * The inbox API has no "reply needed" filter and threads needing a reply are
     * spread through the whole list (Macy's has 3,000+ threads), so every page is
     * scanned. 100/page is the largest accepted size; pages are throttled and
     * 429s retried so the scan finishes.
     *
     * @return array{count: int, scanned: int, partial: ?string, error: ?string}
     */
    public function syncMirakl(ChannelMaster $channel, string $marketplace): array
    {
        $cfg = $this->miraklConfig($marketplace);
        if ($cfg['key'] === '' || $cfg['base'] === '') {
            return ['count' => 0, 'scanned' => 0, 'partial' => null, 'error' => 'Mirakl shop API key is missing.'];
        }

        @set_time_limit(180);

        $threads = [];
        $scanned = 0;
        $pageToken = null;
        $pages = 0;
        $maxPages = 150;
        $partialReason = null;

        do {
            $pages++;
            $query = ['with_messages' => 'false', 'limit' => 100];
            if ($cfg['shop_id'] !== null) {
                $query['shop_id'] = $cfg['shop_id'];
            }
            if ($pageToken) {
                $query['page_token'] = $pageToken;
            }

            $response = null;
            for ($attempt = 0; $attempt < 4; $attempt++) {
                try {
                    $response = Http::withoutVerifying()
                        ->withHeaders($this->miraklHeaders($cfg))
                        ->timeout(20)
                        ->connectTimeout(6)
                        ->get($cfg['base'].'/api/inbox/threads', $query);
                } catch (Throwable $e) {
                    return ['count' => 0, 'scanned' => $scanned, 'partial' => null, 'error' => $e->getMessage()];
                }
                if ($response->status() !== 429) {
                    break;
                }
                sleep(2 + $attempt * 2);
            }

            if ($response === null || ! $response->successful()) {
                $status = $response?->status() ?? 0;
                if ($scanned === 0) {
                    return ['count' => 0, 'scanned' => 0, 'partial' => null, 'error' => 'Mirakl inbox HTTP '.$status];
                }
                // Rate-limited / failed part-way: keep what was found so far.
                $partialReason = 'HTTP '.$status;
                break;
            }

            $json = $response->json() ?? [];
            foreach ($json['data'] ?? [] as $thread) {
                $scanned++;
                $needed = $thread['metadata']['shop_reply_needed_since']
                    ?? $thread['shop_reply_needed_since']
                    ?? null;
                if ($needed) {
                    $threads[] = $this->miraklThreadRow($thread, (string) $needed);
                }
            }
            $pageToken = $json['next_page_token'] ?? null;
            if ($pageToken) {
                usleep(300000); // stay under the Mirakl rate limit
            }
        } while ($pageToken && $pages < $maxPages);

        if ($pageToken && $partialReason === null) {
            $partialReason = 'page limit reached';
        }

        // All reply-needed threads stay stored for the Customer Care inbox.
        $this->storeOpenThreads($channel, $marketplace, $threads, $partialReason === null);

        // The Mirakl API exposes no read/unread flag (the seller UI "Unread" tab is
        // per-user state), and ~160 Best Buy threads have "needed a reply" for months
        // (automated "Error with Offer" notices that are never answered). The
        // count therefore only includes threads whose customer message arrived
        // within the last MIRAKL_UNREAD_HOURS, which tracks the UI's Unread tab.
        $cutoff = time() - self::MIRAKL_UNREAD_HOURS * 3600;
        $count = 0;
        foreach ($threads as $row) {
            $since = strtotime((string) ($row['waiting_since'] ?? ''));
            if ($since !== false && $since >= $cutoff) {
                $count++;
            }
        }

        return ['count' => $count, 'scanned' => $scanned, 'partial' => $partialReason, 'error' => null];
    }

    /**
     * Record the eBay conversations that need attention: every buyer conversation
     * (buyer + listing) that has an UNREAD buyer message in the eBay Inbox (last 90
     * days). This is the same "unread" number the seller sees in eBay Messages.
     *
     * The old source (GetMemberMessages "Unanswered") never clears once a buyer
     * message has been read or answered from eBay's own messaging, so it reported
     * several times the real number.
     *
     * @return array{count: int, scanned: int, partial: ?string, error: ?string}
     */
    public function syncEbay(ChannelMaster $channel, string $marketplace): array
    {
        try {
            $token = $this->pending->ebayToken($marketplace);
        } catch (Throwable $e) {
            $token = '';
        }
        if ($token === '') {
            return ['count' => 0, 'scanned' => 0, 'partial' => null, 'error' => 'eBay credentials are missing.'];
        }

        $inbox = $this->ebayFolderHeaders($marketplace, $token, 0, strtotime('-'.self::EBAY_WINDOW_DAYS.' days'));
        if ($inbox['error'] !== null && $inbox['headers'] === []) {
            return ['count' => 0, 'scanned' => 0, 'partial' => null, 'error' => $inbox['error']];
        }

        $groups = [];
        $systemUnread = 0; // unread notices from eBay itself ("Unread from eBay" in eBay Messages)
        foreach ($inbox['headers'] as $h) {
            $buyer = trim($this->scalar($h['Sender'] ?? ''));
            $seller = trim($this->scalar($h['RecipientUserID'] ?? $h['SendToName'] ?? ''));
            $unread = strtolower($this->scalar($h['Read'] ?? '')) === 'false';
            if (strcasecmp($buyer, 'eBay') === 0) {
                if ($unread) {
                    $systemUnread++;
                }
                continue;
            }
            if ($buyer === '' || strcasecmp($buyer, $seller) === 0) {
                continue;
            }
            if (! $unread) {
                continue; // already read: not waiting for the seller
            }

            $itemId = trim($this->scalar($h['ItemID'] ?? ''));
            $key = $buyer.'|'.$itemId;
            $at = $this->scalar($h['ReceiveDate'] ?? '');
            $subject = $this->scalar($h['Subject'] ?? '');
            $parentId = $this->scalar($h['ExternalMessageID'] ?? '');

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'thread_key' => $key,
                    'customer_name' => $buyer,
                    'customer_ref' => $buyer,
                    'subject' => $subject !== '' ? $subject : null,
                    'entity_ref' => $itemId !== '' ? $itemId : null,
                    'entity_label' => $this->scalar($h['ItemTitle'] ?? '') ?: null,
                    'topic' => $this->scalar($h['MessageType'] ?? '') ?: null,
                    'preview' => $subject !== '' ? mb_substr($subject, 0, 300) : null,
                    'waiting_since' => $at,
                    'last_message_at' => $at,
                    'meta' => [
                        'item_id' => $itemId,
                        'recipient_id' => $buyer,
                        'parent_message_id' => $parentId,
                        'seller_id' => $seller,
                    ],
                ];
                continue;
            }

            $g = &$groups[$key];
            if ($at !== '' && ($g['waiting_since'] === '' || $at < $g['waiting_since'])) {
                $g['waiting_since'] = $at;
            }
            if ($at !== '' && $at >= $g['last_message_at']) {
                $g['last_message_at'] = $at;
                if ($subject !== '') {
                    $g['subject'] = $subject;
                    $g['preview'] = mb_substr($subject, 0, 300);
                }
                if ($parentId !== '') {
                    $g['meta']['parent_message_id'] = $parentId;
                }
            }
            unset($g);
        }

        $partialReason = $inbox['error'] !== null
            ? 'eBay Inbox only partly loaded ('.$inbox['error'].')'
            : null;

        // eBay keeps a buyer message "unread" when the seller answers it from the Sent side
        // without opening it; eBay Messages then no longer lists it as unread. Drop every
        // conversation the seller has already replied to after the buyer's last unread message.
        if ($groups !== []) {
            try {
                $groups = $this->dropAnsweredEbayThreads($marketplace, $token, $groups);
            } catch (Throwable $e) {
                Log::warning('CC inbox eBay sent-folder check failed', ['marketplace' => $marketplace, 'error' => $e->getMessage()]);
                $partialReason = $partialReason ?? 'could not read the eBay Sent folder, so replied conversations may be included';
            }
        }

        $this->storeOpenThreads($channel, $marketplace, array_values($groups), $partialReason === null);

        // The shown number comes straight from this eBay read (not from the stored thread rows):
        // unread member conversations + unread messages from eBay = eBay Messages' unread total.
        return ['count' => count($groups) + $systemUnread, 'scanned' => count($inbox['headers']), 'partial' => $partialReason, 'error' => null];
    }

    /**
     * @param  array<string, array<string, mixed>>  $groups  buyer|item => thread
     * @return array<string, array<string, mixed>>
     */
    protected function dropAnsweredEbayThreads(string $marketplace, string $token, array $groups): array
    {
        $earliest = null;
        foreach ($groups as $g) {
            $ts = strtotime((string) ($g['last_message_at'] ?? '')) ?: 0;
            if ($ts > 0 && ($earliest === null || $ts < $earliest)) {
                $earliest = $ts;
            }
        }
        if ($earliest === null) {
            return $groups;
        }
        $sinceTs = max($earliest - 3600, strtotime('-'.self::EBAY_WINDOW_DAYS.' days'));

        $sentByBuyer = []; // replies with no listing
        $sentByBuyerItem = [];
        foreach ($this->ebaySentHeaders($marketplace, $token, $sinceTs) as $h) {
            $to = strtolower(trim($h['to']));
            $ts = strtotime($h['at']) ?: 0;
            if ($to === '' || $ts === 0) {
                continue;
            }
            $item = trim($h['item']);
            if ($item === '' || $item === '0') {
                $sentByBuyer[$to] = max($sentByBuyer[$to] ?? 0, $ts);
            } else {
                $k = $to.'|'.$item;
                $sentByBuyerItem[$k] = max($sentByBuyerItem[$k] ?? 0, $ts);
            }
        }

        foreach ($groups as $key => $g) {
            $buyer = strtolower(trim((string) ($g['customer_ref'] ?? '')));
            $item = trim((string) ($g['entity_ref'] ?? ''));
            $last = strtotime((string) ($g['last_message_at'] ?? '')) ?: 0;
            if ($buyer === '' || $last === 0) {
                continue;
            }
            $repliedAt = max($sentByBuyerItem[$buyer.'|'.$item] ?? 0, $sentByBuyer[$buyer] ?? 0);
            if ($repliedAt > $last) {
                unset($groups[$key]);
            }
        }

        return $groups;
    }

    /**
     * Headers of every message in an eBay folder (0 = Inbox, 1 = Sent) since $sinceTs.
     * Page 1 is fetched first, the remaining pages in parallel batches, otherwise a busy
     * account takes ~20 s.
     *
     * @return array{headers: list<array<string, mixed>>, error: ?string}
     */
    protected function ebayFolderHeaders(string $marketplace, string $token, int $folder, int $sinceTs): array
    {
        $build = function (int $page) use ($token, $folder, $sinceTs): string {
            $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><GetMyMessagesRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $xml->addChild('RequesterCredentials')->addChild('eBayAuthToken', htmlspecialchars($token, ENT_XML1));
            $xml->addChild('DetailLevel', 'ReturnHeaders');
            $xml->addChild('FolderID', (string) $folder); // 0 = Inbox, 1 = Sent
            $xml->addChild('StartTime', gmdate('Y-m-d\TH:i:s.000\Z', $sinceTs));
            $xml->addChild('EndTime', gmdate('Y-m-d\TH:i:s.000\Z'));
            $pagination = $xml->addChild('Pagination');
            $pagination->addChild('EntriesPerPage', '200');
            $pagination->addChild('PageNumber', (string) $page);

            return $xml->asXML() ?: '';
        };
        $rowsOf = function (array $parsed): array {
            $rows = $parsed['data']['Messages']['Message'] ?? [];
            if (isset($rows['MessageID'])) {
                $rows = [$rows];
            }

            return array_values(array_filter($rows, 'is_array'));
        };

        $first = $this->pending->ebayTradingCall($marketplace, 'GetMyMessages', $build(1));
        if (! $first['ok']) {
            return ['headers' => [], 'error' => (string) $first['error']];
        }

        $headers = $rowsOf($first);
        $error = null;
        $lastPage = count($headers) < 200; // eBay's ReturnHeaders reply has no page count: a short page is the last

        // Pages 2.. in parallel batches of 6 until a short page shows up (cap: 60 pages = 12,000 messages).
        for ($from = 2; ! $lastPage && $from <= 60; $from += 6) {
            $bodies = [];
            for ($p = $from; $p < $from + 6 && $p <= 60; $p++) {
                $bodies[$p] = $build($p);
            }
            foreach ($this->pending->ebayTradingCallMany($marketplace, 'GetMyMessages', $bodies) as $page => $parsed) {
                if (! $parsed['ok']) {
                    // A parallel request can fail on its own (timeout, connection limit): retry it alone once.
                    $parsed = $this->pending->ebayTradingCall($marketplace, 'GetMyMessages', $bodies[$page]);
                }
                if (! $parsed['ok']) {
                    $error = 'page '.$page.': '.$parsed['error'];
                    $lastPage = true;
                    continue;
                }
                $rows = $rowsOf($parsed);
                foreach ($rows as $row) {
                    $headers[] = $row;
                }
                if (count($rows) < 200) {
                    $lastPage = true;
                }
            }
        }

        return ['headers' => $headers, 'error' => $error];
    }

    /**
     * Upsert the open threads for a channel and close those no longer waiting.
     * Returns the number of open threads for the channel afterwards.
     *
     * @param  list<array<string, mixed>>  $threads
     */
    public function storeOpenThreads(ChannelMaster $channel, string $marketplace, array $threads, bool $complete): int
    {
        if (! Schema::hasTable('cc_inbox_threads')) {
            return count($threads);
        }

        $now = now();
        $keys = [];

        foreach ($threads as $t) {
            $key = (string) $t['thread_key'];
            $keys[] = $key;

            $row = CcInboxThread::query()->firstOrNew([
                'channel_id' => (int) $channel->id,
                'thread_key' => $key,
            ]);

            $lastMessageAt = $this->toCarbon($t['last_message_at'] ?? null);

            // A reply just sent from the app may not be reflected by the
            // marketplace yet; do not flip the thread back to "open" for a while.
            if (
                $row->exists
                && $row->status === CcInboxThread::STATUS_REPLIED
                && $row->replied_at !== null
                && $row->replied_at->greaterThan($now->copy()->subMinutes(30))
                && ($lastMessageAt === null || $row->replied_at->greaterThan($lastMessageAt))
            ) {
                $row->last_seen_at = $now;
                $row->save();
                continue;
            }

            $row->fill([
                'marketplace' => $marketplace,
                'status' => CcInboxThread::STATUS_OPEN,
                'customer_name' => $t['customer_name'] ?? null,
                'customer_ref' => $t['customer_ref'] ?? null,
                'subject' => $this->limit($t['subject'] ?? null, 500),
                'entity_ref' => $this->limit($t['entity_ref'] ?? null, 191),
                'entity_label' => $this->limit($t['entity_label'] ?? null, 500),
                'topic' => $this->limit($t['topic'] ?? null, 191),
                'preview' => $t['preview'] ?? null,
                'waiting_since' => $this->toCarbon($t['waiting_since'] ?? null),
                'last_message_at' => $lastMessageAt,
                'meta' => $t['meta'] ?? null,
                'last_seen_at' => $now,
            ]);
            $row->save();
        }

        if ($complete) {
            $stale = CcInboxThread::query()
                ->where('channel_id', (int) $channel->id)
                ->where('status', CcInboxThread::STATUS_OPEN);
            if ($keys !== []) {
                $stale->whereNotIn('thread_key', $keys);
            }
            $stale->update(['status' => CcInboxThread::STATUS_CLOSED]);
        }

        return CcInboxThread::query()
            ->where('channel_id', (int) $channel->id)
            ->where('status', CcInboxThread::STATUS_OPEN)
            ->count();
    }

    // ------------------------------------------------------------------
    // Read a conversation
    // ------------------------------------------------------------------

    /**
     * Live conversation for a thread.
     *
     * @return array{ok: bool, error: ?string, messages: list<array<string, mixed>>}
     */
    public function conversation(CcInboxThread $thread): array
    {
        try {
            return in_array($thread->marketplace, self::MIRAKL, true)
                ? $this->miraklConversation($thread)
                : $this->ebayConversation($thread);
        } catch (Throwable $e) {
            Log::warning('CC inbox conversation load failed', ['thread_id' => $thread->id, 'error' => $e->getMessage()]);

            return ['ok' => false, 'error' => $e->getMessage(), 'messages' => []];
        }
    }

    /**
     * @return array{ok: bool, error: ?string, messages: list<array<string, mixed>>}
     */
    protected function miraklConversation(CcInboxThread $thread): array
    {
        $cfg = $this->miraklConfig($thread->marketplace);
        $query = $cfg['shop_id'] !== null ? ['shop_id' => $cfg['shop_id']] : [];

        $response = Http::withoutVerifying()
            ->withHeaders($this->miraklHeaders($cfg))
            ->timeout(20)
            ->connectTimeout(6)
            ->get($cfg['base'].'/api/inbox/threads/'.rawurlencode($thread->thread_key), $query);

        if (! $response->successful()) {
            return ['ok' => false, 'error' => 'Mirakl thread HTTP '.$response->status(), 'messages' => []];
        }

        $messages = [];
        foreach ($response->json('messages') ?? [] as $m) {
            $fromType = (string) ($m['from']['type'] ?? '');
            $attachments = [];
            foreach ($m['attachments'] ?? [] as $a) {
                $attachments[] = (string) ($a['name'] ?? 'attachment');
            }
            $messages[] = [
                'id' => (string) ($m['id'] ?? ''),
                'direction' => str_starts_with($fromType, 'SHOP') ? 'out' : 'in',
                'author' => (string) ($m['from']['display_name'] ?? $fromType),
                'at' => (string) ($m['date_created'] ?? ''),
                'body' => $this->plainText((string) ($m['body'] ?? '')),
                'attachments' => $attachments,
            ];
        }

        usort($messages, fn ($a, $b) => strcmp($a['at'], $b['at']));

        return ['ok' => true, 'error' => null, 'messages' => $messages];
    }

    /**
     * @return array{ok: bool, error: ?string, messages: list<array<string, mixed>>}
     */
    protected function ebayConversation(CcInboxThread $thread): array
    {
        $meta = (array) $thread->meta;
        $itemId = (string) ($meta['item_id'] ?? '');
        $buyer = (string) ($meta['recipient_id'] ?? $thread->customer_ref ?? '');
        if ($itemId === '' || $buyer === '') {
            return ['ok' => false, 'error' => 'This eBay conversation has no listing reference.', 'messages' => []];
        }

        $token = $this->pending->ebayToken($thread->marketplace);
        if ($token === '') {
            return ['ok' => false, 'error' => 'eBay credentials are missing.', 'messages' => []];
        }

        $messages = [];
        $page = 1;
        do {
            $res = $this->ebayMemberMessages($thread->marketplace, $token, $itemId, null, $page);
            if (! $res['ok']) {
                return ['ok' => false, 'error' => (string) $res['error'], 'messages' => []];
            }
            foreach ($res['exchanges'] as $e) {
                $q = is_array($e['Question'] ?? null) ? $e['Question'] : [];
                if (strcasecmp(trim((string) ($q['SenderID'] ?? '')), $buyer) !== 0) {
                    continue;
                }
                $messages[] = [
                    'id' => $this->scalar($q['MessageID'] ?? ''),
                    'direction' => 'in',
                    'author' => $buyer,
                    'at' => (string) ($e['CreationDate'] ?? ''),
                    'body' => $this->plainText($this->scalar($q['Body'] ?? '')),
                    'attachments' => [],
                ];
                $response = $e['Response'] ?? null;
                $responseText = is_array($response) ? $this->scalar($response['Body'] ?? '') : (string) $response;
                if (trim($responseText) !== '') {
                    $messages[] = [
                        'id' => '',
                        'direction' => 'out',
                        'author' => (string) ($e['Item']['Seller']['UserID'] ?? 'Seller'),
                        'at' => (string) ($e['LastModifiedDate'] ?? $e['CreationDate'] ?? ''),
                        'body' => $this->plainText($responseText),
                        'attachments' => [],
                    ];
                }
            }
            $more = count($res['exchanges']) >= 100;
            $page++;
        } while ($more && $page <= 5);

        // Our own replies live in eBay's Sent folder, not in GetMemberMessages.
        $warning = null;
        try {
            $earliest = null;
            foreach ($messages as $m) {
                if ($m['at'] !== '' && ($earliest === null || $m['at'] < $earliest)) {
                    $earliest = $m['at'];
                }
            }
            $sinceTs = $earliest !== null ? (strtotime($earliest) ?: 0) - 3600 : 0;
            $sinceTs = max($sinceTs, strtotime('-'.self::EBAY_WINDOW_DAYS.' days'));
            $seller = (string) ($meta['seller_id'] ?? '');

            foreach ($this->ebaySentMessages($thread->marketplace, $token, $buyer, $itemId, $sinceTs, $seller) as $sent) {
                $messages[] = $sent;
            }
        } catch (Throwable $e) {
            Log::warning('CC inbox eBay sent messages failed', ['thread_id' => $thread->id, 'error' => $e->getMessage()]);
            $warning = 'Your earlier replies could not be loaded from eBay ('.$e->getMessage().').';
        }

        usort($messages, fn ($a, $b) => strcmp($a['at'], $b['at']));

        return ['ok' => true, 'error' => null, 'messages' => $messages, 'warning' => $warning];
    }

    /**
     * Headers (id, recipient, item, sent date) of every message in eBay's Sent folder
     * since $sinceTs, cached briefly per account/day-window.
     *
     * @return list<array{id: string, to: string, item: string, at: string}>
     */
    protected function ebaySentHeaders(string $marketplace, string $token, int $sinceTs): array
    {
        $cacheKey = 'cc_inbox:ebay_sent:'.$marketplace.':'.gmdate('Ymd', $sinceTs);

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 180, function () use ($marketplace, $token, $sinceTs) {
            $res = $this->ebayFolderHeaders($marketplace, $token, 1, $sinceTs);
            if ($res['error'] !== null) {
                throw new \RuntimeException($res['error']);
            }

            $all = [];
            foreach ($res['headers'] as $r) {
                $all[] = [
                    'id' => $this->scalar($r['MessageID'] ?? ''),
                    'to' => $this->scalar($r['SendToName'] ?? ''),
                    'item' => $this->scalar($r['ItemID'] ?? ''),
                    'at' => $this->scalar($r['ReceiveDate'] ?? ''),
                ];
            }

            return $all;
        });
    }

    /**
     * Messages we sent to this buyer about this listing (eBay "Sent" folder).
     *
     * Headers for the whole Sent folder are listed once per account/day-window and
     * cached briefly; message bodies are then fetched only for this conversation.
     *
     * @return list<array<string, mixed>>
     */
    protected function ebaySentMessages(string $marketplace, string $token, string $buyer, string $itemId, int $sinceTs, string $seller): array
    {
        $headers = $this->ebaySentHeaders($marketplace, $token, $sinceTs);

        $mine = array_values(array_filter(
            $headers,
            fn ($h) => strcasecmp($h['to'], $buyer) === 0 && ($itemId === '' || $h['item'] === $itemId) && $h['id'] !== ''
        ));
        usort($mine, fn ($a, $b) => strcmp($b['at'], $a['at']));
        $mine = array_slice($mine, 0, 20);

        $out = [];
        foreach (array_chunk($mine, 10) as $chunk) {
            $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><GetMyMessagesRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $xml->addChild('RequesterCredentials')->addChild('eBayAuthToken', htmlspecialchars($token, ENT_XML1));
            $xml->addChild('DetailLevel', 'ReturnMessages');
            $xml->addChild('FolderID', '1');
            $ids = $xml->addChild('MessageIDs');
            foreach ($chunk as $h) {
                $ids->addChild('MessageID', htmlspecialchars($h['id'], ENT_XML1));
            }

            $parsed = $this->pending->ebayTradingCall($marketplace, 'GetMyMessages', $xml->asXML() ?: '');
            if (! $parsed['ok']) {
                throw new \RuntimeException((string) $parsed['error']);
            }
            $rows = $parsed['data']['Messages']['Message'] ?? [];
            if (isset($rows['MessageID'])) {
                $rows = [$rows];
            }
            $dates = array_column($chunk, 'at', 'id');
            foreach ($rows as $r) {
                $id = $this->scalar($r['MessageID'] ?? '');
                $text = $this->ebayUserText($this->scalar($r['Text'] ?? ''));
                if ($text === '') {
                    continue;
                }
                $out[] = [
                    'id' => $id,
                    'direction' => 'out',
                    'author' => $seller !== '' ? $seller : 'Us',
                    'at' => (string) ($dates[$id] ?? $this->scalar($r['ReceiveDate'] ?? '')),
                    'body' => $text,
                    'attachments' => [],
                ];
            }
        }

        return $out;
    }

    /**
     * eBay returns each message as a full HTML email. The sender's own text is in
     * the element with id "UserInputtedText" (older quoted messages use
     * "UserInputtedText1", "UserInputtedText2", ...), so take only that element.
     */
    protected function ebayUserText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $withBreaks = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$withBreaks);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $nodes = (new \DOMXPath($dom))->query("//*[@id='UserInputtedText']");
        if ($nodes !== false && $nodes->length > 0) {
            return $this->plainText((string) $nodes->item(0)->textContent);
        }

        // Unknown template: fall back to the whole email as text, capped.
        $stripped = preg_replace('#<(style|script|head)\b.*?</\1>#is', '', $html) ?? $html;

        return mb_substr($this->plainText($stripped), 0, 1500);
    }

    // ------------------------------------------------------------------
    // Reply
    // ------------------------------------------------------------------

    /**
     * Send a reply on the marketplace.
     *
     * @return array{ok: bool, note: ?string, error: ?string}
     */
    public function reply(CcInboxThread $thread, string $body): array
    {
        $body = trim($body);
        if ($body === '') {
            return ['ok' => false, 'note' => null, 'error' => 'Reply cannot be empty.'];
        }

        try {
            return in_array($thread->marketplace, self::MIRAKL, true)
                ? $this->miraklReply($thread, $body)
                : $this->ebayReply($thread, $body);
        } catch (Throwable $e) {
            Log::warning('CC inbox reply failed', ['thread_id' => $thread->id, 'error' => $e->getMessage()]);

            return ['ok' => false, 'note' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array{ok: bool, note: ?string, error: ?string}
     */
    protected function miraklReply(CcInboxThread $thread, string $body): array
    {
        $cfg = $this->miraklConfig($thread->marketplace);
        $customerId = (string) (((array) $thread->meta)['customer_id'] ?? '');
        $recipient = ['type' => 'CUSTOMER'];
        if ($customerId !== '') {
            $recipient['id'] = $customerId;
        }

        $url = $cfg['base'].'/api/inbox/threads/'.rawurlencode($thread->thread_key).'/message';
        if ($cfg['shop_id'] !== null) {
            $url .= '?shop_id='.$cfg['shop_id'];
        }

        $response = Http::withoutVerifying()
            ->withHeaders(['Authorization' => $cfg['key'], 'Accept' => 'application/json'])
            ->timeout(30)
            ->connectTimeout(6)
            ->asMultipart()
            ->post($url, [[
                'name' => 'message_input',
                'contents' => json_encode(['body' => $body, 'to' => [$recipient]], JSON_UNESCAPED_UNICODE),
                'headers' => ['Content-Type' => 'application/json'],
            ]]);

        if ($response->status() === 201 || $response->successful()) {
            return ['ok' => true, 'note' => (string) ($response->json('message_id') ?? ''), 'error' => null];
        }

        $detail = trim((string) ($response->json('message') ?? $response->json('error') ?? ''));

        return [
            'ok' => false,
            'note' => null,
            'error' => 'Mirakl rejected the reply (HTTP '.$response->status().')'.($detail !== '' ? ': '.$detail : '.'),
        ];
    }

    /**
     * @return array{ok: bool, note: ?string, error: ?string}
     */
    protected function ebayReply(CcInboxThread $thread, string $body): array
    {
        $meta = (array) $thread->meta;
        $itemId = (string) ($meta['item_id'] ?? '');
        $parent = (string) ($meta['parent_message_id'] ?? '');
        $recipient = (string) ($meta['recipient_id'] ?? $thread->customer_ref ?? '');
        if ($parent === '' || $recipient === '') {
            return ['ok' => false, 'note' => null, 'error' => 'This eBay conversation is missing the message id needed to reply. Refresh and try again.'];
        }
        if (mb_strlen($body) > 2000) {
            return ['ok' => false, 'note' => null, 'error' => 'eBay replies are limited to 2000 characters.'];
        }

        $token = $this->pending->ebayToken($thread->marketplace);
        if ($token === '') {
            return ['ok' => false, 'note' => null, 'error' => 'eBay credentials are missing.'];
        }

        // eBay rejects HTML in the body; DOM text nodes escape &, < and > safely.
        $dom = new \DOMDocument('1.0', 'utf-8');
        $ns = 'urn:ebay:apis:eBLBaseComponents';
        $root = $dom->createElementNS($ns, 'AddMemberMessageRTQRequest');
        $dom->appendChild($root);
        $root->appendChild($dom->createElement('RequesterCredentials'))
            ->appendChild($dom->createElement('eBayAuthToken'))
            ->appendChild($dom->createTextNode($token));
        if ($itemId !== '') {
            $root->appendChild($dom->createElement('ItemID'))->appendChild($dom->createTextNode($itemId));
        }
        $message = $root->appendChild($dom->createElement('MemberMessage'));
        $message->appendChild($dom->createElement('Body'))->appendChild($dom->createTextNode($body));
        $message->appendChild($dom->createElement('DisplayToPublic'))->appendChild($dom->createTextNode('false'));
        $message->appendChild($dom->createElement('EmailCopyToSender'))->appendChild($dom->createTextNode('false'));
        $message->appendChild($dom->createElement('ParentMessageID'))->appendChild($dom->createTextNode($parent));
        $message->appendChild($dom->createElement('RecipientID'))->appendChild($dom->createTextNode($recipient));

        $res = $this->pending->ebayTradingCall($thread->marketplace, 'AddMemberMessageRTQ', (string) $dom->saveXML());
        if (! $res['ok']) {
            return ['ok' => false, 'note' => null, 'error' => 'eBay rejected the reply: '.$res['error']];
        }

        return ['ok' => true, 'note' => 'sent', 'error' => null];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * One GetMemberMessages page.
     *
     * @return array{ok: bool, error: ?string, exchanges: list<array<string, mixed>>}
     */
    protected function ebayMemberMessages(string $marketplace, string $token, ?string $itemId, ?string $status, int $page): array
    {
        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><GetMemberMessagesRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
        $xml->addChild('RequesterCredentials')->addChild('eBayAuthToken', htmlspecialchars($token, ENT_XML1));
        if ($itemId !== null && $itemId !== '') {
            $xml->addChild('ItemID', htmlspecialchars($itemId, ENT_XML1));
        }
        $xml->addChild('MailMessageType', 'All');
        if ($status !== null) {
            $xml->addChild('MessageStatus', $status);
        }
        $xml->addChild('StartCreationTime', gmdate('Y-m-d\TH:i:s.000\Z', strtotime('-'.self::EBAY_WINDOW_DAYS.' days')));
        $xml->addChild('EndCreationTime', gmdate('Y-m-d\TH:i:s.000\Z'));
        $pagination = $xml->addChild('Pagination');
        $pagination->addChild('EntriesPerPage', '100');
        $pagination->addChild('PageNumber', (string) $page);

        $parsed = $this->pending->ebayTradingCall($marketplace, 'GetMemberMessages', $xml->asXML() ?: '');
        if (! $parsed['ok']) {
            return ['ok' => false, 'error' => (string) $parsed['error'], 'exchanges' => []];
        }

        $exchanges = $parsed['data']['MemberMessage']['MemberMessageExchange'] ?? [];
        if (isset($exchanges['Question'])) {
            $exchanges = [$exchanges]; // a single result is not wrapped in a list
        }

        return ['ok' => true, 'error' => null, 'exchanges' => array_values(array_filter($exchanges, 'is_array'))];
    }

    /**
     * @param  array<string, mixed>  $thread
     * @return array<string, mixed>
     */
    protected function miraklThreadRow(array $thread, string $needed): array
    {
        $participants = $thread['current_participants'] ?? $thread['authorized_participants'] ?? [];
        $customer = [];
        foreach ($participants as $p) {
            if (($p['type'] ?? '') === 'CUSTOMER') {
                $customer = $p;
                break;
            }
        }
        $entity = $thread['entities'][0] ?? [];
        $topic = $thread['topic']['value'] ?? null;

        return [
            'thread_key' => (string) $thread['id'],
            'customer_name' => $customer['display_name'] ?? null,
            'customer_ref' => $customer['id'] ?? null,
            'subject' => $topic,
            'entity_ref' => $entity['id'] ?? null,
            'entity_label' => $entity['label'] ?? ($entity['id'] ?? null),
            'topic' => $topic,
            'preview' => null,
            'waiting_since' => $needed,
            'last_message_at' => $thread['metadata']['last_message_date'] ?? ($thread['date_updated'] ?? null),
            'meta' => ['customer_id' => $customer['id'] ?? null],
        ];
    }

    /**
     * @return array{key: string, base: string, shop_id: ?int}
     */
    protected function miraklConfig(string $marketplace): array
    {
        $shopId = config('services.'.$marketplace.'.shop_id');

        return [
            'key' => trim((string) config('services.'.$marketplace.'.mcm_api_key', '')),
            'base' => rtrim((string) config('services.'.$marketplace.'.mcm_base_url', ''), '/'),
            'shop_id' => ($shopId !== null && $shopId !== '') ? (int) $shopId : null,
        ];
    }

    /**
     * @param  array{key: string, base: string, shop_id: ?int}  $cfg
     * @return array<string, string>
     */
    protected function miraklHeaders(array $cfg): array
    {
        return ['Authorization' => $cfg['key'], 'Accept' => 'application/json'];
    }

    /** Message HTML/markup to readable plain text (rendered with textContent in the UI). */
    public function plainText(string $html): string
    {
        $text = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $text = preg_replace('#</(p|div|li)>#i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /** SimpleXML->array conversions turn empty nodes into [] — treat as ''. */
    protected function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    protected function limit(?string $value, int $max): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $max);
    }

    protected function toCarbon(mixed $value): ?\Carbon\Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse((string) $value);
        } catch (Throwable $e) {
            return null;
        }
    }
}
