<!DOCTYPE html>
<html lang="en" data-layout="topnav" data-menu-color="{{ $menuColor ?? 'light' }}"
    data-topbar-color="{{ $topbarColor ?? 'light' }}">

<head>
    @include('layouts.shared/title-meta', [
        'title' => $title,
        'favicon' => $favicon ?? null,
        'faviconType' => $faviconType ?? null,
    ])
    @yield('css')
    @include('layouts.shared/head-css', ['mode' => $mode ?? '', 'demo' => $demo ?? ''])
</head>

<body>
    <!-- Begin page -->
    <div class="wrapper">

        @include('layouts.shared/topbar')
        @include('layouts.shared/horizontal-nav')

        <div class="content-page">
            <div class="content">

                <!-- Start Content-->
                <div class="container-fluid">
                    @yield('content')
                </div>
                <!-- container -->

            </div>
            <!-- content -->

            @include('layouts.shared/footer')
        </div>

    </div>
    <!-- END wrapper -->

    @yield('modal')

    @include('layouts.shared/right-sidebar')

    @include('layouts.shared/footer-scripts')

    {{-- Shared SP (Standard Price) box for all LMP competitor modals --}}
    <script src="{{ asset('js/lmp-modal-sp.js') }}"></script>
    {{-- Global: enlarge product thumbnails on hover --}}
    <script src="{{ asset('js/image-hover-preview.js') }}?v=20261124f"></script>

    @vite(['resources/js/layout.js', 'resources/js/main.js'])

    {{-- Shared DAR quick-entry modal (opened from the topbar DAR button). --}}
    @include('layouts.shared.dar-modal')
    @auth
        @include('layouts.shared.my-review-modal')
    @endauth

    {{-- Shared "Add Scope of Improvement" modal (opened from the topbar
         Ideas / Activity buttons on every page). --}}
    @include('layouts.shared.scope-of-improvement-modal')
    @include('layouts.shared.announcement-board-modal')
    @include('layouts.shared.rr-topbar-modal')

    {{-- Floating "Request a meeting" icon (every page; opt out with 'hideMeetingFab' => true) --}}
    @include('layouts.shared.meeting-request-fab')

    {{-- Floating "KPI" icon (every page; opt out with 'hideKpiFab' => true) --}}
    @include('layouts.shared.kpi-fab')

    {{-- Floating "Salary" icon (every page; opt out with 'hideSalaryFab' => true) --}}
    @include('layouts.shared.salary-fab')

    {{-- Floating "Penalty" icon (every page; opt out with 'hidePenaltyFab' => true) --}}
    @include('layouts.shared.penalty-fab')

    {{-- Floating "Rule Book" icon (every page; opt out with 'hideRuleBookFab' => true) --}}
    @include('layouts.shared.rule-book-fab')

    {{-- Floating "PFMS" icon: the user's Task Summary link; left of Rules (every page; opt out with 'hidePfmsFab' => true) --}}
    @include('layouts.shared.pfms-fab')

    {{-- Shared dock that lays the four floating buttons above out in a wrapping row (must come after them) --}}
    @include('layouts.shared.fab-dock')

    @yield('script-after-vite')

    @include('components.ai-chat-widget')
    @include('partials.clear-browser-cache-on-login')
    @include('partials.user-incentives')
    @include('partials.overdue-nudge-modal')
    @include('partials.dar-logout-nudge-modal')
    @include('partials.tat-nudge-modal')
    @include('partials.follow-up-nudge-modal')
    @include('partials.department-feedback-modal')
    @auth
        @include('partials.dynamic-message-modal')
        @if(!empty($agent_update_available))
            @include('partials.attendance-agent-update-modal')
        @endif
    @endauth
    @include('partials.tabulator-column-box-global')
</body>

</html>
