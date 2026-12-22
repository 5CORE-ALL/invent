{{--
    Floating "PFMS" icon, shown on every page for logged-in users (placed by the shared .fab-dock).

    Opens the logged-in user's own Performance Report (the same pop-up as the Summ column on
    /tasks/summary), with a button to their Task Summary.

    The report partials are @once, so pages that already include them keep a single copy.
    Include this AFTER the Rule Book partial: the dock runs right-to-left, so the last button is left-most.
    Hide on a page with: @extends('layouts.vertical', [..., 'hidePfmsFab' => true])
--}}
@auth
@unless($hidePfmsFab ?? false)
<style>
    #pfmsFab {
        /* placed by the shared .fab-dock (layouts/shared/fab-dock.blade.php), not positioned here */
        position: relative; flex: 0 0 auto; width: 56px; height: 56px; border-radius: 20px; border: 0; padding: 0;
        background: linear-gradient(135deg, #16a34a 0%, #065f46 100%); color: #fff;
        display: flex; flex-direction: column; align-items: center; justify-content: center; line-height: 1;
        box-shadow: 0 8px 22px rgba(22, 163, 74, .45), inset 0 1px 0 rgba(255,255,255,.35);
        cursor: pointer; transition: transform .18s ease, box-shadow .18s ease, border-radius .18s ease;
    }
    #pfmsFab:hover { transform: translateY(-4px) rotate(-4deg) scale(1.05); border-radius: 50%; box-shadow: 0 14px 28px rgba(6, 95, 70, .5); }
    #pfmsFab i { font-size: 21px; }
    #pfmsFab .pfms-fab-text { font-size: 8px; font-weight: 900; letter-spacing: .08em; margin-top: 2px; }
    @media (max-width: 991.98px) { #pfmsFab { width: 50px; height: 50px; border-radius: 18px; } }
    @media print { #pfmsFab { display: none !important; } }
</style>

@push('fab-dock')
<button type="button" id="pfmsFab" title="My Performance Report" aria-label="Open my Performance Report">
    <i class="ri-bar-chart-grouped-line"></i>
    <span class="pfms-fab-text">PFMS</span>
</button>
@endpush

@include('partials.user-dashboard')
@include('partials.dar-user-detail')

<script>
    @include('partials.user-dashboard-script')
</script>
<script>
    // The button is rendered by the shared .fab-dock, which comes AFTER this script in the page, so wait for it.
    (function () {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
        else init();

        function init() {
            var fab = document.getElementById('pfmsFab');
            if (!fab) return;
            // never inside an embedded iframe
            if (window.self !== window.top) { fab.remove(); return; }

            var userId = @json((int) auth()->id());
            var userName = @json((string) auth()->user()->name);
            var link = document.getElementById('ts-udash-summary-link');
            var modal = document.getElementById('taskSummaryUserDashboardModal');
            var loadingCharts = false;

            function openReport() {
                loadingCharts = false;
                if (link) link.classList.remove('d-none');
                window.taskSummaryUserDashboard.open(userId, userName);
            }

            if (modal && link) modal.addEventListener('hidden.bs.modal', function () { link.classList.add('d-none'); });

            fab.addEventListener('click', function () {
                // Most pages don't load the chart library; fetch it on first use.
                if (typeof ApexCharts !== 'undefined') { openReport(); return; }
                if (loadingCharts) return;
                loadingCharts = true;
                var script = document.createElement('script');
                script.src = 'https://cdn.jsdelivr.net/npm/apexcharts@3.54.1/dist/apexcharts.min.js';
                script.onload = script.onerror = openReport; // without it the report shows "Charts unavailable"
                document.head.appendChild(script);
            });
        }
    })();
</script>
@endunless
@endauth
