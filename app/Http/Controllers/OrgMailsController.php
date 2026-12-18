<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OrgMailUnreadService;
use App\Support\ChatWorkspace;
use App\Support\SuperAdminAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * The Google mailboxes of the organization, taken from the accounts in this app.
 * A click opens Google's own account chooser for that address. This page never sees a password
 * and never signs in as someone else.
 */
class OrgMailsController extends Controller
{
    private const DOMAIN = '5core.com';

    public function index()
    {
        return view('org-mails.index', ['domain' => self::DOMAIN]);
    }

    public function data(Request $request)
    {
        $columns = ['id', 'name', 'email', 'is_active', 'avatar'];
        foreach (['role', 'designation', 'google_id', 'deactivated_at'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                $columns[] = $column;
            }
        }

        $rows = User::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('name')
            ->get($columns)
            ->map(function ($user) {
                $email = strtolower(trim((string) $user->email));
                $domain = str_contains($email, '@') ? substr($email, strrpos($email, '@') + 1) : '';

                return [
                    'name' => trim((string) ($user->name ?? '')) !== '' ? (string) $user->name : $email,
                    'email' => $email,
                    // Only a real uploaded picture; users without one keep their initials.
                    'avatar' => trim((string) ($user->avatar ?? '')) !== '' ? ChatWorkspace::avatarUrl($user) : null,
                    'domain' => $domain,
                    'role' => (string) ($user->role ?? ''),
                    'designation' => (string) ($user->designation ?? ''),
                    'active' => (bool) $user->is_active,
                    'google' => trim((string) ($user->google_id ?? '')) !== '',
                    'gmail' => $this->openUrl($email, 'https://mail.google.com/mail/'),
                    'drive' => $this->openUrl($email, 'https://drive.google.com/'),
                    'calendar' => $this->openUrl($email, 'https://calendar.google.com/'),
                ];
            })
            ->filter(fn ($row) => $row['email'] !== '')
            ->unique('email')
            ->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total' => $rows->count(),
                'org' => $rows->where('domain', self::DOMAIN)->count(),
                'active' => $rows->where('active', true)->count(),
                'domain' => self::DOMAIN,
                'unread_allowed' => $this->canSeeUnread(),
                'unread_configured' => app(OrgMailUnreadService::class)->configured(),
            ],
        ]);
    }

    /**
     * Unread (Inbox) counts for up to 10 org mailboxes per call; the page asks in small batches.
     * Only addresses of users in this app on the org domain are ever looked up.
     */
    public function unread(Request $request, OrgMailUnreadService $service)
    {
        if (! $this->canSeeUnread()) {
            return response()->json(['success' => false, 'message' => 'Not allowed.'], 403);
        }
        if (! $service->configured()) {
            return response()->json(['success' => true, 'configured' => false, 'counts' => []]);
        }

        $data = $request->validate([
            'emails' => 'required|array|min:1|max:10',
            'emails.*' => 'required|string|max:190',
        ]);

        $wanted = collect($data['emails'])->map(fn ($e) => strtolower(trim($e)))
            ->filter(fn ($e) => str_ends_with($e, '@'.self::DOMAIN))
            ->unique()->values();
        $known = User::query()->whereIn('email', $wanted->all())->pluck('email')->map(fn ($e) => strtolower(trim($e)))->all();

        $counts = [];
        foreach ($wanted as $email) {
            $counts[$email] = in_array($email, $known, true)
                ? $service->unread($email)
                : ['count' => null, 'error' => 'Not a user of this app'];
        }

        return response()->json(['success' => true, 'configured' => true, 'counts' => $counts]);
    }

    /** Mailbox counters are shown to the task admins only. */
    private function canSeeUnread(): bool
    {
        return SuperAdminAccess::isTaskAdmin(Auth::user());
    }

    /** Google's account chooser, prefilled with this address, then the app asked for. */
    private function openUrl(string $email, string $continue): string
    {
        return 'https://accounts.google.com/AccountChooser?Email='.rawurlencode($email)
            .'&continue='.rawurlencode($continue);
    }
}
