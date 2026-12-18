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
    </style>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="d-flex align-items-center justify-content-between my-3">
            <h4 class="mb-0">Followup</h4>
            <input type="search" id="followupSearch" class="form-control form-control-sm" style="max-width:260px" placeholder="Search username">
        </div>
        <div class="card">
            <div class="card-body p-2">
                <div id="followupTable"></div>
            </div>
        </div>
    </div>
@endsection

@section('script-after-vite')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            function initials(name) {
                return String(name || '?').trim().split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0); }).join('').toUpperCase() || '?';
            }

            var table = new Tabulator('#followupTable', {
                ajaxURL: @json(route('followup.data')),
                ajaxResponse: function (url, params, response) { return response.data || []; },
                layout: 'fitColumns',
                height: 'calc(100vh - 260px)',
                placeholder: 'No users',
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
                    { title: 'Username', field: 'username', sorter: 'string' }
                ]
            });

            document.getElementById('followupSearch').addEventListener('input', function () {
                var q = this.value.trim();
                table.setFilter('username', 'like', q);
            });
        })();
    </script>
@endsection
