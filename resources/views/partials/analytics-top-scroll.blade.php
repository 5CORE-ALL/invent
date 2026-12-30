@if(!empty($analyticsTopScroll))
    <script src="{{ asset('js/tabulator-top-scroll.js') }}?v={{ @filemtime(public_path('js/tabulator-top-scroll.js')) }}"></script>
@endif
