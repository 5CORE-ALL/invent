{{-- Columns box for the page's main Tabulator table (same box as /amazon-tabulator-view).
     The layout now adds this box to every page; pages that include this partial keep the earlier behaviour
     (the whole shown / hidden list is saved, and the button keeps id="columnVisibilityDropdown"). --}}
@include('partials.tabulator-column-box-css')
<script>window.TCB_ESTABLISHED = true;</script>
@include('partials.tabulator-column-box-global')
