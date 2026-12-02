<?php

namespace App\Http\Controllers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\Models\StudioPost;
use App\Models\StudioPostTarget;
use App\SocialMedia\Studio\StudioInbox;
use App\SocialMedia\Studio\StudioPublisher;
use App\SocialMedia\Studio\StudioRegistry;
use App\SocialMedia\Studio\StudioSchema;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class SocialStudioController extends Controller
{
    public function __construct(
        private readonly StudioRegistry $registry,
        private readonly StudioPublisher $publisher,
        private readonly StudioInbox $inbox,
    ) {
        $this->middleware(function ($request, $next) {
            StudioSchema::ensure();

            return $next($request);
        });
    }

    public function index()
    {
        $this->authorize('social_media.view');

        return view('social-media.studio', [
            'boot' => [
                'csrf' => csrf_token(),
                'can_publish' => auth()->user()->can('social_media.publish'),
                'can_manage' => auth()->user()->can('social_media.manage'),
                'viewer' => ['email' => auth()->user()->email, 'org_level' => auth()->user()->org_level],
                'has_meta_token' => filled(config('services.meta.access_token')) || filled(config('services.facebook.access_token')),
                'tz' => config('app.timezone'),
                'catalog' => $this->registry->catalog(),
                'accounts' => $this->accountsPayload(),
                'stats' => $this->stats(),
                'urls' => [
                    'posts' => route('social-media.studio.posts'),
                    'savePost' => route('social-media.studio.posts.save'),
                    'postBase' => url('/social-media/studio/posts'),
                    'upload' => route('social-media.studio.upload'),
                    'inbox' => route('social-media.studio.inbox'),
                    'inboxSync' => route('social-media.studio.inbox.sync'),
                    'commentBase' => url('/social-media/studio/inbox'),
                    'accounts' => route('social-media.studio.accounts'),
                    'accountBase' => url('/social-media/studio/accounts'),
                    'manual' => route('social-media.studio.accounts.manual'),
                    'connectBase' => url('/social-media/studio/connect'),
                    'importMeta' => route('social-media.studio.connect.import-meta'),
                    'analytics' => route('social-media.analytics'),
                ],
                'flash' => session('studio_flash'),
            ],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function accountsPayload(): array
    {
        return SocialMediaAccount::query()
            ->orderBy('platform')->orderBy('account_name')
            ->get()
            ->filter(fn (SocialMediaAccount $a) => in_array($a->platform, $this->registry->platforms(), true))
            ->map(fn (SocialMediaAccount $a) => [
                'id' => $a->id,
                'platform' => $a->platform,
                'name' => $a->account_name,
                'username' => $a->username,
                'url' => $a->profile_url,
                'token' => $a->tokenStatus(),
                'status' => $a->status,
                'expires_at' => $a->token_expires_at?->toIso8601String(),
                'caps' => $this->registry->driver($a->platform)->capabilities(),
            ])->values()->all();
    }

    /** @return array<string, int> */
    private function stats(): array
    {
        return [
            'accounts' => SocialMediaAccount::query()->whereIn('platform', $this->registry->platforms())->count(),
            'scheduled' => StudioPost::query()->where('status', 'scheduled')->count(),
            'published_30d' => StudioPost::query()->whereIn('status', ['published', 'partial'])
                ->where('published_at', '>=', now()->subDays(30))->count(),
            'failed' => StudioPost::query()->whereIn('status', ['failed', 'partial'])->count(),
            'open_comments' => StudioComment::query()->where('status', 'open')->where('is_mine', false)->count(),
        ];
    }

    public function accounts(): JsonResponse
    {
        $this->authorize('social_media.view');

        return response()->json(['accounts' => $this->accountsPayload(), 'stats' => $this->stats()]);
    }

    // ------------------------------------------------------------------ posts

    public function posts(Request $request): JsonResponse
    {
        $this->authorize('social_media.view');
        $query = StudioPost::query()->with('targets.account')->orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('from')) {
            $query->where(function ($q) use ($request) {
                $from = Carbon::parse((string) $request->input('from'))->setTimezone(config('app.timezone'));
                $to = Carbon::parse((string) ($request->input('to') ?: $request->input('from')))->setTimezone(config('app.timezone'));
                $q->whereBetween('scheduled_at', [$from, $to])->orWhereBetween('published_at', [$from, $to]);
            });
        }

        return response()->json([
            'posts' => $query->limit(600)->get()->map(fn (StudioPost $p) => $p->toStudioArray())->values()->all(),
            'stats' => $this->stats(),
        ]);
    }

    public function savePost(Request $request): JsonResponse
    {
        $this->authorize('social_media.publish');
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'caption' => ['nullable', 'string', 'max:20000'],
            'link' => ['nullable', 'url', 'max:1000'],
            'media' => ['nullable', 'array', 'max:10'],
            'media.*.url' => ['required', 'url'],
            'media.*.type' => ['required', 'in:image,video'],
            'account_ids' => ['nullable', 'array'],
            'account_ids.*' => ['integer'],
            'overrides' => ['nullable', 'array'],
            'overrides.*' => ['nullable', 'string', 'max:20000'],
            'mode' => ['required', 'in:draft,schedule,now'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $accountIds = array_values(array_unique(array_map('intval', $data['account_ids'] ?? [])));
        $caption = trim((string) ($data['caption'] ?? ''));
        $media = $this->cleanMedia($data['media'] ?? []);

        if ($data['mode'] !== 'draft') {
            if ($accountIds === []) {
                return $this->fail('Pick at least one account to post to.');
            }
            if ($caption === '' && $media === [] && empty($data['link'])) {
                return $this->fail('Write something, add a link or attach media first.');
            }
        }

        $scheduledAt = null;
        if ($data['mode'] === 'schedule') {
            if (empty($data['scheduled_at'])) {
                return $this->fail('Choose a date and time to schedule.');
            }
            $scheduledAt = Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'));
            if ($scheduledAt->lt(Carbon::now(config('app.timezone'))->subMinute())) {
                return $this->fail('That time is in the past. Pick a future time or use Post now.');
            }
        } elseif ($data['mode'] === 'now') {
            $scheduledAt = Carbon::now(config('app.timezone'));
        }

        $accounts = SocialMediaAccount::query()->whereIn('id', $accountIds)->get()->keyBy('id');
        foreach ($accountIds as $id) {
            $account = $accounts->get($id);
            if (! $account) {
                return $this->fail('One of the selected accounts no longer exists.');
            }
            if ($data['mode'] !== 'draft' && ! $this->registry->driver($account->platform)->capabilities()['publish']) {
                return $this->fail($account->account_name.' ('.$account->platform.') cannot be posted to from here.');
            }
        }

        $post = ! empty($data['id']) ? StudioPost::query()->find($data['id']) : new StudioPost();
        if (! $post) {
            return $this->fail('Post not found.', 404);
        }
        if ($post->exists && in_array($post->status, ['published', 'partial', 'publishing'], true)) {
            return $this->fail('This post is already live and cannot be edited.', 409);
        }

        $user = $request->user();
        $post->fill([
            'caption' => $caption,
            'link' => $data['link'] ?? null,
            'media' => $media,
            'overrides' => array_filter($data['overrides'] ?? [], fn ($v) => is_string($v) && trim($v) !== '') ?: null,
            'status' => $data['mode'] === 'draft' ? 'draft' : 'scheduled',
            'scheduled_at' => $scheduledAt,
        ]);
        if (! $post->exists) {
            $post->created_by = $user->id;
            $post->created_by_name = $user->name;
        }
        $post->save();

        StudioPostTarget::query()->where('post_id', $post->id)->whereNotIn('account_id', $accountIds)->delete();
        foreach ($accountIds as $id) {
            StudioPostTarget::query()->updateOrCreate(
                ['post_id' => $post->id, 'account_id' => $id],
                ['platform' => $accounts[$id]->platform, 'status' => 'pending', 'error' => null]
            );
        }

        if ($data['mode'] === 'now') {
            $post = $this->publisher->publish($post);
        }

        return response()->json(['ok' => true, 'post' => $post->load('targets.account')->toStudioArray(), 'stats' => $this->stats()]);
    }

    public function publishPost(StudioPost $post): JsonResponse
    {
        $this->authorize('social_media.publish');
        if ($post->status === 'published') {
            return $this->fail('Already published.', 409);
        }
        if ($post->targets()->count() === 0) {
            return $this->fail('Pick accounts for this post first (edit it).');
        }
        $post->targets()->where('status', 'failed')->update(['status' => 'pending', 'error' => null]);
        $post = $this->publisher->publish($post);

        return response()->json(['ok' => true, 'post' => $post->toStudioArray(), 'stats' => $this->stats()]);
    }

    public function reschedule(Request $request, StudioPost $post): JsonResponse
    {
        $this->authorize('social_media.publish');
        $data = $request->validate(['scheduled_at' => ['required', 'date']]);
        if (in_array($post->status, ['published', 'partial', 'publishing'], true)) {
            return $this->fail('Live posts cannot be moved.', 409);
        }
        $when = Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'));
        if ($when->lt(Carbon::now(config('app.timezone'))->subMinute())) {
            return $this->fail('That time is in the past.');
        }
        $post->forceFill(['scheduled_at' => $when, 'status' => $post->targets()->exists() ? 'scheduled' : 'draft'])->save();

        return response()->json(['ok' => true, 'post' => $post->load('targets.account')->toStudioArray(), 'stats' => $this->stats()]);
    }

    public function destroyPost(StudioPost $post): JsonResponse
    {
        $this->authorize('social_media.publish');
        $post->targets()->delete();
        $post->delete();

        return response()->json(['ok' => true, 'stats' => $this->stats()]);
    }

    public function upload(Request $request): JsonResponse
    {
        $this->authorize('social_media.publish');
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,mp4,mov', 'max:'.(int) config('social_media.studio.max_upload_kb')],
        ]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        $relative = trim((string) config('social_media.studio.media_dir'), '/').'/'.now()->format('Y/m');
        $name = Str::uuid()->toString().'.'.$ext;
        $file->move(public_path($relative), $name);

        return response()->json([
            'url' => asset($relative.'/'.$name),
            'type' => in_array($ext, ['mp4', 'mov'], true) ? 'video' : 'image',
            'name' => $file->getClientOriginalName(),
        ]);
    }

    /**
     * Only trust our own uploads for local paths; external URLs are passed to the networks as-is.
     *
     * @param  list<array<string, mixed>>  $media
     * @return list<array<string, string>>
     */
    private function cleanMedia(array $media): array
    {
        $dir = trim((string) config('social_media.studio.media_dir'), '/');
        $base = rtrim(asset($dir), '/').'/';
        $out = [];
        foreach ($media as $item) {
            $url = (string) $item['url'];
            $row = ['url' => $url, 'type' => (string) $item['type']];
            if (str_starts_with($url, $base)) {
                $local = public_path($dir.'/'.ltrim(substr($url, strlen($base)), '/'));
                if (is_file($local) && str_starts_with(realpath($local) ?: '', realpath(public_path($dir)) ?: "\0")) {
                    $row['path'] = $local;
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    // ------------------------------------------------------------------ inbox

    public function inboxList(Request $request): JsonResponse
    {
        $this->authorize('social_media.view');
        $status = $request->string('status', 'open')->toString();
        $query = StudioComment::query()->with('account:id,account_name,platform')->where('is_mine', false);
        if ($status === 'hidden') {
            $query->where('is_hidden', true);
        } elseif ($status !== 'all') {
            $query->where('status', $status)->where('is_hidden', false);
        }
        if ($request->filled('platform')) {
            $query->where('platform', $request->string('platform')->toString());
        }
        if ($request->filled('account_id')) {
            $query->where('account_id', (int) $request->input('account_id'));
        }
        if ($request->filled('q')) {
            $needle = '%'.$request->string('q')->toString().'%';
            $query->where(fn ($q) => $q->where('body', 'like', $needle)->orWhere('author_name', 'like', $needle));
        }

        return response()->json([
            'comments' => $query->orderByDesc('commented_at')->limit(500)->get()->map(fn (StudioComment $c) => $c->toStudioArray())->values()->all(),
            'counts' => [
                'open' => StudioComment::query()->where('is_mine', false)->where('status', 'open')->where('is_hidden', false)->count(),
                'replied' => StudioComment::query()->where('is_mine', false)->where('status', 'replied')->count(),
                'resolved' => StudioComment::query()->where('is_mine', false)->where('status', 'resolved')->count(),
            ],
        ]);
    }

    public function inboxSync(Request $request): JsonResponse
    {
        $this->authorize('social_media.publish');
        @set_time_limit(300);
        $accounts = SocialMediaAccount::query()
            ->whereIn('platform', $this->registry->platforms())
            ->where('status', '!=', 'disconnected')
            ->when($request->filled('account_id'), fn ($q) => $q->whereKey((int) $request->input('account_id')))
            ->get();

        $synced = 0;
        $errors = [];
        foreach ($accounts as $account) {
            $result = $this->inbox->sync($account);
            $synced += $result['synced'];
            if ($result['error']) {
                $errors[] = $account->account_name.': '.$result['error'];
            }
        }

        return response()->json(['ok' => true, 'synced' => $synced, 'errors' => $errors, 'stats' => $this->stats()]);
    }

    public function reply(Request $request, StudioComment $comment): JsonResponse
    {
        $this->authorize('social_media.publish');
        $data = $request->validate(['text' => ['required', 'string', 'max:8000']]);
        try {
            $account = $comment->account;
            $this->registry->driver($comment->platform)->reply($account, $comment, trim($data['text']));
        } catch (Throwable $e) {
            return $this->fail($e->getMessage());
        }
        $comment->forceFill([
            'status' => 'replied', 'reply_text' => trim($data['text']),
            'replied_at' => Carbon::now(config('app.timezone')), 'replied_by' => $request->user()->name,
        ])->save();

        return response()->json(['ok' => true, 'comment' => $comment->load('account:id,account_name,platform')->toStudioArray(), 'stats' => $this->stats()]);
    }

    public function commentAction(Request $request, StudioComment $comment, string $action): JsonResponse
    {
        $this->authorize('social_media.publish');
        $driver = $this->registry->driver($comment->platform);
        try {
            switch ($action) {
                case 'hide':
                    $hide = ! $comment->is_hidden;
                    $driver->hide($comment->account, $comment, $hide);
                    $comment->is_hidden = $hide;
                    $comment->save();
                    break;
                case 'delete':
                    $driver->delete($comment->account, $comment);
                    $comment->delete();

                    return response()->json(['ok' => true, 'deleted' => true, 'stats' => $this->stats()]);
                case 'like':
                    $driver->like($comment->account, $comment);
                    $comment->increment('like_count');
                    break;
                case 'resolve':
                    $comment->status = $comment->status === 'resolved' ? 'open' : 'resolved';
                    $comment->save();
                    break;
                default:
                    return $this->fail('Unknown action.', 404);
            }
        } catch (Throwable $e) {
            return $this->fail($e->getMessage());
        }

        return response()->json(['ok' => true, 'comment' => $comment->fresh('account:id,account_name,platform')->toStudioArray(), 'stats' => $this->stats()]);
    }

    // --------------------------------------------------------------- accounts

    public function storeManual(Request $request): JsonResponse
    {
        $this->authorize('social_media.connect');
        $platform = $request->string('platform')->toString();
        $meta = $this->registry->catalog()[$platform] ?? null;
        if (! $meta || ($meta['connect'] ?? '') !== 'manual') {
            return $this->fail('That network connects through its own sign-in button.');
        }

        $rules = ['platform' => ['required', 'string']];
        foreach ($meta['fields'] as $field) {
            $rules[$field['name']] = [$field['required'] ? 'required' : 'nullable', 'string', 'max:2000'];
        }
        $data = $request->validate($rules);

        try {
            $identity = $this->verifyManual($platform, $data);
        } catch (Throwable $e) {
            return $this->fail('Could not verify those credentials: '.$e->getMessage());
        }

        $account = SocialMediaAccount::query()->updateOrCreate(
            ['platform' => $platform, 'external_account_id' => $identity['external_account_id']],
            [
                'account_name' => $identity['name'],
                'username' => $identity['username'] ?? null,
                'profile_url' => $identity['profile_url'] ?? null,
                'access_token' => $data['access_token'],
                'token_expires_at' => null,
                'status' => 'connected',
                'sync_enabled' => false,
                'last_sync_error' => null,
                'created_by' => $request->user()->id,
            ]
        );

        return response()->json(['ok' => true, 'account' => $account->account_name, 'accounts' => $this->accountsPayload(), 'stats' => $this->stats()]);
    }

    /** @return array{external_account_id:string,name:string,username?:?string,profile_url?:?string} */
    private function verifyManual(string $platform, array $data): array
    {
        if ($platform === 'bluesky') {
            $pds = rtrim((string) ($data['profile_url'] ?? '') ?: 'https://bsky.social', '/');
            $res = Http::acceptJson()->timeout(30)->post($pds.'/xrpc/com.atproto.server.createSession', [
                'identifier' => $data['external_account_id'], 'password' => $data['access_token'],
            ]);
            if (! $res->successful()) {
                throw new \RuntimeException((string) ($res->json('message') ?? 'Bluesky rejected the handle / app password.'));
            }
            $handle = (string) $res->json('handle', $data['external_account_id']);

            return ['external_account_id' => $handle, 'name' => $handle, 'username' => $handle, 'profile_url' => $pds];
        }

        if ($platform === 'mastodon') {
            $base = rtrim((string) $data['profile_url'], '/');
            if (! str_starts_with($base, 'http')) {
                $base = 'https://'.$base;
            }
            $res = Http::withToken($data['access_token'])->acceptJson()->timeout(30)->get($base.'/api/v1/accounts/verify_credentials');
            if (! $res->successful()) {
                throw new \RuntimeException('Mastodon rejected the token (HTTP '.$res->status().').');
            }
            $acct = (string) $res->json('acct');

            return [
                'external_account_id' => $acct.'@'.parse_url($base, PHP_URL_HOST),
                'name' => (string) ($res->json('display_name') ?: $acct),
                'username' => $acct,
                'profile_url' => $base,
            ];
        }

        if ($platform === 'telegram') {
            $token = (string) $data['access_token'];
            $me = Http::acceptJson()->timeout(30)->get('https://api.telegram.org/bot'.$token.'/getMe');
            if (! $me->successful() || ! $me->json('ok')) {
                throw new \RuntimeException('Telegram rejected the bot token.');
            }
            $chat = Http::acceptJson()->timeout(30)->get('https://api.telegram.org/bot'.$token.'/getChat', ['chat_id' => $data['external_account_id']]);
            if (! $chat->successful() || ! $chat->json('ok')) {
                throw new \RuntimeException((string) ($chat->json('description') ?? 'The bot cannot see that channel — add it as an admin.'));
            }
            $title = (string) ($chat->json('result.title') ?? $chat->json('result.username') ?? $data['external_account_id']);

            return [
                'external_account_id' => (string) $chat->json('result.id', $data['external_account_id']),
                'name' => ($data['account_name'] ?? '') ?: $title,
                'username' => $chat->json('result.username'),
                'profile_url' => $chat->json('result.username') ? 'https://t.me/'.$chat->json('result.username') : null,
            ];
        }

        if ($platform === 'wordpress') {
            $base = rtrim((string) $data['profile_url'], '/');
            if (! str_starts_with($base, 'http')) {
                $base = 'https://'.$base;
            }
            $res = Http::withBasicAuth((string) $data['external_account_id'], (string) $data['access_token'])->acceptJson()->timeout(30)
                ->get($base.'/wp-json/wp/v2/users/me', ['context' => 'edit']);
            if (! $res->successful()) {
                throw new \RuntimeException((string) ($res->json('message') ?: 'WordPress rejected the username / application password (HTTP '.$res->status().').'));
            }
            $site = (string) parse_url($base, PHP_URL_HOST);

            return [
                'external_account_id' => $data['external_account_id'].'@'.$site,
                'name' => $site.' ('.($res->json('name') ?: $data['external_account_id']).')',
                'username' => (string) $data['external_account_id'],
                'profile_url' => $base,
            ];
        }

        if ($platform === 'discord') {
            $url = trim((string) $data['access_token']);
            if (! preg_match('#^https://(?:ptb\.|canary\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+#', $url)) {
                throw new \RuntimeException('That does not look like a Discord webhook URL.');
            }
            $res = Http::acceptJson()->timeout(30)->get($url);
            if (! $res->successful()) {
                throw new \RuntimeException('Discord rejected the webhook (HTTP '.$res->status().').');
            }

            return [
                'external_account_id' => (string) $res->json('id'),
                'name' => ($data['account_name'] ?? '') ?: ('#'.($res->json('name') ?: 'discord-channel')),
                'username' => null,
                'profile_url' => null,
            ];
        }

        throw new \RuntimeException('Unsupported network.');
    }

    public function destroyAccount(SocialMediaAccount $account): JsonResponse
    {
        $this->authorize('social_media.manage');
        StudioComment::query()->where('account_id', $account->id)->delete();
        $account->delete();

        return response()->json(['ok' => true, 'accounts' => $this->accountsPayload(), 'stats' => $this->stats()]);
    }

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], $status);
    }
}
