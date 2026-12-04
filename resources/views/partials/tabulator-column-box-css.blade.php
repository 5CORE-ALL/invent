{{-- Columns box styles (same look as /amazon-tabulator-view). Menu element id must be #column-dropdown-menu. --}}
<style>
    #column-dropdown-menu.show {
        position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important;
        inset: 0 0 auto 0 !important; transform: none !important;
        width: 100vw !important; min-width: 100vw !important; max-width: 100vw !important; max-height: 85vh !important;
        margin: 0 !important; border-radius: 0 0 8px 8px; z-index: 2000; overflow-y: auto !important; overflow-x: hidden;
        padding: 0.6rem 1rem 0.75rem; box-shadow: 0 6px 24px rgba(0, 0, 0, 0.25);
    }
    #column-dropdown-menu > li.col-vis-full { list-style: none; }
    #column-dropdown-menu .col-vis-groups {
        display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px;
        list-style: none; margin: 0; padding: 0;
    }
    #column-dropdown-menu .col-vis-group {
        background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 6px; padding: 6px;
        min-height: 120px; display: flex; flex-direction: column;
    }
    #column-dropdown-menu .col-vis-toolbar { display: flex; gap: 6px; align-items: center; margin-bottom: 8px; flex-wrap: wrap; }
    #column-dropdown-menu .col-vis-toolbar .col-vis-search { flex: 1 1 200px; width: auto; }
    #column-dropdown-menu .col-vis-toolbar .col-vis-newname { flex: 0 1 170px; width: auto; }
    #column-dropdown-menu .col-vis-group-custom { background: #f3f0ff; border-color: #d9d0f5; }
    #column-dropdown-menu .col-vis-group-tools { display: flex; gap: 4px; margin-bottom: 6px; }
    #column-dropdown-menu .col-vis-group-tools .col-vis-group-search { flex: 1 1 auto; min-width: 0; width: auto; font-size: 0.72rem; }
    #column-dropdown-menu .col-vis-group-tools .btn { padding: 0 6px; line-height: 1.6; font-size: 0.7rem; }
    #column-dropdown-menu .col-vis-group-results { border: 1px solid #d9d0f5; border-radius: 4px; background: #fff; margin-bottom: 6px; max-height: 150px; overflow-y: auto; }
    #column-dropdown-menu .col-vis-result { display: flex; align-items: center; gap: 6px; width: 100%; margin: 0; padding: 3px 6px; font-size: 0.78rem; cursor: pointer; }
    #column-dropdown-menu .col-vis-result span { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #column-dropdown-menu .col-vis-result input { margin: 0; flex-shrink: 0; }
    #column-dropdown-menu .col-vis-result-foot { position: sticky; bottom: 0; display: flex; justify-content: space-between; align-items: center; gap: 6px; padding: 4px 6px; background: #f8f9fa; border-top: 1px solid #e9ecef; }
    #column-dropdown-menu .col-vis-result-all { display: flex; align-items: center; gap: 4px; margin: 0; font-size: 0.75rem; cursor: pointer; }
    #column-dropdown-menu .col-vis-result-foot .btn { padding: 0 8px; font-size: 0.72rem; }
    #column-dropdown-menu .col-vis-result:hover { background: #eef5ff; }
    #column-dropdown-menu .col-vis-result small { color: #868e96; white-space: nowrap; }
    #column-dropdown-menu .col-vis-noresult { padding: 4px 6px; font-size: 0.75rem; color: #868e96; }
    #column-dropdown-menu .col-vis-group.col-vis-drop-over { border-color: #0d6efd; background: #eef5ff; box-shadow: inset 0 0 0 1px rgba(13, 110, 253, 0.25); }
    #column-dropdown-menu .col-vis-group-title {
        display: flex; align-items: center; gap: 6px; font-size: 0.72rem; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.04em; color: #495057; margin: 0 0 6px;
        padding: 2px 4px; border-bottom: 1px solid #dee2e6; user-select: none; cursor: pointer;
    }
    #column-dropdown-menu .col-vis-group-title input[type="checkbox"] { margin: 0; flex-shrink: 0; cursor: pointer; }
    #column-dropdown-menu .col-vis-group-list { flex: 1; min-height: 60px; max-height: 320px; overflow-y: auto; margin: 0; padding: 0; list-style: none; }
    #column-dropdown-menu .col-vis-item { list-style: none; margin: 0; padding: 0; border-radius: 4px; cursor: grab; display: flex; align-items: center; }
    #column-dropdown-menu .col-vis-item:active { cursor: grabbing; }
    #column-dropdown-menu .col-vis-item > label { flex: 1 1 auto; min-width: 0; }
    #column-dropdown-menu .col-vis-item.col-vis-selected { background: #dbe7ff; box-shadow: inset 0 0 0 1px #6ea8fe; }
    #column-dropdown-menu .col-vis-group.col-vis-active { box-shadow: 0 0 0 2px #6f42c1; }
    #column-dropdown-menu .col-vis-item.col-vis-drop-before { box-shadow: inset 0 2px 0 0 #0d6efd; }
    #column-dropdown-menu .col-vis-item.col-vis-drop-after { box-shadow: inset 0 -2px 0 0 #0d6efd; }
    #column-dropdown-menu .col-vis-hint { font-size: 0.72rem; margin: -2px 0 8px; }
    #column-dropdown-menu .col-vis-status { color: #198754; font-weight: 600; }
    #column-dropdown-menu .col-vis-item-x { flex: 0 0 auto; border: 0; background: none; color: #dc3545; font-size: 1rem; line-height: 1; padding: 0 6px; cursor: pointer; opacity: 0.55; }
    #column-dropdown-menu .col-vis-item-x:hover { opacity: 1; background: rgba(220, 53, 69, 0.1); border-radius: 3px; }
    #column-dropdown-menu .col-vis-item.col-vis-dragging { opacity: 0.55; }
    #column-dropdown-menu .col-vis-item > label {
        display: flex; align-items: center; gap: 6px; padding: 3px 5px; cursor: pointer; white-space: nowrap;
        overflow: hidden; text-overflow: ellipsis; margin: 0; font-size: 0.8rem; user-select: none;
    }
    #column-dropdown-menu .col-vis-item > label input[type="checkbox"] { margin: 0; flex-shrink: 0; width: 14px; height: 14px; }
    #column-dropdown-menu .col-vis-item > label:hover { background: rgba(0, 0, 0, 0.04); border-radius: 3px; }
    @media (max-width: 768px) {
        #column-dropdown-menu .col-vis-groups { grid-template-columns: repeat(2, minmax(140px, 1fr)); }
    }
</style>
