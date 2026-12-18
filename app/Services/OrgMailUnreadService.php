<?php

namespace App\Services;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Unread count of an organisation mailbox (the Inbox badge Gmail shows).
 *
 * Uses a Google Workspace service account with domain-wide delegation. The only scope asked for is
 * gmail.labels: it can read label counters but cannot read, send or change any message.
 * The Workspace admin must authorise that scope for the service account's client id
 * (Admin console > Security > API controls > Domain-wide delegation).
 */
class OrgMailUnreadService
{
    public const SCOPE = 'https://www.googleapis.com/auth/gmail.labels';

    public function keyPath(): ?string
    {
        $path = config('services.org_mails.service_account_json') ?: config('services.meetings.google.service_account_json');

        return filled($path) && is_file((string) $path) ? (string) $path : null;
    }

    public function configured(): bool
    {
        return $this->keyPath() !== null;
    }

    /**
     * @return array{count: ?int, error: ?string}
     */
    public function unread(string $email): array
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return ['count' => null, 'error' => 'No address'];
        }

        $key = 'org_mail_unread_'.md5($email);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        $result = $this->fetch($email);
        // Successful answers are kept for a few minutes, failures only briefly so a fix shows quickly.
        Cache::put($key, $result, $result['count'] !== null
            ? now()->addMinutes(max(1, (int) config('services.org_mails.cache_minutes', 5)))
            : now()->addSeconds(60));

        return $result;
    }

    /**
     * @return array{count: ?int, error: ?string}
     */
    protected function fetch(string $email): array
    {
        $path = $this->keyPath();
        if ($path === null) {
            return ['count' => null, 'error' => 'Not set up'];
        }

        try {
            $credentials = new ServiceAccountCredentials([self::SCOPE], $path, $email);
            $token = $credentials->fetchAuthToken();
            $access = (string) ($token['access_token'] ?? '');
            if ($access === '') {
                return ['count' => null, 'error' => 'No access token'];
            }

            $response = Http::withToken($access)
                ->acceptJson()
                ->timeout(15)
                ->get('https://gmail.googleapis.com/gmail/v1/users/me/labels/INBOX');

            if (! $response->successful()) {
                $message = (string) ($response->json('error.message') ?? ('HTTP '.$response->status()));

                return ['count' => null, 'error' => mb_substr($message, 0, 160)];
            }

            return ['count' => (int) $response->json('messagesUnread', 0), 'error' => null];
        } catch (\Throwable $e) {
            // The usual cause is "unauthorized_client": the service account is not delegated for this scope.
            $message = $e->getMessage();
            if (str_contains($message, 'unauthorized_client')) {
                $message = 'Domain-wide delegation for gmail.labels is not authorised in the Google Admin console';
            } elseif (str_contains($message, 'invalid_grant')) {
                $message = 'Google refused this mailbox (not a Workspace user, suspended, or not delegated)';
            }
            Log::info('Org mail unread lookup failed', ['email' => $email, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return ['count' => null, 'error' => mb_substr($message, 0, 160)];
        }
    }
}
