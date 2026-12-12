@props(['prefix' => 'ch', 'unavailable' => null, 'price' => 'S PRC'])

<button type="button" class="badge fs-6 p-2 border-0" id="{{ $prefix }}-manual-sprice-push-btn" data-no-dot="1"
    style="background-color:{{ $unavailable ? '#64748b' : '#d9480f' }};color:#fff;font-weight:700;cursor:{{ $unavailable ? 'not-allowed' : 'pointer' }};"
    @disabled($unavailable)
    title="{{ $unavailable ?: 'Push '.$price.' for selected SKUs, or all eligible SKUs in the current filtered view when none are selected. Confirmation required.' }}">
    <i class="fas fa-paper-plane" aria-hidden="true"></i> Push Prc
    <span class="bg-light text-dark rounded px-1 ms-1" id="{{ $prefix }}-manual-sprice-push-count" style="font-size:0.85em;">{{ $unavailable ? 'N/A' : 'All' }}</span>
</button>
@if (!$unavailable && $prefix === 'ch')
    <script src="{{ asset('js/analytics-price-push.js') }}?v={{ filemtime(public_path('js/analytics-price-push.js')) }}"></script>
@endif
