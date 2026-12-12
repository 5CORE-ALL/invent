<p>{{ $result->name }} ({{ $result->email }}) completed an automatic Speed Test at
    {{ \Illuminate\Support\Carbon::parse($result->completed_at, 'UTC')->tz(config('attendance.timeline_timezone'))->format('M j, Y g:i A T') }}.</p>
<ul>
    <li>Download: {{ $result->download_mbps }} Mbps</li>
    <li>Upload: {{ $result->upload_mbps }} Mbps</li>
    <li>Latency: {{ $result->latency_ms }} ms</li>
</ul>
<p>These measurements reflect the connection to the attendance server.</p>
<p><a href="{{ route('attendance.speed-test') }}">View Speed Test history</a></p>
