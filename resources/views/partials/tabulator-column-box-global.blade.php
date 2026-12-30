{{-- Global: the dynamic Columns box (same as /amazon-tabulator-view) on every page with a table.
     The scripts are written into the page (not <script src>): the CDN keeps old copies of /js files and ignores ?v=, the page HTML is never cached. --}}
@once
    @auth
        @php
            $tcbBoxJs = @file_get_contents(public_path('js/tabulator-column-box.js'));
            $tcbAutoJs = @file_get_contents(public_path('js/tabulator-column-box-auto.js'));
            $tcbCss = (string) @file_get_contents(resource_path('views/partials/tabulator-column-box-css.blade.php'));
            $tcbCss = preg_match('~<style>(.*)</style>~s', $tcbCss, $tcbMatch) ? str_replace(['#column-dropdown-menu.show', '#column-dropdown-menu'], ['#tcb-menu.tcb-open', '#tcb-menu'], $tcbMatch[1]) : '';
        @endphp
        @if($tcbBoxJs && $tcbAutoJs)
            <script data-tcb-auto>window.TCB_USER = @json((string) auth()->id()); window.TCB_CSS = @json($tcbCss);</script>
            <script data-tcb-auto>{!! $tcbBoxJs !!}</script>
            <script data-tcb-auto>{!! $tcbAutoJs !!}</script>
        @endif
    @endauth
@endonce
