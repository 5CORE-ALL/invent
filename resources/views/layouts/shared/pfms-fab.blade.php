{{--
    Floating "PFMS" icon, shown on every page for logged-in users (placed by the shared .fab-dock).

    Opens a small box with the user's Task Summary link: President and Software 5 get the whole team,
    everyone else gets their own summary (see App\Support\TaskSummaryAccess).

    Include this AFTER the Rule Book partial: the dock runs right-to-left, so the last button is left-most.
    Hide on a page with: @extends('layouts.vertical', [..., 'hidePfmsFab' => true])
--}}
@auth
@unless($hidePfmsFab ?? false)
@php $pfmsFullSummary = \App\Support\TaskSummaryAccess::allows(); @endphp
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
<button type="button" id="pfmsFab" title="PFMS" aria-label="Open PFMS">
    <i class="ri-bar-chart-grouped-line"></i>
    <span class="pfms-fab-text">PFMS</span>
</button>
@endpush

<div class="modal fade" id="pfmsModal" tabindex="-1" aria-hidden="true" aria-labelledby="pfmsTitle">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="pfmsTitle">PFMS</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="list-group">
                    <a class="list-group-item list-group-item-action d-flex align-items-center gap-2"
                       href="{{ \App\Support\TaskSummaryAccess::urlFor(auth()->user()) }}" target="_blank" rel="noopener">
                        <i class="ri-file-list-3-line fs-4"></i>
                        <span class="fw-semibold">{{ $pfmsFullSummary ? 'Task Summary' : 'My Task Summary' }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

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

            fab.addEventListener('click', function () {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('pfmsModal')).show();
            });
        }
    })();
</script>
@endunless
@endauth
