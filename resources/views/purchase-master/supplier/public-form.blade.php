<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $form['title'] }} · {{ $form['zh'] }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(180deg, #eef2ff 0%, #f8f5ff 55%, #fff7ed 100%); min-height: 100vh; }
        .sf-wrap { max-width: 860px; margin: 28px auto; }
        .sf-card { border: 0; border-radius: 22px; overflow: hidden; box-shadow: 0 28px 70px rgba(79, 70, 229, .28); }
        .sf-head {
            position: relative; overflow: hidden; color: #fff; padding: 28px 32px;
            background: linear-gradient(115deg, #4f46e5 0%, #7c3aed 42%, #db2777 78%, #f97316 100%);
        }
        .sf-head::before { content: ''; position: absolute; width: 220px; height: 220px; right: -60px; top: -110px; border-radius: 50%; background: rgba(255,255,255,.13); }
        .sf-head > * { position: relative; }
        .sf-logo { display: inline-flex; background: #fff; border-radius: 14px; padding: 8px 16px; box-shadow: 0 10px 24px -12px rgba(0,0,0,.5); }
        .sf-logo img { height: 34px; display: block; }
        .sf-head h1 { font-size: 1.55rem; font-weight: 800; margin: 16px 0 4px; }
        .sf-head h1 .zh { margin-left: 8px; font-size: 1.1rem; font-weight: 700; padding: 2px 12px; border-radius: 999px; background: rgba(255,255,255,.2); white-space: nowrap; }
        .sf-head p { margin: 0; opacity: .92; font-size: .92rem; }
        .sf-body { padding: 24px 32px 30px; background: #fff; }
        .sf-for { display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; border-radius: 999px; background: #ede9fe; color: #6d28d9; font-weight: 600; font-size: .85rem; }
        .sf-section { display: flex; align-items: center; gap: 8px; margin: 22px 0 12px; font-size: .78rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: #7c3aed; }
        .sf-section::after { content: ''; flex: 1; height: 2px; border-radius: 2px; background: linear-gradient(90deg, #c4b5fd, transparent); }
        .sf-section .zh { text-transform: none; padding: 1px 9px; border-radius: 999px; background: #ede9fe; letter-spacing: .03em; }
        .sf-label { font-size: .82rem; font-weight: 700; color: #475569; margin-bottom: 4px; }
        .sf-label .zh { margin-left: 4px; color: #7c3aed; font-weight: 600; }
        .sf-body .form-control, .sf-body .form-select { border: 1.5px solid #e2e8f0; border-radius: 12px; padding: .6rem .85rem; background: #faf9ff; }
        .sf-body .form-control:focus, .sf-body .form-select:focus { background: #fff; border-color: #7c3aed; box-shadow: 0 0 0 .25rem rgba(124, 58, 237, .16); }
        .sf-submit { border: 0; border-radius: 14px; padding: .8rem 2rem; font-weight: 800; color: #fff; background: linear-gradient(115deg, #4f46e5, #7c3aed 55%, #db2777); box-shadow: 0 10px 24px rgba(124, 58, 237, .38); }
        .sf-submit:hover { color: #fff; filter: brightness(1.06); }
        .sf-note { font-size: .8rem; color: #64748b; }
        .sf-done { text-align: center; padding: 34px 10px 18px; }
        .sf-done .tick { width: 84px; height: 84px; margin: 0 auto 16px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 44px; color: #fff; background: linear-gradient(135deg, #059669, #34d399); box-shadow: 0 14px 30px rgba(5, 150, 105, .35); }
        .sf-done.locked .tick { background: linear-gradient(135deg, #6366f1, #a78bfa); box-shadow: 0 14px 30px rgba(99, 102, 241, .35); }
    </style>
</head>
<body>
<div class="sf-wrap px-2">
    <div class="card sf-card">
        <div class="sf-head">
            <span class="sf-logo"><img src="{{ asset('images/5core_logo_tight.png') }}" alt="5 Core"></span>
            <h1>{{ $form['title'] }} <span class="zh">{{ $form['zh'] }}</span></h1>
            <p>{{ $form['intro'] }}<br>{{ $form['intro_zh'] }}</p>
        </div>

        <div class="sf-body">
            <span class="sf-for">For: {{ $req->supplier_name }} · 供应商</span>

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
                @if ($errors->any())
                    <div class="alert alert-danger mt-3 mb-0">
                        Please check the highlighted fields. · 请检查标红的字段。
                    </div>
                @endif

                <form method="POST" action="{{ route('supplier.form.public.submit', $req->token) }}" novalidate id="sfForm">
                    @csrf
                    <div class="row g-3">
                        @foreach ($form['fields'] as $f)
                            @if (! empty($f['section']))
                                <div class="col-12">
                                    <div class="sf-section">{{ $f['section'][0] }} <span class="zh">{{ $f['section'][1] }}</span></div>
                                </div>
                            @endif
                            @php
                                $name = $f['name'];
                                $val = old($name, '');
                                $cls = 'form-control' . ($errors->has($name) ? ' is-invalid' : '');
                                $wide = in_array($f['type'], ['textarea'], true);
                            @endphp
                            <div class="{{ $wide ? 'col-12' : 'col-md-6' }}">
                                <label class="sf-label" for="f_{{ $name }}">{{ $f['label'] }}<span class="zh">{{ $f['zh'] }}</span>@if (! empty($f['required'])) <span class="text-danger">*</span>@endif</label>
                                @if ($f['type'] === 'textarea')
                                    <textarea id="f_{{ $name }}" name="{{ $name }}" rows="3" class="{{ $cls }}" maxlength="2000" @if(! empty($f['required'])) required @endif>{{ $val }}</textarea>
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
                                        maxlength="255" @if(! empty($f['required'])) required @endif>
                                @endif
                                @error($name)
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                        @endforeach
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3 mt-4">
                        <button type="submit" class="sf-submit" id="sfSubmit">Submit form · 提交</button>
                        <span class="sf-note"><span class="text-danger">*</span> Required · 必填。
                            This form can be submitted <b>only once</b> · 此表格只能提交<b>一次</b>。</span>
                    </div>
                </form>
                <script>
                    document.getElementById('sfForm').addEventListener('submit', function (e) {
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
    <p class="text-center sf-note mt-3">© 5Core · This is a private link prepared for you. · 此为专属链接，请勿转发。</p>
</div>
</body>
</html>
