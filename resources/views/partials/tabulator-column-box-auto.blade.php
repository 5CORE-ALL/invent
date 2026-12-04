{{-- Columns box for the page's main Tabulator table (same box as /amazon-tabulator-view). Include once, inside @section('content'). --}}
@include('partials.tabulator-column-box-css')
<script>window.TCB_USER = @json((string) (auth()->id() ?? 'guest'));</script>
<script src="{{ asset('js/tabulator-column-box.js') }}?v={{ @filemtime(public_path('js/tabulator-column-box.js')) }}"></script>
<script src="{{ asset('js/tabulator-column-box-auto.js') }}?v={{ @filemtime(public_path('js/tabulator-column-box-auto.js')) }}"></script>
