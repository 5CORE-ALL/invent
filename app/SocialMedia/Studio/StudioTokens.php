<?php

namespace App\SocialMedia\Studio;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaAuthException;
use Illuminate\Support\Facades\Http;

/** Returns a usable access token for an account, refreshing it first when the platform allows. */
class StudioTokens
{
    public static function fresh(SocialMediaAccount $account): string
    {
        $token = (string) $account->access_token;
        if ($token === '') {
            throw new SocialMediaAuthException('No access token stored for '.$account->account_name.' — reconnect the account.');
        }

        $expires = $account->token_expires_at;
        // Threads tokens live 60 days and renew from themselves (no refresh token), so renew them a week early.
        $threads = $account->platform === 'threads';
        if (! $expires || $expires->gt(now()->addMinutes($threads ? 7 * 24 * 60 : 2))) {
            return $token;
        }

        if ($threads) {
            if (self::refresh($account) || ! $expires->isPast()) {
                return (string) $account->access_token;
            }
            throw new SocialMediaAuthException('Threads token expired for '.$account->account_name.' — reconnect the account.');
        }

        if (! $account->refresh_token) {
            throw new SocialMediaAuthException(ucfirst($account->platform).' token expired for '.$account->account_name.' — reconnect the account.');
        }

        $refreshed = self::refresh($account);
        if (! $refreshed) {
            throw new SocialMediaAuthException(ucfirst($account->platform).' token expired for '.$account->account_name.' — reconnect the account.');
        }

        return (string) $account->access_token;
    }

    private static function refresh(SocialMediaAccount $account): bool
    {
        $refresh = (string) $account->refresh_token;
        $platform = $account->platform;

        if ($platform === 'threads') {
            $res = Http::acceptJson()->timeout(30)->get('https://graph.threads.net/refresh_access_token', [
                'grant_type' => 'th_refresh_token', 'access_token' => (string) $account->access_token,
            ]);
        } elseif ($platform === 'pinterest') {
            $cfg = config('social_media.oauth.pinterest');
            $res = Http::asForm()->timeout(30)->withBasicAuth((string) $cfg['client_id'], (string) $cfg['client_secret'])
                ->post('https://api.pinterest.com/v5/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
        } elseif ($platform === 'reddit') {
            $cfg = config('social_media.oauth.reddit');
            $res = Http::asForm()->timeout(30)->withBasicAuth((string) $cfg['client_id'], (string) $cfg['client_secret'])
                ->withHeaders(['User-Agent' => (string) ($cfg['user_agent'] ?? 'web:5core-social-studio:1.0')])
                ->post('https://www.reddit.com/api/v1/access_token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
        } elseif ($platform === 'tumblr') {
            $cfg = config('social_media.oauth.tumblr');
            $res = Http::asForm()->timeout(30)->post('https://api.tumblr.com/v2/oauth2/token', [
                'grant_type' => 'refresh_token', 'refresh_token' => $refresh,
                'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
            ]);
        } elseif ($platform === 'google_business') {
            $cfg = config('social_media.oauth.gbp');
            $res = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
                'refresh_token' => $refresh, 'grant_type' => 'refresh_token',
            ]);
        } elseif ($platform === 'youtube') {
            $cfg = config('social_media.oauth.google');
            $res = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
                'refresh_token' => $refresh, 'grant_type' => 'refresh_token',
            ]);
        } elseif ($platform === 'x') {
            $cfg = config('social_media.oauth.x');
            $req = Http::asForm()->timeout(30);
            if (! empty($cfg['client_secret'])) {
                $req = $req->withBasicAuth((string) $cfg['client_id'], (string) $cfg['client_secret']);
            }
            $res = $req->post('https://api.x.com/2/oauth2/token', [
                'refresh_token' => $refresh, 'grant_type' => 'refresh_token', 'client_id' => $cfg['client_id'],
            ]);
        } elseif ($platform === 'linkedin') {
            $cfg = config('social_media.oauth.linkedin');
            $res = Http::asForm()->timeout(30)->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'refresh_token', 'refresh_token' => $refresh,
                'client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
            ]);
        } elseif ($platform === 'tiktok') {
            $cfg = config('social_media.oauth.tiktok');
            $res = Http::asForm()->timeout(30)->post('https://open.tiktokapis.com/v2/oauth/token/', [
                'client_key' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'],
                'grant_type' => 'refresh_token', 'refresh_token' => $refresh,
            ]);
        } else {
            return false;
        }

        $json = $res->json() ?? [];
        $access = $json['access_token'] ?? null;
        if (! $res->successful() || ! $access) {
            return false;
        }

        $account->access_token = $access;
        if (! empty($json['refresh_token'])) {
            $account->refresh_token = $json['refresh_token'];
        }
        $account->token_expires_at = ! empty($json['expires_in']) ? now()->addSeconds((int) $json['expires_in']) : null;
        $account->status = 'connected';
        $account->save();

        return true;
    }
}
