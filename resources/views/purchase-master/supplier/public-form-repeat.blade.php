@php
    $rep = $form['repeat'];
    $rk = $rep['key'];
    $rf = \App\Support\SupplierForms::repeatFields($form);
@endphp
<div class="sf-sec sf-rep" data-rep-item>
    <div class="sf-sec-title">
        <span data-rep-title>{{ $rep['title'] }}</span> <span class="zh">{{ $rep['zh'] }}</span>
        <button type="button" class="sf-rep-remove" data-rep-remove title="Remove · 删除">&times; Remove · 删除</button>
    </div>
    <div class="sf-fields" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
        @foreach ($rf as $f)
            @php
                $n = $f['name'];
                $nm = $rk . '[' . $idx . '][' . $n . ']';
                $v = $row[$n] ?? '';
                $wide = $f['type'] === 'textarea';
                $err = $errors->first($rk . '.' . $idx . '.' . $n);
            @endphp
            <div class="sf-field {{ $wide ? 'wide' : '' }}">
                <label class="sf-label">{{ $f['label'] }}<span class="zh">{{ $f['zh'] }}</span></label>
                @if ($f['type'] === 'select')
                    <select name="{{ $nm }}" class="form-select{{ $err ? ' is-invalid' : '' }}">
                        <option value="">— Select · 请选择 —</option>
                        @foreach ($f['options'] as $ov => $ol)
                            <option value="{{ $ov }}" {{ (string) $v === (string) $ov ? 'selected' : '' }}>{{ $ol[0] }} · {{ $ol[1] }}</option>
                        @endforeach
                    </select>
                @elseif ($f['type'] === 'textarea')
                    <textarea name="{{ $nm }}" rows="2" class="form-control{{ $err ? ' is-invalid' : '' }}" maxlength="{{ (int) ($f['max'] ?? 2000) }}">{{ $v }}</textarea>
                @else
                    <input name="{{ $nm }}" value="{{ $v }}" type="text" class="form-control{{ $err ? ' is-invalid' : '' }}" maxlength="{{ (int) ($f['max'] ?? 255) }}">
                @endif
                @if ($err)
                    <div class="invalid-feedback d-block">{{ $err }}</div>
                @endif
            </div>
        @endforeach
    </div>
</div>
