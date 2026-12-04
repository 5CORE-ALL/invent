{{-- Columns box for the page's main Tabulator table (same box as /amazon-tabulator-view). Include once, inside @section('content').
     The scripts are written into the page (not <script src>): the CDN keeps old copies of /js files and ignores ?v=, the page HTML is never cached. --}}
@include('partials.tabulator-column-box-css')
<script>window.TCB_USER = @json((string) (auth()->id() ?? 'guest'));</script>
<script>{!! file_get_contents(public_path('js/tabulator-column-box.js')) !!}</script>
<script>{!! file_get_contents(public_path('js/tabulator-column-box-auto.js')) !!}</script>
