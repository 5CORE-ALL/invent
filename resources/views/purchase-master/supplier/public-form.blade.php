<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $form['title'] }} · {{ $form['zh'] }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        html, body { min-height: 100%; }
        body { background: linear-gradient(180deg, #eef2ff 0%, #f8f5ff 55%, #fff7ed 100%); min-height: 100vh; margin: 0; }
        /* One-screen layout: the card is centred in the window and kept compact */
        .sf-wrap { max-width: 1240px; min-height: 100vh; margin: 0 auto; padding: 6px 12px; display: flex; flex-direction: column; justify-content: center; }
        .sf-card { border: 0; border-radius: 18px; overflow: hidden; box-shadow: 0 22px 60px rgba(79, 70, 229, .26); }
        .sf-head {
            position: relative; overflow: hidden; color: #fff; padding: 8px 20px;
            display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
            background: linear-gradient(115deg, #4f46e5 0%, #7c3aed 42%, #db2777 78%, #f97316 100%);
        }
        .sf-head::before { content: ''; position: absolute; width: 180px; height: 180px; right: -50px; top: -95px; border-radius: 50%; background: rgba(255,255,255,.13); }
        .sf-head > * { position: relative; }
        .sf-logo { display: inline-flex; flex: 0 0 auto; background: #fff; border-radius: 10px; padding: 5px 12px; box-shadow: 0 8px 18px -10px rgba(0,0,0,.5); }
        .sf-logo img { height: 26px; display: block; }
        .sf-head-text { flex: 1 1 320px; min-width: 0; }
        .sf-head h1 { font-size: 1.2rem; font-weight: 800; margin: 0 0 2px; line-height: 1.25; }
        .sf-head h1 .zh { margin-left: 8px; font-size: .95rem; font-weight: 700; padding: 1px 10px; border-radius: 999px; background: rgba(255,255,255,.2); white-space: nowrap; }
        .sf-head p { margin: 0; opacity: .92; font-size: .76rem; line-height: 1.3; }
        .sf-for { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; background: rgba(255,255,255,.2); color: #fff; font-weight: 600; font-size: .8rem; white-space: nowrap; box-shadow: inset 0 0 0 1px rgba(255,255,255,.35); }
        .sf-body { padding: 8px 18px 10px; background: #fff; }
        .sf-info { margin: 0 0 8px; padding: 4px 12px; font-size: .72rem; line-height: 1.3; color: #1e40af; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; }
        .sf-error { margin: 0 0 10px; padding: 5px 12px; font-size: .8rem; color: #991b1b; background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; }
        /* every section is its own column card, side by side */
        .sf-cols { display: grid; gap: 12px; align-items: start; }
        .sf-sec { padding: 6px 12px 8px; border: 1.5px solid #ede9fe; border-radius: 14px; background: #fcfbff; }
        .sf-sec-title { display: flex; align-items: center; gap: 8px; margin: 0 0 4px; font-size: .74rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: #7c3aed; }
        .sf-sec-title::after { content: ''; flex: 1; height: 2px; border-radius: 2px; background: linear-gradient(90deg, #c4b5fd, transparent); }
        .sf-sec-title .zh { text-transform: none; padding: 1px 9px; border-radius: 999px; background: #ede9fe; letter-spacing: .03em; }
        .sf-fields { display: grid; gap: 4px 10px; }
        .sf-field.wide { grid-column: 1 / -1; }
        .sf-colbox { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
        .sf-file { display: flex; align-items: center; gap: 10px; }
        .sf-file-thumb { width: 34px; height: 34px; border-radius: 50%; object-fit: cover; box-shadow: 0 0 0 2px #fff, 0 0 0 3px #ddd6fe; flex: 0 0 34px; }
        .sf-file .form-control { flex: 1 1 auto; min-width: 0; }
        .sf-label { display: block; font-size: .74rem; font-weight: 700; color: #475569; margin-bottom: 2px; line-height: 1.2; }
        .sf-label .zh { margin-left: 4px; color: #7c3aed; font-weight: 600; }
        .sf-body .form-control, .sf-body .form-select { border: 1.5px solid #e2e8f0; border-radius: 10px; padding: .2rem .65rem; font-size: .84rem; min-height: 31px; background: #fff; }
        .sf-body textarea.form-control { min-height: 0; resize: none; }
        .sf-body .form-control:focus, .sf-body .form-select:focus { border-color: #7c3aed; box-shadow: 0 0 0 .2rem rgba(124, 58, 237, .16); }
        .sf-body .invalid-feedback { font-size: .72rem; margin-top: 1px; }
        .sf-rep { margin-top: 8px; border-style: dashed; background: #faf8ff; }
        .sf-rep-remove { margin-left: auto; border: 0; background: transparent; color: #dc2626; font-size: .72rem; font-weight: 700; text-transform: none; letter-spacing: 0; padding: 0 4px; order: 3; }
        .sf-rep-remove:hover { text-decoration: underline; }
        .sf-rep .sf-sec-title::after { order: 2; }
        .sf-add-wrap { margin-top: 8px; }
        .sf-add { border: 1.5px dashed #a78bfa; border-radius: 10px; background: #f5f3ff; color: #6d28d9; font-weight: 700; font-size: .82rem; padding: .3rem .9rem; }
        .sf-add:hover { background: #ede9fe; }
        .sf-add .plus { display: inline-flex; width: 20px; height: 20px; border-radius: 50%; align-items: center; justify-content: center; background: #7c3aed; color: #fff; font-size: 15px; line-height: 1; margin-right: 6px; }
        .sf-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 8px; }
        .sf-submit { border: 0; border-radius: 12px; padding: .55rem 1.8rem; font-weight: 800; color: #fff; background: linear-gradient(115deg, #4f46e5, #7c3aed 55%, #db2777); box-shadow: 0 8px 20px rgba(124, 58, 237, .38); }
        .sf-submit:hover { color: #fff; filter: brightness(1.06); }
        .sf-note { font-size: .74rem; color: #64748b; }
        .sf-copy { text-align: center; margin: 4px 0 0; font-size: .7rem; color: #94a3b8; }
        .sf-done { text-align: center; padding: 20px 10px 8px; }
        .sf-done .tick { width: 72px; height: 72px; margin: 0 auto 12px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 38px; color: #fff; background: linear-gradient(135deg, #059669, #34d399); box-shadow: 0 14px 30px rgba(5, 150, 105, .35); }
        .sf-done.locked .tick { background: linear-gradient(135deg, #6366f1, #a78bfa); box-shadow: 0 14px 30px rgba(99, 102, 241, .35); }
        @media (max-width: 767.98px) {
            .sf-wrap { justify-content: flex-start; }
            .sf-cols, .sf-fields { grid-template-columns: minmax(0, 1fr) !important; }
            .sf-body, .sf-head { padding-left: 14px; padding-right: 14px; }
        }
    </style>
</head>
<body>
<div class="sf-wrap px-2">
    <div class="card sf-card">
        <div class="sf-head">
            <span class="sf-logo"><img src="{{ asset('images/5core_logo_tight.png') }}" alt="5 Core"></span>
            <div class="sf-head-text">
                <h1>{{ $form['title'] }} <span class="zh">{{ $form['zh'] }}</span></h1>
                <p>{{ $form['intro'] }} · {{ $form['intro_zh'] }}</p>
            </div>
            <span class="sf-for">For: {{ $req->supplier_name }} · 供应商</span>
        </div>

        <div class="sf-body">
            @if ($submitted)
                <div class="sf-done {{ $justSubmitted ? '' : 'locked' }}">
                    <div class="tick">{{ $justSubmitted ? '✓' : '🔒' }}</div>
                    @if ($justSubmitted)
                        <h4 class="fw-bold">Thank you! Your form has been received.</h4>
                        <h5 class="fw-bold text-secondary">谢谢！我们已收到您的表格。</h5>
                    @else
                        <h4 class="fw-bold">This form was already submitted.</h4>
                        <h5 class="fw-bold text-secondary">此表格已提交。</h5>
                    @endif
                    <p class="sf-note mt-3 mb-0">
                        Submitted on {{ optional($req->submitted_at)->format('d M Y, H:i') }}. It can only be filled in once.
                        If something needs to be corrected, please contact your 5Core buyer.<br>
                        提交时间：{{ optional($req->submitted_at)->format('Y-m-d H:i') }}。每份表格只能提交一次，如需更正，请联系 5Core 采购人员。
                    </p>
                </div>
            @else
                @if (! empty($reopened))
                    <div class="sf-info" style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46;">
                        You can update your answers and submit again — we asked for a resubmission. · 您可以修改答案并重新提交（我们已请求重新提交）。
                    </div>
                @endif

                @if (! empty($preview))
                    <div class="sf-info" style="background:#fff3cd;border-color:#ffe69c;color:#664d03;">
                        <b>Preview only</b> — this is how the supplier sees the form. Nothing can be submitted from here and no link was created.
                    </div>
                @endif

                @if ($errors->any())
                    <div class="sf-error">Please check the highlighted fields. · 请检查标红的字段。</div>
                @endif

                @if (! empty($prefill))
                    <div class="sf-info">
                        We have filled in what we already know — please check it and correct anything that is out of date.
                        · 我们已填写已知信息，请核对并更正过时内容。
                    </div>
                @endif

                @php
                    // group the fields by section so every section becomes one column card
                    $groups = [];
                    foreach ($form['fields'] as $f) {
                        if (! empty($f['section']) || empty($groups)) {
                            $groups[] = ['title' => $f['section'] ?? null, 'fields' => []];
                        }
                        $groups[count($groups) - 1]['fields'][] = $f;
                    }
                    $nGroups = count($groups);
                    // big sections get 3 field columns and a wider card; small ones 2
                    $multi = $nGroups >= 4; // many sections (e.g. the supplier profile): balanced 3-column flow
                    foreach ($groups as $gi => $g) {
                        $groups[$gi]['cols'] = $multi ? 2 : ($nGroups === 1 || count($g['fields']) >= 7 ? 3 : 2);
                    }
                    // Put the sections into (max 3) columns. Few sections: one column each.
                    // Many sections: spread them so the columns end up about the same height.
                    $columns = [];
                    if (! $multi) {
                        foreach ($groups as $g) { $columns[] = [$g]; }
                    } else {
                        $heightOf = function ($g) {
                            $h = 0.7;
                            $pending = 0;
                            foreach ($g['fields'] as $f) {
                                if (in_array($f['type'], ['textarea', 'file'], true)) { $h += ceil($pending / 2) + 1.5; $pending = 0; }
                                else { $pending++; }
                            }
                            return $h + ceil($pending / 2);
                        };
                        $heights = [0, 0, 0];
                        $slots = [[], [], []];
                        $order = array_keys($groups);
                        usort($order, fn ($a, $b) => $heightOf($groups[$b]) <=> $heightOf($groups[$a]));
                        foreach ($order as $gi) {
                            $lightest = array_search(min($heights), $heights);
                            $slots[$lightest][] = $gi;
                            $heights[$lightest] += $heightOf($groups[$gi]);
                        }
                        foreach ($slots as $slot) {
                            sort($slot); // keep the original order inside a column
                            if ($slot) { $columns[] = array_map(fn ($gi) => $groups[$gi], $slot); }
                        }
                    }
                    $colWeights = implode(' ', array_map(fn ($col) => max(array_column($col, 'cols')) . 'fr', $columns));
                @endphp

                <form method="POST" action="{{ ! empty($preview) ? '#' : route('supplier.form.public.submit', $req->token) }}" enctype="multipart/form-data" novalidate id="sfForm">
                    @csrf
                    <div class="sf-cols" style="grid-template-columns: {{ $colWeights }};">
                        @foreach ($columns as $col)
                        <div class="sf-colbox">
                        @foreach ($col as $g)
                            <div class="sf-sec">
                                @if ($g['title'])
                                    <div class="sf-sec-title">{{ $g['title'][0] }} <span class="zh">{{ $g['title'][1] }}</span></div>
                                @endif
                                <div class="sf-fields" style="grid-template-columns: repeat({{ $g['cols'] }}, minmax(0, 1fr));">
                                    @foreach ($g['fields'] as $f)
                                        @php
                                            $name = $f['name'];
                                            $val = $f['type'] === 'file' ? '' : old($name, $prefill[$name] ?? '');
                                            $cls = 'form-control' . ($errors->has($name) ? ' is-invalid' : '');
                                            $wide = in_array($f['type'], ['textarea', 'file'], true);
                                        @endphp
                                        <div class="sf-field {{ $wide ? 'wide' : '' }}">
                                            <label class="sf-label" for="f_{{ $name }}">{{ $f['label'] }}<span class="zh">{{ $f['zh'] }}</span>@if (! empty($f['required'])) <span class="text-danger">*</span>@endif</label>
                                            @if ($f['type'] === 'file')
                                                <div class="sf-file">
                                                    @if (! empty($prefill[$name]))
                                                        <img src="{{ $prefill[$name] }}" alt="" class="sf-file-thumb">
                                                    @endif
                                                    <input id="f_{{ $name }}" name="{{ $name }}" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="form-control{{ $errors->has($name) ? ' is-invalid' : '' }}">
                                                </div>
                                            @elseif ($f['type'] === 'textarea')
                                                <textarea id="f_{{ $name }}" name="{{ $name }}" rows="2" class="{{ $cls }}" maxlength="{{ (int) ($f['max'] ?? 2000) }}" @if(! empty($f['required'])) required @endif>{{ $val }}</textarea>
                                            @elseif ($f['type'] === 'select')
                                                <select id="f_{{ $name }}" name="{{ $name }}" class="form-select{{ $errors->has($name) ? ' is-invalid' : '' }}" @if(! empty($f['required'])) required @endif>
                                                    <option value="">— Select · 请选择 —</option>
                                                    @foreach ($f['options'] as $optValue => $optLabel)
                                                        <option value="{{ $optValue }}" {{ (string) $val === (string) $optValue ? 'selected' : '' }}>{{ $optLabel[0] }} · {{ $optLabel[1] }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <input id="f_{{ $name }}" name="{{ $name }}" value="{{ $val }}" class="{{ $cls }}"
                                                    type="{{ in_array($f['type'], ['number', 'date', 'email', 'tel', 'url'], true) ? $f['type'] : 'text' }}"
                                                    @if($f['type'] === 'number') step="any" min="0" @endif
                                                    maxlength="{{ (int) ($f['max'] ?? 255) }}" @if(! empty($f['required'])) required @endif>
                                            @endif
                                            @error($name)
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        </div>
                        @endforeach
                    </div>

                    @if (! empty($form['repeat']))
                        @php $oldRows = (array) old($form['repeat']['key'], $prefillExtras ?? []); @endphp
                        <div id="sfRepList" data-max="{{ (int) $form['repeat']['max'] }}">
                            @foreach (array_values($oldRows) as $ri => $oldRow)
                                @include('purchase-master.supplier.public-form-repeat', ['form' => $form, 'idx' => $ri, 'row' => (array) $oldRow])
                            @endforeach
                        </div>
                        <template id="sfRepTpl">
                            @include('purchase-master.supplier.public-form-repeat', ['form' => $form, 'idx' => '__i__', 'row' => []])
                        </template>
                        <div class="sf-add-wrap">
                            <button type="button" class="sf-add" id="sfRepAdd"><span class="plus">+</span>{{ $form['repeat']['add'] }} · {{ $form['repeat']['add_zh'] }}</button>
                            <span class="sf-note ms-2">Up to {{ (int) $form['repeat']['max'] }} extra · 最多 {{ (int) $form['repeat']['max'] }} 个</span>
                        </div>
                    @endif

                    <div class="sf-foot">
                        <button type="submit" class="sf-submit" id="sfSubmit" @if(! empty($preview)) disabled title="Preview only" @endif>Submit form · 提交</button>
                        <span class="sf-note"><span class="text-danger">*</span> Required · 必填。
                            This form can be submitted <b>only once</b> · 此表格只能提交<b>一次</b>。</span>
                    </div>
                </form>
                @if (! empty($form['repeat']))
                <script>
                    (function () {
                        var list = document.getElementById('sfRepList');
                        var tpl = document.getElementById('sfRepTpl');
                        var addBtn = document.getElementById('sfRepAdd');
                        var max = parseInt(list.dataset.max, 10) || 5;
                        var next = list.querySelectorAll('[data-rep-item]').length;
                        var title = @json($form['repeat']['title']);
                        function renumber() {
                            var items = list.querySelectorAll('[data-rep-item]');
                            items.forEach(function (it, i) { it.querySelector('[data-rep-title]').textContent = title + ' #' + (i + 2); });
                            addBtn.disabled = items.length >= max;
                        }
                        addBtn.addEventListener('click', function () {
                            if (list.querySelectorAll('[data-rep-item]').length >= max) return;
                            var html = tpl.innerHTML.replace(/__i__/g, String(next++));
                            var wrap = document.createElement('div');
                            wrap.innerHTML = html.trim();
                            var el = wrap.firstElementChild;
                            list.appendChild(el);
                            renumber();
                            var first = el.querySelector('input, select, textarea');
                            if (first) { first.focus(); }
                            el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        });
                        list.addEventListener('click', function (e) {
                            var b = e.target.closest('[data-rep-remove]');
                            if (!b) return;
                            b.closest('[data-rep-item]').remove();
                            renumber();
                        });
                        renumber();
                    })();
                </script>
                @endif
                <script>
                    document.getElementById('sfForm').addEventListener('submit', function (e) {
                        @if (! empty($preview)) e.preventDefault(); return; @endif
                        var ok = true;
                        this.querySelectorAll('[required]').forEach(function (el) {
                            var bad = !String(el.value || '').trim();
                            el.classList.toggle('is-invalid', bad);
                            if (bad) ok = false;
                        });
                        if (!ok) { e.preventDefault(); alert('Please fill in all required fields. · 请填写所有必填项。'); return; }
                        if (!confirm('Submit now? You will not be able to change it afterwards.\n确认提交？提交后将无法修改。')) { e.preventDefault(); return; }
                        document.getElementById('sfSubmit').disabled = true;
                    });
                </script>
            @endif
        </div>
    </div>
    <p class="sf-copy">© 5Core · This is a private link prepared for you. · 此为专属链接，请勿转发。</p>
</div>
</body>
</html>
