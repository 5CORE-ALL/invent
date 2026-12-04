<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Damage images {{ $sku }}</title>
    <style>
        @page { margin: 28px 28px 34px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0 0 2px 0; }
        .sub { color: #6b7280; margin-bottom: 10px; }
        .card { border: 1px solid #d1d5db; border-radius: 4px; margin-bottom: 12px; page-break-inside: avoid; }
        .head { background: #f3f4f6; padding: 6px 8px; border-bottom: 1px solid #d1d5db; }
        .head b { font-size: 11px; }
        .meta { padding: 5px 8px; color: #374151; }
        .meta span { color: #6b7280; }
        .tag { display: inline-block; background: #fef3c7; color: #92400e; padding: 1px 6px; border-radius: 3px; font-weight: bold; }
        .arch { display: inline-block; background: #e5e7eb; color: #374151; padding: 1px 6px; border-radius: 3px; }
        table.imgs { width: 100%; border-collapse: collapse; }
        table.imgs td { width: 50%; padding: 6px; text-align: center; vertical-align: top; }
        table.imgs img { max-width: 100%; max-height: 330px; border: 1px solid #e5e7eb; }
        .cap { color: #6b7280; margin-top: 2px; }
        .missing { color: #b91c1c; padding: 30px 0; }
    </style>
</head>
<body>
    <h1>Damage / issue images — {{ $sku }}</h1>
    <div class="sub">
        {{ $orders }} order(s) · {{ count($entries) }} issue(s) · {{ $images }} image(s) · From All Issues · Generated {{ $generatedAt }}
    </div>

    @forelse ($entries as $entry)
        <div class="card">
            <div class="head">
                <b>Order {{ $entry['order'] !== '' ? $entry['order'] : '—' }}</b>
                @if ($entry['marketplace'] !== '') · {{ $entry['marketplace'] }} @endif
                @if ($entry['date'] !== '') · {{ $entry['date'] }} @endif
                @if ($entry['issue'] !== '') &nbsp;<span class="tag">{{ $entry['issue'] }}</span> @endif
                @if ($entry['archived']) &nbsp;<span class="arch">archived</span> @endif
            </div>
            @if ($entry['detail'] !== '' || $entry['notes'] !== '' || $entry['by'] !== '' || $entry['department'] !== '')
                <div class="meta">
                    @if ($entry['detail'] !== '') <div><span>Issue:</span> {{ $entry['detail'] }}</div> @endif
                    @if ($entry['notes'] !== '') <div><span>Notes:</span> {{ $entry['notes'] }}</div> @endif
                    @if ($entry['department'] !== '') <div><span>Responsible dept:</span> {{ $entry['department'] }}</div> @endif
                    @if ($entry['by'] !== '') <div><span>Reported by:</span> {{ $entry['by'] }}</div> @endif
                </div>
            @endif
            <table class="imgs">
                <tr>
                    @foreach ($entry['images'] as $image)
                        <td>
                            @if (! empty($image['data']))
                                <img src="{{ $image['data'] }}" alt="">
                            @else
                                <div class="missing">Image file not found</div>
                            @endif
                            <div class="cap">{{ $image['label'] }}</div>
                        </td>
                    @endforeach
                    @if (count($entry['images']) === 1)
                        <td></td>
                    @endif
                </tr>
            </table>
        </div>
    @empty
        <p>No images were uploaded for this SKU in All Issues.</p>
    @endforelse
</body>
</html>
