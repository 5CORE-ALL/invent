{{-- Global: every Tabulator table shows its left/right scrollbar above the header.
     Inlined because the CDN cache ignores ?v= and would keep serving an old copy of the file. --}}
@php($tabTopScrollJs = @file_get_contents(public_path('js/tabulator-top-scroll.js')))
@if($tabTopScrollJs)
    <script>{!! $tabTopScrollJs !!}</script>
@endif
