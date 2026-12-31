@extends('layouts.vertical', ['title' => 'Social Media Accounts'])

@section('css')
    <link rel="stylesheet" href="{{ asset('css/social-accounts.css') }}?v={{ @filemtime(public_path('css/social-accounts.css')) }}">
@endsection

@section('content')
@php
    $looks = [
        'facebook' => ['Facebook', 'ri-facebook-circle-fill', '#1877f2'],
        'instagram' => ['Instagram', 'ri-instagram-line', 'linear-gradient(45deg,#f9a03f,#e1306c 55%,#833ab4)'],
        'linkedin' => ['LinkedIn', 'ri-linkedin-box-fill', '#0a66c2'],
        'youtube' => ['YouTube', 'ri-youtube-fill', '#ff0033'],
        'tiktok' => ['TikTok', 'ri-tiktok-fill', '#111118'],
        'x' => ['X', null, '#111118'],
        'threads' => ['Threads', 'ri-at-line', '#111118'],
    ];
    $look = fn (string $key) => $looks[$key] ?? [ucfirst($key), 'ri-global-line', '#7c4dff'];

    // Health per account, worked out once so the header counts and the cards always agree.
    $rows = $accounts->map(function ($account) use ($latest, $platforms) {
        $token = $account->tokenStatus();
        $tracked = in_array($account->platform, $platforms, true);
        if ($token !== 'valid' || in_array($account->status, ['needs_reconnect', 'disconnected'], true)) {
            $health = ['bad', 'Reconnect needed'];
        } elseif ($account->last_sync_error) {
            $health = ['warn', 'Sync issue'];
        } elseif ($tracked && ! $account->sync_enabled) {
            $health = ['off', 'Sync paused'];
        } else {
            $health = ['ok', 'Healthy'];
        }

        return [
            'account' => $account,
            'token' => $token,
            'tracked' => $tracked,
            'health' => $health,
            'attention' => in_array($health[0], ['bad', 'warn'], true),
            'followers' => $latest[$account->id]['followers'] ?? null,
            'reach' => $latest[$account->id]['reach'] ?? null,
        ];
    });

    $known = $rows->pluck('followers')->filter(fn ($m) => $m && $m->availability === 'available' && $m->metric_value !== null);
    $attention = $rows->where('attention', true)->count();
    $reopen = $errors->any() ? (string) old('_form') : '';
@endphp

