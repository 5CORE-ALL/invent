@extends('layouts.vertical', ['title' => 'Social Studio'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/social-studio.css') }}?v={{ @filemtime(public_path('css/social-studio.css')) }}">
@endsection

@section('content')
<div class="ss" id="ss">

    {{-- hero --}}
    <div class="ss-hero">
        <div class="ss-hero-top">
            <h1 class="ss-title">Social Studio <span aria-hidden="true">&#10024;</span>
                <small>Plan it. Post it. Reply to the comments. All your socials, one tab.</small>
            </h1>
            <div class="ss-stats" id="ssStats"></div>
        </div>
        <nav class="ss-tabs" id="ssTabs">
            <button class="ss-tab is-active" data-tab="create"><i class="fa-solid fa-wand-magic-sparkles"></i> Create</button>
            <button class="ss-tab" data-tab="calendar"><i class="fa-regular fa-calendar-days"></i> Calendar</button>
            <button class="ss-tab" data-tab="posts"><i class="fa-solid fa-table-list"></i> Posts</button>
            <button class="ss-tab" data-tab="inbox"><i class="fa-regular fa-comments"></i> Inbox <span class="ss-dot" id="ssInboxDot" hidden></span></button>
            <button class="ss-tab" data-tab="connect"><i class="fa-solid fa-plug-circle-bolt"></i> Connect</button>
            <a class="ss-tab" href="{{ route('social-media.analytics') }}"><i class="fa-solid fa-chart-line"></i> Analytics</a>
        </nav>
    </div>

    {{-- CREATE --}}
    <section class="ss-panel is-active" data-panel="create">
        <div class="ss-grid">
            <div>
                <div class="ss-card">
                    <h3 class="ss-h">1 &middot; Where to? <span class="ss-sub" id="ssSelCount"></span></h3>
                    <div class="ss-accts" id="ssAccts"></div>
                </div>

                <div class="ss-card">
                    <h3 class="ss-h">2 &middot; Say something</h3>
                    <textarea id="ssCaption" class="ss-textarea" placeholder="What's the vibe today?"></textarea>
                    <div class="ss-emojis" id="ssEmojis"></div>
                    <div class="ss-limits" id="ssLimits"></div>
                    <div class="ss-field">
                        <label class="ss-label" for="ssLink">Link (optional)</label>
                        <input id="ssLink" class="ss-input" type="url" placeholder="https://">
                    </div>
                    <label class="ss-switch" style="margin-top:14px"><input type="checkbox" id="ssCustom"> Customize the text per network</label>
                    <div id="ssOverrides"></div>
                </div>

                <div class="ss-card">
                    <h3 class="ss-h">3 &middot; Photos &amp; videos <span class="ss-sub">first one is the cover</span></h3>
                    <div class="ss-drop" id="ssDrop">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        Drop files here or click to browse
                        <div style="font-size:11px;font-weight:600;margin-top:4px">JPG &middot; PNG &middot; GIF &middot; WEBP &middot; MP4 &middot; MOV</div>
                    </div>
                    <input type="file" id="ssFile" multiple hidden accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/quicktime">
                    <div class="ss-media" id="ssMedia"></div>
                </div>

                <div class="ss-card">
                    <h3 class="ss-h">4 &middot; When?</h3>
                    <div class="ss-seg" id="ssMode">
                        <button type="button" data-mode="now" class="is-on">Post now</button>
                        <button type="button" data-mode="schedule">Schedule</button>
                        <button type="button" data-mode="draft">Save draft</button>
                    </div>
                    <div id="ssWhen" hidden style="margin-top:14px">
                        <input id="ssWhenInput" class="ss-input" type="datetime-local" style="max-width:260px">
                        <span class="ss-muted" id="ssWhenTz" style="font-size:12px;margin-left:8px"></span>
                        <div class="ss-quick" id="ssQuick"></div>
                    </div>
                    <div class="ss-row" style="margin-top:22px">
                        <button type="button" class="ss-btn ss-btn--primary" id="ssSubmit">Post now</button>
                        <button type="button" class="ss-btn" id="ssReset">Clear</button>
                        <span class="ss-muted" id="ssEditing" style="font-weight:700"></span>
                    </div>
                    <div class="ss-note" id="ssNoRights" hidden>You can look around, but posting needs publisher access. Ask a manager to add your email to SOCIAL_MEDIA_PUBLISHER_EMAILS.</div>
                </div>
            </div>

            <div>
                <div class="ss-card" style="position:sticky;top:90px">
                    <h3 class="ss-h">Live preview</h3>
                    <div class="ss-pv-tabs" id="ssPvTabs"></div>
                    <div id="ssPv"></div>
                    <div id="ssPvNote"></div>
                </div>
            </div>
        </div>
    </section>

    {{-- CALENDAR --}}
    <section class="ss-panel" data-panel="calendar">
        <div class="ss-card">
            <div class="ss-cal-head">
                <button class="ss-btn ss-btn--icon" id="ssCalPrev" title="Previous month"><i class="fa-solid fa-chevron-left"></i></button>
                <h3 id="ssCalTitle"></h3>
                <button class="ss-btn ss-btn--icon" id="ssCalNext" title="Next month"><i class="fa-solid fa-chevron-right"></i></button>
                <button class="ss-btn ss-btn--sm" id="ssCalToday">Today</button>
                <span class="ss-spacer"></span>
                <span class="ss-muted" style="font-size:12px;font-weight:700">Drag a post onto another day to reschedule it</span>
                <button class="ss-btn ss-btn--primary ss-btn--sm" id="ssCalNew"><i class="fa-solid fa-plus"></i> New post</button>
            </div>
            <div class="ss-cal" id="ssCal"></div>
        </div>
        <div class="ss-card">
            <h3 class="ss-h">Drafts <span class="ss-sub">drag one onto a day to schedule it</span></h3>
            <div class="ss-drafts" id="ssDrafts"></div>
        </div>
    </section>

    {{-- POSTS --}}
    <section class="ss-panel" data-panel="posts">
        <div class="ss-card">
            <div class="ss-filters" id="ssPostFilters">
                <button class="ss-pill is-on" data-status="">All</button>
                <button class="ss-pill" data-status="scheduled">Scheduled</button>
                <button class="ss-pill" data-status="published">Published</button>
                <button class="ss-pill" data-status="draft">Drafts</button>
                <button class="ss-pill" data-status="failed">Needs attention</button>
                <span class="ss-spacer"></span>
                <input class="ss-input" id="ssPostSearch" placeholder="Search posts..." style="max-width:240px">
            </div>
            <div id="ssPostsTable"></div>
        </div>
    </section>

    {{-- INBOX --}}
    <section class="ss-panel" data-panel="inbox">
        <div class="ss-card">
            <div class="ss-filters">
                <span id="ssInboxPills" class="ss-row"></span>
                <span class="ss-spacer"></span>
                <select class="ss-select" id="ssInboxPlatform" style="max-width:170px"></select>
                <select class="ss-select" id="ssInboxAccount" style="max-width:200px"></select>
                <input class="ss-input" id="ssInboxSearch" placeholder="Search comments..." style="max-width:210px">
                <button class="ss-btn ss-btn--sm" id="ssInboxSync"><i class="fa-solid fa-rotate"></i> Refresh from networks</button>
            </div>
            <div class="ss-inbox">
                <div id="ssInboxTable"></div>
                <div class="ss-thread" id="ssThread"></div>
            </div>
        </div>
    </section>

    {{-- CONNECT --}}
    <section class="ss-panel" data-panel="connect">
        <div class="ss-card">
            <h3 class="ss-h">Connect a network <span class="ss-sub">one click for the big ones, paste a key for the rest</span></h3>
            <div id="ssConnectNotice"></div>
            <div class="ss-plats" id="ssPlats"></div>
        </div>
        <div class="ss-card">
            <h3 class="ss-h">Connected accounts <span class="ss-sub" id="ssAccCount"></span></h3>
            <div id="ssAccounts"></div>
        </div>
    </section>
</div>

<div class="ss-toasts" id="ssToasts"></div>
<div class="ss-modal-bg" id="ssModal"><div class="ss-modal" id="ssModalBody"></div></div>

<script>window.SS = @json($boot);</script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script src="{{ asset('js/social-studio.js') }}?v={{ @filemtime(public_path('js/social-studio.js')) }}"></script>
@endsection
