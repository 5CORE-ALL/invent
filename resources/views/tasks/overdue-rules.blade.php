@extends('layouts.vertical', ['title' => 'Task Overdue Rules', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
    <style>
        #tor-table { font-size: 13px; }
        #tor-table .tabulator-col-title { font-size: 11px; font-weight: 700; }
        .tor-swatch {
            display: inline-block;
            width: 14px;
            height: 14px;
            border-radius: 4px;
            border: 1px solid rgba(0,0,0,.15);
            vertical-align: middle;
            margin-right: 6px;
        }
        .tor-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            padding: 3px 8px 3px 10px;
            margin: 0 6px 6px 0;
            font-size: 12px;
        }
        .tor-chip .tor-days {
            width: 64px;
            height: 26px;
            padding: 2px 6px;
            font-size: 12px;
        }
        .tor-chip-remove {
            border: 0;
            background: transparent;
            color: #64748b;
            line-height: 1;
            padding: 0 2px;
            font-size: 16px;
        }
        .tor-chip-remove:hover { color: #dc3545; }
        .tor-add-tag {
            display: inline-flex;
            align-items: center;
            gap: 2px;
            border: 1px dashed #94a3b8;
            background: #fff;
            color: #0f766e;
            border-radius: 999px;
            padding: 3px 10px;
            margin: 0 0 6px 0;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.4;
        }
        .tor-add-tag:hover { background: #f0fdfa; border-color: #0f766e; }
        .tor-color-pick {
            width: 42px;
            height: 34px;
            padding: 2px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            background: #fff;
        }
        .tor-preset {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            border: 2px solid #fff;
            box-shadow: 0 0 0 1px #cbd5e1;
            padding: 0;
        }
        .tor-preset.is-on { box-shadow: 0 0 0 2px #0d6efd; }
        #tor-draft:empty::before {
            content: 'No executives tagged yet. Choose someone and set how many days they are allowed.';
            color: #94a3b8;
            font-size: 13px;
        }
        #torRuleModal .select2-container { width: 100% !important; }
        #torRuleModal .select2-selection--multiple { min-height: 38px; }
    </style>
@endsection

@section('content')
    <div class="row mb-2">
        <div class="col-12">
            <div class="page-title-box d-flex align-items-center justify-content-between py-1">
                <h4 class="page-title mb-0">Task Overdue Rules</h4>
                <ol class="breadcrumb m-0">
                    <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('tasks.index') }}">Tasks</a></li>
                    <li class="breadcrumb-item active">Task Overdue Rules</li>
                </ol>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <p class="text-muted small mb-0 me-auto" style="max-width: 720px;">
                    Tag executives and set how many days each one is allowed. On Task Manager, that executive's overdue date uses this rule's color once those days have passed.
                </p>
                @if($canEdit && $tableReady)
                    <button type="button" class="btn btn-primary" id="tor-add-btn" title="Create a rule">
                        <i class="mdi mdi-plus"></i> Rule
                    </button>
                @endif
            </div>

            @if(!$tableReady)
                <div class="alert alert-warning mb-0">Overdue rules are not installed yet. Run the database migration, then reload this page.</div>
            @else
                <div id="tor-table"></div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="torRuleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <form id="tor-form">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tor-modal-title">Create rule</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div id="tor-error" class="alert alert-danger d-none" role="alert"></div>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="tor-name">Rule name</label>
                                <input type="text" class="form-control" id="tor-name" maxlength="120" required placeholder="Example: Sourcing leads">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Overdue date color</label>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <input type="color" class="tor-color-pick" id="tor-color" value="#dc3545">
                                    <button type="button" class="tor-preset" data-color="#dc3545" style="background:#dc3545" title="Red"></button>
                                    <button type="button" class="tor-preset" data-color="#f97316" style="background:#f97316" title="Orange"></button>
                                    <button type="button" class="tor-preset" data-color="#ca8a04" style="background:#ca8a04" title="Amber"></button>
                                    <button type="button" class="tor-preset" data-color="#7c3aed" style="background:#7c3aed" title="Purple"></button>
                                    <button type="button" class="tor-preset" data-color="#db2777" style="background:#db2777" title="Pink"></button>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="tor-active" checked>
                                    <label class="form-check-label" for="tor-active">Active</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="tor-exec">Tag executives</label>
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-7">
                                        <select id="tor-exec" class="form-select" multiple></select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small text-muted mb-1" for="tor-days">Days allowed</label>
                                        <input type="number" class="form-control" id="tor-days" min="0" max="365" value="1">
                                    </div>
                                    <div class="col-md-2">
                                        <button type="button" class="btn btn-outline-primary w-100" id="tor-tag-btn">
                                            <i class="mdi mdi-tag-plus-outline"></i> Tag
                                        </button>
                                    </div>
                                </div>
                                <div class="form-text">Select one or more executives, then Tag. Days after TID before the date turns this color. Weekly and monthly automated tasks count from the created date. Change the days on a tag if someone needs a different allowance.</div>
                            </div>
                            <div class="col-12">
                                <div id="tor-draft"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="tor-save-btn">Save rule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        (function () {
            var rules = @json($rules);
            var executives = @json($executives);
            var canEdit = @json((bool) $canEdit);
            var tableReady = @json((bool) $tableReady);
            var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            var storeUrl = @json(route('tasks.overdueRules.store'));
            var updateUrl = @json(url('/tasks/overdue-rules'));
            var draft = [];
            var editingId = null;
            var table = null;
            var modalEl = document.getElementById('torRuleModal');

            function ruleModal() {
                if (!modalEl || !window.bootstrap) return null;
                return bootstrap.Modal.getOrCreateInstance(modalEl);
            }

            function esc(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function execById(id) {
                id = parseInt(id, 10);
                for (var i = 0; i < executives.length; i++) {
                    if (parseInt(executives[i].id, 10) === id) return executives[i];
                }
                return null;
            }

            function showError(msg) {
                var box = document.getElementById('tor-error');
                if (!box) return;
                if (!msg) {
                    box.classList.add('d-none');
                    box.textContent = '';
                    return;
                }
                box.textContent = msg;
                box.classList.remove('d-none');
            }

            function markPreset(color) {
                document.querySelectorAll('.tor-preset').forEach(function (btn) {
                    btn.classList.toggle('is-on', btn.getAttribute('data-color') === color);
                });
            }

            function renderDraft() {
                var box = document.getElementById('tor-draft');
                if (!box) return;
                if (!draft.length) {
                    box.innerHTML = '';
                    return;
                }
                box.innerHTML = draft.map(function (row, index) {
                    var extra = row.designation ? ' · ' + esc(row.designation) : '';
                    return '<span class="tor-chip">' +
                        '<span>' + esc(row.name) + extra + '</span>' +
                        '<input type="number" class="form-control tor-days" min="0" max="365" data-index="' + index + '" value="' + parseInt(row.allowed_days, 10) + '" title="Days allowed">' +
                        '<span class="text-muted">days</span>' +
                        '<button type="button" class="tor-chip-remove" data-index="' + index + '" title="Remove tag">&times;</button>' +
                        '</span>';
                }).join('');
            }

            function selectedExecIds() {
                var select = document.getElementById('tor-exec');
                if (!select) return [];
                if (window.jQuery && jQuery(select).data('select2')) {
                    var value = jQuery(select).val() || [];
                    return Array.isArray(value) ? value : (value ? [value] : []);
                }
                return Array.prototype.map.call(select.selectedOptions || [], function (option) {
                    return option.value;
                }).filter(Boolean);
            }

            function fillExecSelect() {
                var select = document.getElementById('tor-exec');
                if (!select) return;
                var html = '';
                executives.forEach(function (user) {
                    var label = user.name + (user.designation ? ' · ' + user.designation : '');
                    html += '<option value="' + user.id + '">' + esc(label) + '</option>';
                });
                select.innerHTML = html;
                if (window.jQuery && !jQuery(select).data('select2')) {
                    jQuery(select).select2({
                        theme: 'bootstrap-5',
                        width: '100%',
                        multiple: true,
                        closeOnSelect: false,
                        placeholder: 'Choose executives',
                        allowClear: true,
                        dropdownParent: jQuery('#torRuleModal')
                    });
                }
            }

            function openModal(row) {
                showError('');
                editingId = row ? row.id : null;
                document.getElementById('tor-modal-title').textContent = row ? 'Edit rule' : 'Create rule';
                document.getElementById('tor-name').value = row ? row.name : '';
                var color = row && /^#[0-9A-Fa-f]{6}$/.test(row.color) ? row.color : '#dc3545';
                document.getElementById('tor-color').value = color;
                markPreset(color);
                document.getElementById('tor-active').checked = row ? !!row.is_active : true;
                document.getElementById('tor-days').value = 1;
                draft = row && row.executives ? row.executives.map(function (exec) {
                    return {
                        user_id: exec.user_id,
                        name: exec.name,
                        designation: exec.designation || '',
                        allowed_days: exec.allowed_days
                    };
                }) : [];
                renderDraft();
                if (window.jQuery) jQuery('#tor-exec').val(null).trigger('change');
                var instance = ruleModal();
                if (instance) instance.show();
            }

            function renderTable() {
                if (!tableReady || typeof Tabulator === 'undefined') return;
                var columns = [
                    { title: 'Rule', field: 'name', minWidth: 160, headerFilter: 'input' },
                    {
                        title: 'Tagged executives', field: 'executives', minWidth: 280,
                        formatter: function (cell) {
                            var data = cell.getRow().getData();
                            var rows = cell.getValue() || [];
                            var chips = rows.length
                                ? rows.map(function (row) {
                                    var days = parseInt(row.allowed_days, 10);
                                    return '<span class="tor-chip" style="margin-bottom:4px;">' + esc(row.name) +
                                        ' <strong>' + days + 'd</strong></span>';
                                }).join('')
                                : '<span class="text-muted me-2">None</span>';
                            var add = canEdit
                                ? '<button type="button" class="tor-add-tag" data-id="' + data.id + '" title="Add another tag"><i class="mdi mdi-plus"></i> Tag</button>'
                                : '';
                            return chips + add;
                        }
                    },
                    {
                        title: 'Active', field: 'is_active', width: 90, hozAlign: 'center',
                        formatter: function (cell) {
                            return cell.getValue()
                                ? '<span class="badge bg-success">Active</span>'
                                : '<span class="badge bg-secondary">Off</span>';
                        }
                    },
                    { title: 'Updated', field: 'updated_at', width: 110 }
                ];
                if (canEdit) {
                    columns.push({
                        title: '', field: 'id', width: 110, headerSort: false, hozAlign: 'center',
                        formatter: function (cell) {
                            var id = cell.getValue();
                            return '<button type="button" class="btn btn-sm btn-light tor-edit" data-id="' + id + '" title="Edit"><i class="mdi mdi-pencil"></i></button> ' +
                                '<button type="button" class="btn btn-sm btn-light text-danger tor-delete" data-id="' + id + '" title="Delete"><i class="mdi mdi-delete"></i></button>';
                        }
                    });
                }
                table = new Tabulator('#tor-table', {
                    data: rules,
                    layout: 'fitColumns',
                    height: 'calc(100vh - 240px)',
                    placeholder: 'No overdue rules yet. Use + Rule to add one.',
                    columns: columns
                });
            }

            document.getElementById('tor-color') && document.getElementById('tor-color').addEventListener('input', function () {
                markPreset(this.value.toLowerCase());
            });
            document.querySelectorAll('.tor-preset').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var color = btn.getAttribute('data-color');
                    document.getElementById('tor-color').value = color;
                    markPreset(color);
                });
            });

            var addBtn = document.getElementById('tor-add-btn');
            if (addBtn) addBtn.addEventListener('click', function () { openModal(null); });

            document.getElementById('tor-tag-btn').addEventListener('click', function () {
                var ids = selectedExecIds();
                var users = ids.map(execById).filter(Boolean);
                if (!users.length) {
                    showError('Choose one or more executives to tag.');
                    return;
                }
                var days = parseInt(document.getElementById('tor-days').value, 10);
                if (isNaN(days) || days < 0 || days > 365) {
                    showError('Days allowed must be between 0 and 365.');
                    return;
                }
                showError('');
                users.forEach(function (user) {
                    var existing = draft.filter(function (row) { return parseInt(row.user_id, 10) === parseInt(user.id, 10); })[0];
                    if (existing) {
                        existing.allowed_days = days;
                    } else {
                        draft.push({
                            user_id: user.id,
                            name: user.name,
                            designation: user.designation || '',
                            allowed_days: days
                        });
                    }
                });
                renderDraft();
                if (window.jQuery) jQuery('#tor-exec').val(null).trigger('change');
            });

            document.getElementById('tor-draft').addEventListener('input', function (e) {
                if (!e.target.classList.contains('tor-days')) return;
                var index = parseInt(e.target.getAttribute('data-index'), 10);
                var days = parseInt(e.target.value, 10);
                if (draft[index] && !isNaN(days)) draft[index].allowed_days = days;
            });
            document.getElementById('tor-draft').addEventListener('click', function (e) {
                var btn = e.target.closest('.tor-chip-remove');
                if (!btn) return;
                draft.splice(parseInt(btn.getAttribute('data-index'), 10), 1);
                renderDraft();
            });

            document.getElementById('tor-form').addEventListener('submit', function (e) {
                e.preventDefault();
                showError('');
                if (!draft.length) {
                    showError('Tag at least one executive.');
                    return;
                }
                var payload = {
                    name: document.getElementById('tor-name').value.trim(),
                    color: document.getElementById('tor-color').value,
                    is_active: document.getElementById('tor-active').checked ? 1 : 0,
                    executives: draft.map(function (row) {
                        return { user_id: row.user_id, allowed_days: parseInt(row.allowed_days, 10) };
                    })
                };
                var saveBtn = document.getElementById('tor-save-btn');
                saveBtn.disabled = true;
                var url = editingId ? (updateUrl + '/' + editingId) : storeUrl;
                var method = editingId ? 'PUT' : 'POST';
                fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify(payload)
                }).then(function (res) {
                    return res.json().then(function (body) { return { ok: res.ok, body: body }; });
                }).then(function (result) {
                    saveBtn.disabled = false;
                    if (!result.ok) {
                        var msg = (result.body && result.body.message) || 'Could not save the rule.';
                        if (result.body && result.body.errors) {
                            var first = Object.keys(result.body.errors)[0];
                            if (first && result.body.errors[first][0]) msg = result.body.errors[first][0];
                        }
                        showError(msg);
                        return;
                    }
                    rules = result.body.rules || [];
                    if (table) table.setData(rules);
                    var instance = ruleModal();
                    if (instance) instance.hide();
                }).catch(function () {
                    saveBtn.disabled = false;
                    showError('Could not save the rule.');
                });
            });

            document.addEventListener('click', function (e) {
                var addTag = e.target.closest('.tor-add-tag');
                var edit = e.target.closest('.tor-edit');
                var del = e.target.closest('.tor-delete');
                if (addTag && table) {
                    var addId = parseInt(addTag.getAttribute('data-id'), 10);
                    var addRow = (table.getData() || []).filter(function (r) { return parseInt(r.id, 10) === addId; })[0];
                    if (addRow) openModal(addRow);
                }
                if (edit && table) {
                    var id = parseInt(edit.getAttribute('data-id'), 10);
                    var row = (table.getData() || []).filter(function (r) { return parseInt(r.id, 10) === id; })[0];
                    if (row) openModal(row);
                }
                if (del) {
                    var delId = parseInt(del.getAttribute('data-id'), 10);
                    if (!window.confirm('Delete this overdue rule?')) return;
                    fetch(updateUrl + '/' + delId, {
                        method: 'DELETE',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
                    }).then(function (res) {
                        return res.json().then(function (body) { return { ok: res.ok, body: body }; });
                    }).then(function (result) {
                        if (!result.ok) {
                            window.alert((result.body && result.body.message) || 'Could not delete the rule.');
                            return;
                        }
                        rules = result.body.rules || [];
                        if (table) table.setData(rules);
                    }).catch(function () {
                        window.alert('Could not delete the rule.');
                    });
                }
            });

            if (tableReady) {
                fillExecSelect();
                renderTable();
            }
        })();
    </script>
@endsection