<div class="sma" id="sma">
    <div class="sma-hero">
        <div class="sma-hero-top">
            <h1 class="sma-title">Accounts
                <small>Every connected profile, its health and its latest numbers.</small>
            </h1>
            @can('social_media.connect')
                <button type="button" class="sma-btn sma-btn--light" data-bs-toggle="modal" data-bs-target="#smaConnect">
                    <i class="ri-add-line"></i> Connect account
                </button>
            @endcan
        </div>
        <div class="sma-stats">
            <div class="sma-stat"><b>{{ number_format($rows->count()) }}</b><span>Accounts</span></div>
            <div class="sma-stat"><b>{{ number_format($rows->where('health.0', 'ok')->count()) }}</b><span>Healthy</span></div>
            <div class="sma-stat {{ $attention ? 'is-alert' : '' }}"><b>{{ number_format($attention) }}</b><span>Need attention</span></div>
            <div class="sma-stat"><b>{{ $known->isEmpty() ? '—' : number_format($known->sum('metric_value')) }}</b><span>Followers ({{ $known->count() }} reporting)</span></div>
        </div>
        <div class="sma-nav">@include('social-media._nav')</div>
    </div>

    @if (session('status'))<div class="sma-alert sma-alert--ok"><i class="ri-checkbox-circle-fill"></i> {{ session('status') }}</div>@endif
    @if (session('error'))<div class="sma-alert sma-alert--warn"><i class="ri-error-warning-fill"></i> {{ session('error') }}</div>@endif
    @if ($errors->any())<div class="sma-alert sma-alert--bad"><i class="ri-close-circle-fill"></i> {{ $errors->first() }}</div>@endif

    @if ($rows->isNotEmpty())
        <div class="sma-toolbar">
            <label class="sma-search">
                <i class="ri-search-line"></i>
                <input type="search" id="smaSearch" placeholder="Search name, ID or executive" autocomplete="off" aria-label="Search accounts">
            </label>
            <div class="sma-chips" id="smaPlatforms">
                <button type="button" class="sma-chip is-on" data-platform="">All</button>
                @foreach ($rows->countBy(fn ($r) => $r['account']->platform) as $key => $count)
                    <button type="button" class="sma-chip" data-platform="{{ $key }}">{{ $look($key)[0] }} <em>{{ $count }}</em></button>
                @endforeach
            </div>
            <label class="sma-only"><input type="checkbox" id="smaAttention"> Needs attention only</label>
        </div>

        <div class="sma-grid" id="smaGrid">
            @foreach ($rows as $row)
                @php
                    $account = $row['account'];
                    [$label, $icon, $color] = $look($account->platform);
                @endphp
                <article class="sma-card is-{{ $row['health'][0] }}"
                         data-platform="{{ $account->platform }}"
                         data-attention="{{ $row['attention'] ? 1 : 0 }}"
                         data-search="{{ mb_strtolower($account->account_name.' '.$account->username.' '.$account->external_account_id.' '.($account->user->name ?? '')) }}">
                    <header class="sma-card-head">
                        <span class="sma-logo" style="background: {{ $color }}">@if ($icon)<i class="{{ $icon }}"></i>@else 𝕏 @endif</span>
                        <div class="sma-who">
                            <h3 title="{{ $account->account_name }}">{{ $account->account_name }}</h3>
                            <p title="{{ $account->external_account_id }}">{{ $label }} · {{ $account->username ? '@'.ltrim($account->username, '@') : $account->external_account_id }}</p>
                        </div>
                        <span class="sma-badge sma-badge--{{ $row['health'][0] }}">{{ $row['health'][1] }}</span>
                    </header>

                    <div class="sma-metrics">
                        <div><span>Followers</span><b>@include('social-media._value', ['value' => optional($row['followers'])->metric_value, 'availability' => optional($row['followers'])->availability ?? 'not_available'])</b></div>
                        <div><span>Reach</span><b>@include('social-media._value', ['value' => optional($row['reach'])->metric_value, 'availability' => optional($row['reach'])->availability ?? 'not_available'])</b></div>
                    </div>

                    <dl class="sma-facts">
                        <div><dt>Executive</dt><dd>{{ $account->user->name ?? 'Unassigned' }}</dd></div>
                        <div><dt>Token</dt><dd>{{ ucfirst($row['token']) }}</dd></div>
                        <div><dt>Last sync</dt><dd>{{ optional($account->last_synced_at)->diffForHumans() ?? 'Never' }}@if ($account->last_sync_status) · {{ str_replace('_', ' ', $account->last_sync_status) }}@endif</dd></div>
                        <div><dt>Auto sync</dt><dd>{{ $row['tracked'] ? ($account->sync_enabled ? 'On' : 'Off') : 'Publishing only' }}</dd></div>
                    </dl>

                    @if ($account->last_sync_error)
                        <p class="sma-error" title="{{ $account->last_sync_error }}">{{ $account->last_sync_error }}</p>
                    @endif

                    <footer class="sma-actions">
                        @if ($row['tracked'])
                            @can('social_media.sync')
                                <form method="post" action="{{ route('social-media.accounts.sync', $account) }}" data-sma-sync>
                                    @csrf
                                    <button class="sma-btn sma-btn--primary" type="submit"><i class="ri-refresh-line"></i> Sync</button>
                                </form>
                            @endcan
                            @can('social_media.manage')
                                <button type="button" class="sma-btn" data-bs-toggle="modal" data-bs-target="#smaEdit{{ $account->id }}"><i class="ri-pencil-line"></i> Edit</button>
                            @endcan
                        @else
                            <a class="sma-btn" href="{{ route('social-media.studio') }}">Manage in Studio</a>
                        @endif
                        <span class="sma-spacer"></span>
                        @if ($account->profile_url && \Illuminate\Support\Str::startsWith($account->profile_url, ['http://', 'https://']))
                            <a class="sma-btn sma-btn--icon" href="{{ $account->profile_url }}" target="_blank" rel="noopener noreferrer" title="Open profile" aria-label="Open profile"><i class="ri-external-link-line"></i></a>
                        @endif
                        @can('social_media.manage')
                            <form method="post" action="{{ route('social-media.accounts.destroy', $account) }}" onsubmit="return confirm('Remove this account and its stored history?')">
                                @csrf @method('delete')
                                <button class="sma-btn sma-btn--icon sma-btn--danger" type="submit" title="Remove" aria-label="Remove {{ $account->account_name }}"><i class="ri-delete-bin-line"></i></button>
                            </form>
                        @endcan
                    </footer>
                </article>
            @endforeach
        </div>
        <div class="sma-empty" id="smaNoMatch" hidden>No accounts match these filters.</div>
    @else
        <div class="sma-empty">
            <i class="ri-plug-line"></i>
            <h3>No accounts connected yet</h3>
            @can('social_media.connect')
                <p>Connect your first profile to start tracking it.</p>
                <button type="button" class="sma-btn sma-btn--primary" data-bs-toggle="modal" data-bs-target="#smaConnect">Connect account</button>
            @endcan
        </div>
    @endif

    <details class="sma-panel">
        <summary><i class="ri-bar-chart-2-line"></i> Metric availability <span>What each network can report</span></summary>
        <div class="table-responsive">
            <table class="sma-matrix">
                <thead><tr><th>Metric</th>@foreach ($platforms as $platform)<th>{{ $look($platform)[0] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach (array_keys($catalog['facebook'] ?? []) as $metric)
                        <tr>
                            <td>{{ ucfirst(str_replace('_', ' ', $metric)) }}</td>
                            @foreach ($platforms as $platform)
                                <td>
                                    @if (($catalog[$platform][$metric] ?? 'not_available') === 'available')
                                        <span class="sma-yes" title="Available"><i class="ri-check-line"></i><span class="visually-hidden">Available</span></span>
                                    @else
                                        <span class="sma-no" title="Not available">–<span class="visually-hidden">Not available</span></span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>

    {{-- Modals sit outside the cards so the card hover transform cannot trap them. --}}
    @can('social_media.connect')
        @php $old = $reopen === 'connect'; @endphp
        <div class="modal fade sma-modal" id="smaConnect" tabindex="-1" aria-labelledby="smaConnectTitle" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <form method="post" action="{{ route('social-media.accounts.store') }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="_form" value="connect">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="smaConnectTitle">Connect an account</h5>
                            <p>Paste a token from the platform’s official OAuth flow. It is encrypted and never shown again.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="sma-picker">
                            @foreach ($platforms as $platform)
                                @php [$label, $icon, $color] = $look($platform); @endphp
                                <label>
                                    <input type="radio" name="platform" value="{{ $platform }}" required @checked($old ? old('platform') === $platform : $loop->first)>
                                    <span><span class="sma-logo sma-logo--sm" style="background: {{ $color }}">@if ($icon)<i class="{{ $icon }}"></i>@else 𝕏 @endif</span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Account / page ID</label><input name="external_account_id" class="form-control" required value="{{ $old ? old('external_account_id') : '' }}"></div>
                            <div class="col-md-6"><label class="form-label">Name</label><input name="account_name" class="form-control" required value="{{ $old ? old('account_name') : '' }}"></div>
                            <div class="col-md-6"><label class="form-label">Username</label><input name="username" class="form-control" value="{{ $old ? old('username') : '' }}"></div>
                            <div class="col-md-6"><label class="form-label">Profile URL</label><input name="profile_url" type="url" class="form-control" value="{{ $old ? old('profile_url') : '' }}"></div>
                            <div class="col-md-6"><label class="form-label">Access token</label><input name="access_token" type="password" class="form-control" required autocomplete="new-password"></div>
                            <div class="col-md-6"><label class="form-label">Refresh token</label><input name="refresh_token" type="password" class="form-control" autocomplete="new-password"></div>
                            <div class="col-md-6"><label class="form-label">Token expiry</label><input name="token_expires_at" type="datetime-local" class="form-control" value="{{ $old ? old('token_expires_at') : '' }}"></div>
                            <div class="col-md-6">
                                <label class="form-label">Executive</label>
                                <select name="user_id" class="form-select">
                                    <option value="">Unassigned</option>
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}" @selected($old && (string) old('user_id') === (string) $user->id)>{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <input type="hidden" name="sync_enabled" value="0">
                        <label class="form-check form-switch me-auto mb-0"><input class="form-check-input" type="checkbox" name="sync_enabled" value="1" @checked($old ? old('sync_enabled') === '1' : true)> Sync automatically</label>
                        <button type="button" class="sma-btn" data-bs-dismiss="modal">Cancel</button>
                        <button class="sma-btn sma-btn--primary" type="submit">Connect</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    @can('social_media.manage')
        @foreach ($rows->where('tracked', true) as $row)
            @php
                $account = $row['account'];
                $old = $reopen === 'edit-'.$account->id;
            @endphp
            <div class="modal fade sma-modal" id="smaEdit{{ $account->id }}" tabindex="-1" aria-labelledby="smaEditTitle{{ $account->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="post" action="{{ route('social-media.accounts.update', $account) }}" class="modal-content">
                        @csrf @method('put')
                        <input type="hidden" name="_form" value="edit-{{ $account->id }}">
                        <input type="hidden" name="platform" value="{{ $account->platform }}">
                        <input type="hidden" name="external_account_id" value="{{ $account->external_account_id }}">
                        <input type="hidden" name="username" value="{{ $account->username }}">
                        <input type="hidden" name="user_id" value="{{ $account->user_id }}">
                        <input type="hidden" name="token_expires_at" value="{{ optional($account->token_expires_at)->format('Y-m-d\TH:i') }}">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title" id="smaEditTitle{{ $account->id }}">Edit {{ $account->account_name }}</h5>
                                <p>Leave the token fields empty to keep the current tokens.</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3"><label class="form-label">Name</label><input name="account_name" class="form-control" required value="{{ $old ? old('account_name') : $account->account_name }}"></div>
                            <div class="mb-3"><label class="form-label">Profile URL</label><input name="profile_url" type="url" class="form-control" value="{{ $old ? old('profile_url') : $account->profile_url }}"></div>
                            <div class="mb-3"><label class="form-label">New access token</label><input name="access_token" type="password" class="form-control" autocomplete="new-password"></div>
                            <div class="mb-0"><label class="form-label">New refresh token</label><input name="refresh_token" type="password" class="form-control" autocomplete="new-password"></div>
                        </div>
                        <div class="modal-footer">
                            <input type="hidden" name="sync_enabled" value="0">
                            <label class="form-check form-switch me-auto mb-0"><input class="form-check-input" type="checkbox" name="sync_enabled" value="1" @checked($old ? old('sync_enabled') === '1' : $account->sync_enabled)> Sync automatically</label>
                            <button type="button" class="sma-btn" data-bs-dismiss="modal">Cancel</button>
                            <button class="sma-btn sma-btn--primary" type="submit">Save</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endcan
</div>

<script>
(function () {
    var root = document.getElementById('sma');
    var search = document.getElementById('smaSearch');
    var only = document.getElementById('smaAttention');
    var chips = document.getElementById('smaPlatforms');
    var platform = '';

    function filter() {
        var term = search.value.trim().toLowerCase();
        var shown = 0;
        root.querySelectorAll('.sma-card').forEach(function (card) {
            var match = (!platform || card.dataset.platform === platform)
                && (!only.checked || card.dataset.attention === '1')
                && (!term || card.dataset.search.indexOf(term) !== -1);
            card.hidden = !match;
            if (match) shown++;
        });
        document.getElementById('smaNoMatch').hidden = shown > 0;
    }

    if (search) {
        search.addEventListener('input', filter);
        only.addEventListener('change', filter);
        chips.addEventListener('click', function (e) {
            var chip = e.target.closest('.sma-chip');
            if (!chip) return;
            platform = chip.dataset.platform;
            chips.querySelectorAll('.sma-chip').forEach(function (c) { c.classList.toggle('is-on', c === chip); });
            filter();
        });
    }

    root.querySelectorAll('[data-sma-sync]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var button = form.querySelector('button');
            button.disabled = true;
            button.classList.add('is-busy');
        });
    });

    var reopen = @json($reopen);
    if (reopen) {
        window.addEventListener('load', function () {
            var el = document.getElementById(reopen === 'connect' ? 'smaConnect' : 'smaEdit' + reopen.replace('edit-', ''));
            if (el && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(el).show();
        });
    }
})();
</script>
@endsection
