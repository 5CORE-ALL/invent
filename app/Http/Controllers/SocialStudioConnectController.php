<?php

namespace App\Http\Controllers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Studio\StudioSchema;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * One-click "Connect" flows (OAuth 2). Each provider returns the accounts the signed-in person manages;
 * every one of them is stored encrypted in social_media_accounts, the same table the analytics module reads.
 */
class SocialStudioConnectController extends Controller
{
    private const PROVIDERS = ['meta', 'linkedin', 'google', 'x', 'tiktok', 'pinterest', 'threads', 'reddit', 'gbp', 'tumblr'];

    public function redirect(Request $request, string $provider)
    {
        $this->authorize('social_media.connect');
        StudioSchema::ensure();
        if (! in_array($provider, self::PROVIDERS, true)) {
            abort(404);
        }
        $cfg = config("social_media.oauth.$provider");
        if (blank($cfg['client_id'] ?? null) || blank($cfg['client_secret'] ?? null)) {
            return $this->back('err', $this->label($provider).' app keys are not set yet. Add them to .env (see config/social_media.php → oauth), then try again.');
        }

        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put("studio_oauth.$provider", ['state' => $state, 'verifier' => $verifier]);
        $redirect = $this->callbackUrl($provider);

        $url = match ($provider) {
            'meta' => 'https://www.facebook.com/'.config('social_media.graph_version', 'v21.0').'/dialog/oauth?'.http_build_query([
                'client_id' => $cfg['client_id'], 'redirect_uri' => $redirect, 'state' => $state,
                'scope' => $cfg['scopes'], 'response_type' => 'code',
            ]),
            'linkedin' => 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
                'response_type' => 'code', 'client_id' => $cfg['client_id'], 'redirect_uri' => $redirect,
                'state' => $state, 'scope' => $cfg['scopes'],
            ]),
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
                'response_type' => 'code', 'client_id' => $cfg['client_id'], 'redirect_uri' => $redirect,
                'scope' => $cfg['scopes'], 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
            ]),
            'x' => 'https://x.com/i/oauth2/authorize?'.http_build_query([
                'response_type' => 'code', 'client_id' => $cfg['client_id'], 'redirect_uri' => $redirect,
                'scope' => $cfg['scopes'], 'state' => $state,
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
                'code_challenge_method' => 'S256',
            ]),
            'tiktok' => 'https://www.tiktok.com/v2/auth/authorize/?'.http_build_query([
                'client_key' => $cfg['client_id'], 'scope' => $cfg['scopes'], 'response_type' => 'code',
                'redirect_uri' => $redirect, 'state' => $state,
            ]),
            'pinterest' => 'https://www.pinterest.com/oauth/?'.http_build_query([
                'client_id' => $cfg['client_id'], 'redirect_uri' => $redirect, 'response_type' => 'code',
                'scope' => $cfg['scopes'], 'state' => $state,
            ]),
            'threads' => 'https://threads.net/oauth/authorize?'.http_build_query([
                'client_id' => $cfg['client_id'], 'redirect_uri' => $redirect, 'scope' => $cfg['scopes'],
                'response_type' => 'code', 'state' => $state,
            ]),
            'reddit' => 'https://www.reddit.com/api/v1/authorize?'.http_build_query([
                'client_id' => $cfg['client_id'], 'response_type' => 'code', 'state' => $state,
                'redirect_uri' => $redirect, 'duration' => 'permanent', 'scope' => $cfg['scopes'],
            ]),
            'gbp' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
                'response_type' => 'code', 'client_id' => $cfg['client_id'], 'redirect_uri' => $redirect,
                'scope' => $cfg['scopes'], 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
            ]),
            'tumblr' => 'https://www.tumblr.com/oauth2/authorize?'.http_build_query([
                'client_id' => $cfg['client_id'], 'response_type' => 'code', 'scope' => $cfg['scopes'],
                'state' => $state, 'redirect_uri' => $redirect,
            ]),
        };

        return redirect()->away($url);
    }

    public function callback(Request $request, string $provider)
    {
        $this->authorize('social_media.connect');
        StudioSchema::ensure();
        if (! in_array($provider, self::PROVIDERS, true)) {
            abort(404);
        }

        $saved = $request->session()->pull("studio_oauth.$provider");
        if ($request->filled('error')) {
            return $this->back('err', $this->label($provider).' sign-in was cancelled: '.($request->input('error_description') ?: $request->input('error')));
        }
        if (! $saved || ! hash_equals((string) $saved['state'], (string) $request->input('state'))) {
            return $this->back('err', 'Sign-in session expired. Please press Connect again.');
        }

        try {
            @set_time_limit(120);
            $accounts = match ($provider) {
                'meta' => $this->meta((string) $request->input('code')),
                'linkedin' => $this->linkedin((string) $request->input('code')),
                'google' => $this->google((string) $request->input('code')),
                'x' => $this->x((string) $request->input('code'), (string) $saved['verifier']),
                'tiktok' => $this->tiktok((string) $request->input('code')),
                'pinterest' => $this->pinterest((string) $request->input('code')),
                'threads' => $this->threads((string) $request->input('code')),
                'reddit' => $this->reddit((string) $request->input('code')),
                'gbp' => $this->gbp((string) $request->input('code')),
                'tumblr' => $this->tumblr((string) $request->input('code')),
            };
        } catch (Throwable $e) {
            return $this->back('err', 'Could not connect '.$this->label($provider).': '.$e->getMessage());
        }

        if ($accounts === []) {
            return $this->back('err', $this->label($provider).' signed in, but no manageable accounts were found. Make sure you are an admin of the Page / channel / company.');
        }

        $names = [];
        foreach ($accounts as $row) {
            $this->save($row, (int) $request->user()->id);
            $names[] = $row['name'].' ('.ucfirst($row['platform']).')';
        }

        return $this->back('ok', 'Connected '.count($accounts).' account(s): '.implode(', ', array_slice($names, 0, 6)).(count($names) > 6 ? '…' : ''));
    }

    private function callbackUrl(string $provider): string
    {
        return route('social-media.studio.connect.callback', $provider);
    }

    private function back(string $type, string $message)
    {
        return redirect()->route('social-media.studio', ['tab' => 'connect'])
            ->with('studio_flash', ['type' => $type, 'message' => $message]);
    }

    /** @param  array<string, mixed>  $row */
    private function save(array $row, int $userId): void
    {
        $account = SocialMediaAccount::query()->firstOrNew([
            'platform' => $row['platform'],
            'external_account_id' => $row['external_account_id'],
        ]);
        $isNew = ! $account->exists;
        $account->fill([
            'account_name' => $row['name'],
            'username' => $row['username'] ?? $account->username,
            'profile_url' => $row['profile_url'] ?? $account->profile_url,
            'access_token' => $row['access_token'],
            'token_expires_at' => $row['expires_at'] ?? null,
            'status' => 'connected',
            'last_sync_error' => null,
        ]);
        if (! empty($row['refresh_token'])) {
            $account->refresh_token = $row['refresh_token'];
        }
        if ($isNew) {
            $account->sync_enabled = (bool) ($row['sync'] ?? true);
            $account->created_by = $userId;
        }
        $account->save();
    }

    private function json(Response $response, string $what): array
    {
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            $msg = is_array($json) ? ($json['error']['message'] ?? $json['error_description'] ?? $json['message'] ?? (is_string($json['error'] ?? null) ? $json['error'] : null)) : null;
            throw new RuntimeException($what.' failed'.($msg ? ': '.$msg : ' (HTTP '.$response->status().')'));
        }

        return $json;
    }

    private function expiry(array $token): ?\Carbon\Carbon
    {
        return ! empty($token['expires_in']) ? now()->addSeconds((int) $token['expires_in']) : null;
    }

    // ------------------------------------------------------------------ Meta

    /** @return list<array<string, mixed>> */
    private function meta(string $code): array
    {
        $cfg = config('social_media.oauth.meta');
        $v = config('social_media.graph_version', 'v21.0');
        $short = $this->json(Http::acceptJson()->timeout(30)->get("https://graph.facebook.com/$v/oauth/access_token", [
            'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
            'redirect_uri' => $this->callbackUrl('meta'), 'code' => $code,
        ]), 'Facebook token exchange');
        $long = $this->json(Http::acceptJson()->timeout(30)->get("https://graph.facebook.com/$v/oauth/access_token", [
            'grant_type' => 'fb_exchange_token', 'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
            'fb_exchange_token' => $short['access_token'],
        ]), 'Facebook long-lived token');

        return $this->metaPages((string) $long['access_token']);
    }

    /**
     * Use the Meta token that is already in .env (META_ACCESS_TOKEN, used by the Ads pages) to pull in every
     * Facebook Page + linked Instagram account it can see. No new login needed.
     */
    public function importMeta(Request $request)
    {
        $this->authorize('social_media.connect');
        StudioSchema::ensure();
        $token = (string) (config('services.meta.access_token') ?: config('services.facebook.access_token'));
        if ($token === '') {
            return $this->back('err', 'No META_ACCESS_TOKEN / FACEBOOK_ACCESS_TOKEN found in .env.');
        }

        try {
            $accounts = $this->metaPages($token);
        } catch (Throwable $e) {
            return $this->back('err', 'Could not import from the existing Meta token: '.$e->getMessage().' (that token probably lacks pages_show_list / pages_manage_posts — use the Facebook "Connect" button instead).');
        }
        if ($accounts === []) {
            return $this->back('err', 'The existing Meta token cannot see any Pages with a Page access token. Use the Facebook "Connect" button instead.');
        }
        $names = [];
        foreach ($accounts as $row) {
            $this->save($row, (int) $request->user()->id);
            $names[] = $row['name'].' ('.ucfirst($row['platform']).')';
        }

        return $this->back('ok', 'Imported '.count($accounts).' account(s): '.implode(', ', array_slice($names, 0, 8)).(count($names) > 8 ? '…' : ''));
    }

    /** @return list<array<string, mixed>> */
    private function metaPages(string $userToken): array
    {
        $v = config('social_media.graph_version', 'v21.0');
        $accounts = [];
        $url = "https://graph.facebook.com/$v/me/accounts";
        $query = [
            'fields' => 'id,name,username,link,access_token,instagram_business_account{id,username,name}',
            'limit' => 100, 'access_token' => $userToken,
        ];
        for ($page = 0; $page < 5 && $url; $page++) {
            $res = $this->json(Http::acceptJson()->timeout(30)->get($url, $query), 'Facebook Pages list');
            foreach ($res['data'] ?? [] as $p) {
                if (empty($p['access_token'])) {
                    continue;
                }
                $accounts[] = [
                    'platform' => 'facebook', 'external_account_id' => (string) $p['id'], 'name' => $p['name'],
                    'username' => $p['username'] ?? null, 'profile_url' => $p['link'] ?? null,
                    'access_token' => $p['access_token'], 'expires_at' => null,
                ];
                if (! empty($p['instagram_business_account']['id'])) {
                    $ig = $p['instagram_business_account'];
                    $accounts[] = [
                        'platform' => 'instagram', 'external_account_id' => (string) $ig['id'],
                        'name' => $ig['name'] ?? ('@'.($ig['username'] ?? $ig['id'])), 'username' => $ig['username'] ?? null,
                        'profile_url' => isset($ig['username']) ? 'https://www.instagram.com/'.$ig['username'] : null,
                        'access_token' => $p['access_token'], 'expires_at' => null,
                    ];
                }
            }
            $url = $res['paging']['next'] ?? null;
            $query = [];
        }

        return $accounts;
    }

    // -------------------------------------------------------------- LinkedIn

    /** @return list<array<string, mixed>> */
    private function linkedin(string $code): array
    {
        $cfg = config('social_media.oauth.linkedin');
        $token = $this->json(Http::asForm()->acceptJson()->timeout(30)->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->callbackUrl('linkedin'),
            'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
        ]), 'LinkedIn token exchange');
        $access = $token['access_token'];
        $common = ['access_token' => $access, 'expires_at' => $this->expiry($token), 'refresh_token' => $token['refresh_token'] ?? null];
        $headers = [
            'Linkedin-Version' => (string) config('social_media.linkedin_version', '202608'),
            'X-Restli-Protocol-Version' => '2.0.0',
        ];

        $accounts = [];
        try {
            $me = $this->json(Http::withToken($access)->acceptJson()->timeout(30)->get('https://api.linkedin.com/v2/userinfo'), 'LinkedIn profile');
            $accounts[] = $common + [
                'platform' => 'linkedin', 'external_account_id' => 'person:'.$me['sub'],
                'name' => trim(($me['name'] ?? '') ?: 'LinkedIn profile').' (profile)', 'sync' => false,
            ];
        } catch (Throwable) {
        }

        try {
            $acl = $this->json(Http::withToken($access)->withHeaders($headers)->acceptJson()->timeout(30)->get('https://api.linkedin.com/rest/organizationAcls', [
                'q' => 'roleAssignee', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED',
            ]), 'LinkedIn company list');
            foreach ($acl['elements'] ?? [] as $el) {
                $urn = (string) ($el['organization'] ?? '');
                if (! preg_match('/(\d+)$/', $urn, $m)) {
                    continue;
                }
                $name = 'Company '.$m[1];
                $vanity = null;
                try {
                    $org = $this->json(Http::withToken($access)->withHeaders($headers)->acceptJson()->timeout(30)->get('https://api.linkedin.com/rest/organizations/'.$m[1]), 'LinkedIn company');
                    $name = $org['localizedName'] ?? $name;
                    $vanity = $org['vanityName'] ?? null;
                } catch (Throwable) {
                }
                $accounts[] = $common + [
                    'platform' => 'linkedin', 'external_account_id' => $m[1], 'name' => $name,
                    'username' => $vanity, 'profile_url' => $vanity ? 'https://www.linkedin.com/company/'.$vanity : null, 'sync' => true,
                ];
            }
        } catch (Throwable) {
        }

        return $accounts;
    }

    // ---------------------------------------------------------------- Google

    /** @return list<array<string, mixed>> */
    private function google(string $code): array
    {
        $cfg = config('social_media.oauth.google');
        $token = $this->json(Http::asForm()->acceptJson()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->callbackUrl('google'),
            'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
        ]), 'Google token exchange');
        $channels = $this->json(Http::withToken($token['access_token'])->acceptJson()->timeout(30)->get('https://www.googleapis.com/youtube/v3/channels', [
            'part' => 'snippet', 'mine' => 'true', 'maxResults' => 50,
        ]), 'YouTube channel list');

        $accounts = [];
        foreach ($channels['items'] ?? [] as $ch) {
            $custom = $ch['snippet']['customUrl'] ?? null;
            $accounts[] = [
                'platform' => 'youtube', 'external_account_id' => (string) $ch['id'],
                'name' => $ch['snippet']['title'] ?? $ch['id'], 'username' => $custom,
                'profile_url' => $custom ? 'https://www.youtube.com/'.ltrim($custom, '@/') : 'https://www.youtube.com/channel/'.$ch['id'],
                'access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null,
                'expires_at' => $this->expiry($token),
            ];
        }

        return $accounts;
    }

    // ------------------------------------------------------------------ X

    /** @return list<array<string, mixed>> */
    private function x(string $code, string $verifier): array
    {
        $cfg = config('social_media.oauth.x');
        $req = Http::asForm()->acceptJson()->timeout(30)->withBasicAuth((string) $cfg['client_id'], (string) $cfg['client_secret']);
        $token = $this->json($req->post('https://api.x.com/2/oauth2/token', [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->callbackUrl('x'),
            'code_verifier' => $verifier, 'client_id' => $cfg['client_id'],
        ]), 'X token exchange');
        $me = $this->json(Http::withToken($token['access_token'])->acceptJson()->timeout(30)->get('https://api.x.com/2/users/me', [
            'user.fields' => 'username,name',
        ]), 'X profile');
        $u = $me['data'] ?? [];

        return [[
            'platform' => 'x', 'external_account_id' => (string) $u['id'], 'name' => $u['name'] ?? ('@'.$u['username']),
            'username' => $u['username'] ?? null, 'profile_url' => isset($u['username']) ? 'https://x.com/'.$u['username'] : null,
            'access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null,
            'expires_at' => $this->expiry($token),
        ]];
    }

    // --------------------------------------------------------------- TikTok

    /** @return list<array<string, mixed>> */
    private function tiktok(string $code): array
    {
        $cfg = config('social_media.oauth.tiktok');
        $token = $this->json(Http::asForm()->acceptJson()->timeout(30)->post('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'], 'code' => $code,
            'grant_type' => 'authorization_code', 'redirect_uri' => $this->callbackUrl('tiktok'),
        ]), 'TikTok token exchange');
        $info = $this->json(Http::withToken($token['access_token'])->acceptJson()->timeout(30)->get('https://open.tiktokapis.com/v2/user/info/', [
            'fields' => 'open_id,display_name,username,avatar_url',
        ]), 'TikTok profile');
        $u = $info['data']['user'] ?? [];

        return [[
            'platform' => 'tiktok', 'external_account_id' => (string) ($u['open_id'] ?? $token['open_id'] ?? ''),
            'name' => $u['display_name'] ?? ($u['username'] ?? 'TikTok'), 'username' => $u['username'] ?? null,
            'profile_url' => ! empty($u['username']) ? 'https://www.tiktok.com/@'.$u['username'] : null,
            'access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null,
            'expires_at' => $this->expiry($token),
        ]];
    }

    // ------------------------------------------------------------- Pinterest

    /** One Studio account per board. @return list<array<string, mixed>> */
    private function pinterest(string $code): array
    {
        $cfg = config('social_media.oauth.pinterest');
        $token = $this->json(Http::asForm()->acceptJson()->timeout(30)->withBasicAuth((string) $cfg['client_id'], (string) $cfg['client_secret'])
            ->post('https://api.pinterest.com/v5/oauth/token', [
                'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->callbackUrl('pinterest'),
            ]), 'Pinterest token exchange');
        $common = ['access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null, 'expires_at' => $this->expiry($token), 'sync' => false];

        $me = $this->json(Http::withToken($token['access_token'])->acceptJson()->timeout(30)->get('https://api.pinterest.com/v5/user_account'), 'Pinterest profile');
        $user = (string) ($me['username'] ?? 'pinterest');

        $accounts = [];
        $query = ['page_size' => 100];
        for ($page = 0; $page < 5; $page++) {
            $res = $this->json(Http::withToken($token['access_token'])->acceptJson()->timeout(30)->get('https://api.pinterest.com/v5/boards', $query), 'Pinterest boards');
            foreach ($res['items'] ?? [] as $b) {
                $accounts[] = $common + [
                    'platform' => 'pinterest', 'external_account_id' => (string) $b['id'],
                    'name' => $user.' · '.($b['name'] ?? 'Board'), 'username' => $user,
                    'profile_url' => 'https://www.pinterest.com/'.$user.'/'.Str::slug((string) ($b['name'] ?? '')).'/',
                ];
            }
            if (empty($res['bookmark'])) {
                break;
            }
            $query['bookmark'] = $res['bookmark'];
        }

        return $accounts;
    }

    // --------------------------------------------------------------- Threads

    /** @return list<array<string, mixed>> */
    private function threads(string $code): array
    {
        $cfg = config('social_media.oauth.threads');
        $short = $this->json(Http::asForm()->acceptJson()->timeout(30)->post('https://graph.threads.net/oauth/access_token', [
            'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'], 'code' => $code,
            'grant_type' => 'authorization_code', 'redirect_uri' => $this->callbackUrl('threads'),
        ]), 'Threads token exchange');
        $long = $this->json(Http::acceptJson()->timeout(30)->get('https://graph.threads.net/access_token', [
            'grant_type' => 'th_exchange_token', 'client_secret' => $cfg['client_secret'], 'access_token' => $short['access_token'],
        ]), 'Threads long-lived token');
        $me = $this->json(Http::acceptJson()->timeout(30)->get('https://graph.threads.net/v1.0/me', [
            'fields' => 'id,username,name', 'access_token' => $long['access_token'],
        ]), 'Threads profile');

        return [[
            'platform' => 'threads', 'external_account_id' => (string) $me['id'], 'name' => $me['name'] ?? ('@'.($me['username'] ?? $me['id'])),
            'username' => $me['username'] ?? null, 'profile_url' => isset($me['username']) ? 'https://www.threads.net/@'.$me['username'] : null,
            'access_token' => $long['access_token'], 'expires_at' => $this->expiry($long), 'sync' => false,
        ]];
    }

    // ---------------------------------------------------------------- Reddit

    /** Own profile + every subreddit the person moderates. @return list<array<string, mixed>> */
    private function reddit(string $code): array
    {
        $cfg = config('social_media.oauth.reddit');
        $ua = ['User-Agent' => (string) ($cfg['user_agent'] ?? 'web:5core-social-studio:1.0')];
        $token = $this->json(Http::asForm()->acceptJson()->withHeaders($ua)->timeout(30)->withBasicAuth((string) $cfg['client_id'], (string) $cfg['client_secret'])
            ->post('https://www.reddit.com/api/v1/access_token', [
                'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->callbackUrl('reddit'),
            ]), 'Reddit token exchange');
        $api = fn (string $path, array $q = []) => $this->json(Http::withToken($token['access_token'])->withHeaders($ua)->acceptJson()->timeout(30)
            ->get('https://oauth.reddit.com'.$path, $q + ['raw_json' => 1]), 'Reddit '.$path);
        $common = ['access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null, 'expires_at' => $this->expiry($token), 'sync' => false];

        $me = $api('/api/v1/me');
        $user = (string) $me['name'];
        $accounts = [$common + [
            'platform' => 'reddit', 'external_account_id' => 'u/'.$user, 'name' => 'u/'.$user.' (profile)',
            'username' => $user, 'profile_url' => 'https://www.reddit.com/user/'.$user,
        ]];

        try {
            $mods = $api('/subreddits/mine/moderator', ['limit' => 100]);
            foreach ($mods['data']['children'] ?? [] as $child) {
                $s = $child['data'] ?? [];
                $name = (string) ($s['display_name'] ?? '');
                if ($name === '' || str_starts_with($name, 'u_')) {
                    continue;
                }
                $accounts[] = $common + [
                    'platform' => 'reddit', 'external_account_id' => 'r/'.$name, 'name' => 'r/'.$name,
                    'username' => $user, 'profile_url' => 'https://www.reddit.com/r/'.$name,
                ];
            }
        } catch (Throwable) {
        }

        return $accounts;
    }

    // ------------------------------------------------------- Google Business

    /** One Studio account per location. @return list<array<string, mixed>> */
    private function gbp(string $code): array
    {
        $cfg = config('social_media.oauth.gbp');
        $token = $this->json(Http::asForm()->acceptJson()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->callbackUrl('gbp'),
            'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
        ]), 'Google token exchange');
        $common = ['access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null, 'expires_at' => $this->expiry($token), 'sync' => false];
        $get = fn (string $url, array $q = [], string $what = 'Google Business') => $this->json(Http::withToken($token['access_token'])->acceptJson()->timeout(30)->get($url, $q), $what);

        $accounts = [];
        $list = $get('https://mybusinessaccountmanagement.googleapis.com/v1/accounts', ['pageSize' => 20], 'Business account list');
        foreach ($list['accounts'] ?? [] as $acc) {
            $locs = $get('https://mybusinessbusinessinformation.googleapis.com/v1/'.$acc['name'].'/locations', [
                'readMask' => 'name,title,websiteUri', 'pageSize' => 100,
            ], 'Business location list');
            foreach ($locs['locations'] ?? [] as $loc) {
                $accounts[] = $common + [
                    'platform' => 'google_business', 'external_account_id' => $acc['name'].'/'.$loc['name'],
                    'name' => $loc['title'] ?? $loc['name'], 'profile_url' => $loc['websiteUri'] ?? null,
                ];
            }
        }

        return $accounts;
    }

    // ---------------------------------------------------------------- Tumblr

    /** One Studio account per blog. @return list<array<string, mixed>> */
    private function tumblr(string $code): array
    {
        $cfg = config('social_media.oauth.tumblr');
        $token = $this->json(Http::asForm()->acceptJson()->timeout(30)->post('https://api.tumblr.com/v2/oauth2/token', [
            'grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'], 'redirect_uri' => $this->callbackUrl('tumblr'),
        ]), 'Tumblr token exchange');
        $info = $this->json(Http::withToken($token['access_token'])->acceptJson()->timeout(30)->get('https://api.tumblr.com/v2/user/info'), 'Tumblr profile');

        $accounts = [];
        foreach ($info['response']['user']['blogs'] ?? [] as $b) {
            $accounts[] = [
                'platform' => 'tumblr', 'external_account_id' => (string) $b['name'], 'name' => $b['title'] ?: $b['name'],
                'username' => $b['name'], 'profile_url' => $b['url'] ?? null,
                'access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null,
                'expires_at' => $this->expiry($token), 'sync' => false,
            ];
        }

        return $accounts;
    }

    private function label(string $provider): string
    {
        return ['meta' => 'Meta', 'gbp' => 'Google Business', 'x' => 'X'][$provider] ?? ucfirst($provider);
    }
}
