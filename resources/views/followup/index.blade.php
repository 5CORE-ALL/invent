@extends('layouts.vertical', ['title' => 'Followup', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #followupTable .tabulator-header .tabulator-col {
            background: #f1f5f9;
            font-weight: 700;
        }
        #followupTable .tabulator-cell { vertical-align: middle; }
        .fu-avatar {
            width: 34px; height: 34px; border-radius: 50%; object-fit: cover;
            background: #e2e8f0; display: inline-block; vertical-align: middle;
        }
        .fu-avatar-fallback {
            width: 34px; height: 34px; border-radius: 50%;
            background: #4f46e5; color: #fff; font-weight: 700; font-size: 13px;
            display: inline-flex; align-items: center; justify-content: center;
        }
        #followupTable .tabulator-row.fu-row-minimized { opacity: .55; background: #f8fafc; }
        #followupTable .tabulator-cell:has(.fu-remarks) { white-space: nowrap; }
        .fu-remarks { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #0f172a; }
        .fu-remarks-empty { color: #94a3b8; font-style: italic; }
        .fu-pen-btn {
            border: 0; background: transparent; color: #4f46e5; font-size: 1.1rem;
            padding: .15rem .45rem; border-radius: 6px; cursor: pointer;
        }
        .fu-pen-btn:hover { background: #eef2ff; }
        /* CL columns: red glyph when that list is empty, green when it has data (same as Task Summary). */
        .task-checklist-glyph { font-size: 22px; line-height: 1; display: inline-block; vertical-align: middle; pointer-events: none; }
        .task-checklist-glyph.is-no-data { color: #dc2626; }
        .task-checklist-glyph.is-has-data { color: #16a34a; }
        .fu-min-btn {
            border: 0; background: transparent; padding: 0 .6rem; line-height: 1.4;
            font-size: 1.4rem; font-weight: 700; color: #334155; border-radius: 6px; cursor: pointer;
        }
        .fu-min-btn:hover { background: rgba(15, 23, 42, .08); }
        .fu-min-tag { font-size: .65rem; display: block; color: #64748b; font-weight: 600; text-transform: capitalize; }
        #fuMinMenu {
            position: fixed; z-index: 2000; min-width: 170px; display: none;
            background: #fff; border: 1px solid #e2e8f0; border-radius: 10px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .18); padding: .3rem;
        }
        #fuMinMenu .fu-min-head { font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #64748b; padding: .3rem .6rem; }
        #fuMinMenu button {
            display: block; width: 100%; text-align: left; border: 0; background: transparent;
            padding: .35rem .6rem; border-radius: 6px; font-size: .85rem; color: #0f172a;
        }
        #fuMinMenu button:hover { background: #eef2ff; }
        #fuMinMenu button.is-current { font-weight: 700; color: #4338ca; }
        #fuMinMenu .fu-min-restore { color: #15803d; border-top: 1px solid #e2e8f0; margin-top: .2rem; border-radius: 0 0 6px 6px; }
        .task-magnify-icon {
            width: 22px; height: 22px; object-fit: contain;
            display: inline-block; vertical-align: middle; pointer-events: none;
        }
    </style>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between my-3">
            <h4 class="mb-0">Followup</h4>
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="fuShowMinimized" class="btn btn-sm btn-outline-secondary" disabled title="Show the rows you minimized">
                    <i class="ri-eye-line me-1"></i><span id="fuShowMinimizedLabel">Show minimized</span> <span id="fuMinimizedCount" class="badge bg-secondary">0</span>
                </button>
                <input type="search" id="followupSearch" class="form-control form-control-sm" style="max-width:260px" placeholder="Search username">
            </div>
        </div>
        <div class="card">
            <div class="card-body p-2">
                <div id="followupTable"></div>
            </div>
        </div>
    </div>

    <div id="fuMinMenu" role="menu" aria-label="Minimize for"></div>

    <div class="modal fade" id="fuRemarksModal" tabindex="-1" aria-labelledby="fuRemarksTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="fuRemarksTitle">Remarks &middot; <span id="fuRemarksName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <textarea id="fuRemarksInput" class="form-control" rows="4" maxlength="180" placeholder="Write a remark (max 180 characters)"></textarea>
                    <div class="d-flex justify-content-between mt-1">
                        <small id="fuRemarksError" class="text-danger d-none"></small>
                        <small id="fuRemarksCount" class="text-muted ms-auto">0 / 180</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="fuRemarksSave">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Same modals the Summ column opens on /tasks/summary --}}
    @include('partials.user-dashboard')
    @include('partials.dar-user-detail')
    @include('partials.cl-r-and-r')
    @include('partials.cl-mgr')
    @include('partials.cl-gen')
@endsection

@section('script-after-vite')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@3.54.1/dist/apexcharts.min.js"></script>
    <script>
        @include('partials.user-dashboard-script')
        @include('partials.checklists-script')

        // Keeps the glyph colours in step when a checklist is created or emptied in its modal
        // (the modals call this, same name as on /tasks/summary).
        window.taskSummaryMarkChecklist = function (kind, designation, hasData) {
            var tbl = window.followupTable;
            if (!tbl) { return; }
            designation = (designation || '').trim();
            var field = 'has_' + kind;
            tbl.getRows().forEach(function (row) {
                var d = row.getData();
                if (kind === 'clgen' || (d.designation || '').trim() === designation) {
                    var patch = {};
                    patch[field] = !!hasData;
                    row.update(patch);
                }
            });
        };

        (function () {
            var magnifyUrl = @json(asset('assets/images/task-magnify-icon.png'));

            var FREQS = @json($frequencies);
            var minimizeUrl = @json(route('followup.minimize'));
            var restoreUrl = @json(route('followup.restore'));
            var csrf = document.querySelector('meta[name="csrf-token"]').content;
            var showMinimized = false;
            var searchText = '';

            function isMinimized(d) {
                return !!d.minimized_until && new Date(d.minimized_until).getTime() > Date.now();
            }

            function post(url, body) {
                return fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(body)
                }).then(function (r) {
                    return r.json().then(function (j) {
                        if (!r.ok || j.success === false) { throw new Error(j.message || ('Request failed (HTTP ' + r.status + ')')); }
                        return j;
                    });
                });
            }

            // CL R&R / CL Mgr / CL Gen magnifier buttons: same markup, classes and data attributes as
            // /tasks/summary, so the checklist modals open from them unchanged.
            function checklistColumn(title, kind, hint) {
                var cls = { clrr: 'clrr', clmgr: 'clmgr', clgen: 'clgen' }[kind];
                return {
                    title: title.replace('&', '&amp;'), field: 'has_' + kind, width: 90, hozAlign: 'center', headerHozAlign: 'center', headerSort: false,
                    headerTooltip: hint,
                    formatter: function (cell) {
                        var d = cell.getData();
                        var has = !!cell.getValue();
                        var locked = !d.can_manage;
                        var noDesig = !d.designation;
                        var disabled = kind === 'clgen' ? (locked) : (noDesig || locked);
                        var t;
                        if (locked) {
                            t = 'Managers can only manage their tagged juniors or Executives.';
                        } else if (kind !== 'clgen' && noDesig) {
                            t = 'Set a designation on this user to view ' + title;
                        } else if (kind === 'clrr') {
                            t = has ? 'View CL R&R checklist & score for ' + d.designation : 'No CL R&R data for ' + d.designation;
                        } else if (kind === 'clmgr') {
                            t = has ? 'View Manager checklist & combined score for ' + d.username : 'No CL Mgr data for ' + d.designation;
                        } else {
                            t = has ? 'View General Checklist & score for ' + d.username : 'No CL Gen data yet';
                        }
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = cls + '-search-icon-btn task-summary-' + cls + '-btn';
                        btn.setAttribute('data-user-id', d.id);
                        btn.setAttribute('data-user-name', d.username);
                        if (kind !== 'clgen') { btn.setAttribute('data-designation', d.designation || ''); }
                        if (locked) { btn.setAttribute('data-perm-locked', '1'); }
                        if (disabled) { btn.disabled = true; }
                        btn.title = t;
                        btn.setAttribute('aria-label', 'Open ' + title + ' for ' + d.username);
                        btn.innerHTML = '<i class="ri-search-line task-checklist-glyph ' + (has ? 'is-has-data' : 'is-no-data') + '" aria-hidden="true"></i>';
                        return btn;
                    }
                };
            }

            function initials(name) {
                return String(name || '?').trim().split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0); }).join('').toUpperCase() || '?';
            }

            var table = new Tabulator('#followupTable', {
                ajaxURL: @json(route('followup.data')),
                ajaxResponse: function (url, params, response) { return response.data || []; },
                layout: 'fitColumns',
                height: 'calc(100vh - 260px)',
                placeholder: 'No users',
                rowFormatter: function (row) {
                    row.getElement().classList.toggle('fu-row-minimized', isMinimized(row.getData()));
                },
                columns: [
                    {
                        title: 'Avatar', field: 'avatar', width: 90, hozAlign: 'center', headerSort: false,
                        formatter: function (cell) {
                            var d = cell.getData();
                            var img = document.createElement('img');
                            img.className = 'fu-avatar';
                            img.alt = d.username;
                            img.src = cell.getValue();
                            img.onerror = function () {
                                var f = document.createElement('span');
                                f.className = 'fu-avatar-fallback';
                                f.textContent = initials(d.username);
                                img.replaceWith(f);
                            };
                            return img;
                        }
                    },
                    { title: 'Username', field: 'username', sorter: 'string' },
                    {
                        title: 'SUMM', field: 'id', width: 90, hozAlign: 'center', headerHozAlign: 'center', headerSort: false,
                        headerTooltip: 'Summary - open the team-member dashboard (own metrics + tagged juniors)',
                        formatter: function (cell) {
                            var d = cell.getData();
                            var btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'kpi-search-icon-btn';
                            btn.title = 'Open dashboard for ' + d.username + ' (own metrics + tagged juniors)';
                            btn.setAttribute('aria-label', 'Open dashboard for ' + d.username);
                            btn.innerHTML = '<img src="' + magnifyUrl + '" alt="" class="task-magnify-icon" aria-hidden="true">';
                            btn.addEventListener('click', function (e) {
                                e.preventDefault();
                                window.taskSummaryUserDashboard.open(parseInt(d.id, 10), d.username);
                            });
                            return btn;
                        }
                    },
                    checklistColumn('CL R&R', 'clrr', 'CL R&R - open the checklist for R&R (weighted checkpoints, tracks score)'),
                    checklistColumn('CL MGR', 'clmgr', 'CL Mgr - open the Manager checklist (leadership checkpoints, score includes juniors)'),
                    checklistColumn('CL GEN', 'clgen', 'CL Gen - open the General Checklist (team-wide list, tracks General score)'),
                    {
                        title: 'Remarks', field: 'remarks', minWidth: 220, widthGrow: 3, headerSort: false,
                        formatter: function (cell) {
                            var v = String(cell.getValue() || '');
                            var span = document.createElement('span');
                            span.className = v ? 'fu-remarks' : 'fu-remarks fu-remarks-empty';
                            span.textContent = v || 'No remarks';
                            span.title = v;
                            return span;
                        }
                    },
                    {
                        title: '', field: 'remarks_edit', width: 70, hozAlign: 'center', headerSort: false,
                        headerTooltip: 'Edit remarks',
                        titleFormatter: function () { return '<i class="ri-pencil-line" aria-hidden="true"></i>'; },
                        formatter: function (cell) {
                            var row = cell.getRow();
                            var btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'fu-pen-btn';
                            btn.title = 'Edit remarks for ' + row.getData().username;
                            btn.setAttribute('aria-label', 'Edit remarks for ' + row.getData().username);
                            btn.innerHTML = '<i class="ri-pencil-line" aria-hidden="true"></i>';
                            btn.addEventListener('click', function (e) {
                                e.stopPropagation();
                                openRemarks(row);
                            });
                            return btn;
                        }
                    },
                    {
                        title: '&ndash;', field: 'minimized_until', width: 100, hozAlign: 'center', headerHozAlign: 'center', headerSort: false,
                        headerTooltip: 'Minimize - hide this row for an hour, a day, a week and so on',
                        formatter: function (cell) {
                            var d = cell.getData();
                            var wrap = document.createElement('div');
                            var btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'fu-min-btn';
                            btn.innerHTML = '&ndash;';
                            btn.title = isMinimized(d) ? 'Minimized (' + (FREQS[d.minimized_frequency] || d.minimized_frequency) + ') - click to change' : 'Minimize ' + d.username;
                            btn.setAttribute('aria-label', 'Minimize ' + d.username);
                            btn.addEventListener('click', function (e) {
                                e.stopPropagation();
                                openMenu(btn, cell.getRow());
                            });
                            wrap.appendChild(btn);
                            if (isMinimized(d)) {
                                var tag = document.createElement('span');
                                tag.className = 'fu-min-tag';
                                tag.textContent = FREQS[d.minimized_frequency] || d.minimized_frequency;
                                wrap.appendChild(tag);
                            }
                            return wrap;
                        }
                    }
                ]
            });

            // ---- remarks modal (max 180 characters) ------------------------
            var remarksUrl = @json(route('followup.remarks'));
            var remarksModalEl = document.getElementById('fuRemarksModal');
            var remarksInput = document.getElementById('fuRemarksInput');
            var remarksCount = document.getElementById('fuRemarksCount');
            var remarksError = document.getElementById('fuRemarksError');
            var remarksSave = document.getElementById('fuRemarksSave');
            var remarksRow = null;

            function updateRemarksCount() {
                remarksCount.textContent = remarksInput.value.length + ' / 180';
            }
            remarksInput.addEventListener('input', updateRemarksCount);

            function openRemarks(row) {
                var d = row.getData();
                remarksRow = row;
                document.getElementById('fuRemarksName').textContent = d.username;
                remarksInput.value = d.remarks || '';
                remarksError.classList.add('d-none');
                updateRemarksCount();
                bootstrap.Modal.getOrCreateInstance(remarksModalEl).show();
            }

            remarksModalEl.addEventListener('shown.bs.modal', function () { remarksInput.focus(); });

            remarksSave.addEventListener('click', function () {
                if (!remarksRow) { return; }
                var row = remarksRow;
                remarksSave.disabled = true;
                remarksError.classList.add('d-none');
                post(remarksUrl, { member_id: row.getData().id, remarks: remarksInput.value.trim() })
                    .then(function (res) {
                        row.update({ remarks: res.remarks });
                        bootstrap.Modal.getOrCreateInstance(remarksModalEl).hide();
                    })
                    .catch(function (err) {
                        remarksError.textContent = err.message || 'Could not save.';
                        remarksError.classList.remove('d-none');
                    })
                    .finally(function () { remarksSave.disabled = false; });
            });

            // ---- hide / show minimized rows --------------------------------
            function applyFilter() {
                table.setFilter(function (d) {
                    if (searchText && d.username.toLowerCase().indexOf(searchText) === -1) { return false; }
                    return showMinimized || !isMinimized(d);
                });
                updateMinimizedButton();
            }

            function updateMinimizedButton() {
                var n = table.getData().filter(isMinimized).length;
                var btn = document.getElementById('fuShowMinimized');
                document.getElementById('fuMinimizedCount').textContent = n;
                document.getElementById('fuShowMinimizedLabel').textContent = showMinimized ? 'Hide minimized' : 'Show minimized';
                btn.disabled = n === 0 && !showMinimized;
                btn.classList.toggle('btn-secondary', showMinimized);
                btn.classList.toggle('btn-outline-secondary', !showMinimized);
            }

            // ---- dropdown ---------------------------------------------------
            var menu = document.getElementById('fuMinMenu');
            var menuRow = null;

            function closeMenu() { menu.style.display = 'none'; menuRow = null; }

            function openMenu(anchor, row) {
                var d = row.getData();
                menuRow = row;
                var html = '<div class="fu-min-head">Minimize ' + String(d.username).replace(/</g, '&lt;') + '</div>';
                Object.keys(FREQS).forEach(function (key) {
                    html += '<button type="button" role="menuitem" data-freq="' + key + '"' + (d.minimized_frequency === key && isMinimized(d) ? ' class="is-current"' : '') + '>' + FREQS[key] + '</button>';
                });
                if (isMinimized(d)) {
                    html += '<button type="button" role="menuitem" class="fu-min-restore" data-restore="1">Show now</button>';
                }
                menu.innerHTML = html;
                menu.style.display = 'block';
                var r = anchor.getBoundingClientRect();
                var left = Math.min(r.left, window.innerWidth - menu.offsetWidth - 8);
                var top = r.bottom + 4;
                if (top + menu.offsetHeight > window.innerHeight - 8) { top = Math.max(8, r.top - menu.offsetHeight - 4); }
                menu.style.left = Math.max(8, left) + 'px';
                menu.style.top = top + 'px';
            }

            menu.addEventListener('click', function (e) {
                var b = e.target.closest('button');
                if (!b || !menuRow) { return; }
                var row = menuRow;
                var id = row.getData().id;
                closeMenu();
                var req = b.getAttribute('data-restore')
                    ? post(restoreUrl, { member_id: id }).then(function () { return { minimized_frequency: null, minimized_until: null }; })
                    : post(minimizeUrl, { member_id: id, frequency: b.getAttribute('data-freq') });
                req.then(function (res) {
                    row.update({ minimized_frequency: res.minimized_frequency, minimized_until: res.minimized_until });
                    row.reformat();
                    table.refreshFilter();
                    updateMinimizedButton();
                }).catch(function (err) { alert(err.message || 'Could not save.'); });
            });
            document.addEventListener('click', function (e) { if (!menu.contains(e.target)) { closeMenu(); } });
            window.addEventListener('resize', closeMenu);
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeMenu(); } });

            window.followupTable = table;
            table.on('tableBuilt', applyFilter);
            table.on('dataLoaded', applyFilter);
            document.getElementById('followupSearch').addEventListener('input', function () {
                searchText = this.value.trim().toLowerCase();
                applyFilter();
            });
            document.getElementById('fuShowMinimized').addEventListener('click', function () {
                showMinimized = !showMinimized;
                applyFilter();
            });
        })();
    </script>
@endsection
