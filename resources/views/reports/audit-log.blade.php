<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Audit log — {{ $organizationName ?? 'Platform' }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 18px; margin-bottom: 0; }
        p.meta { color: #555; }
        .signature { border: 1px solid #999; padding: 8px; margin: 12px 0; font-family: monospace; font-size: 9px; word-break: break-all; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #bbb; padding: 4px 6px; text-align: left; }
        th { background: #eee; }
    </style>
</head>
<body>
<h1>Audit log — {{ $organizationName ?? 'Platform' }}</h1>
<p class="meta">Generated {{ $generatedAt }} · rows are hash-chained at rest; this pack carries its own signature.</p>
<div class="signature">HMAC-SHA256: {{ $signature }}</div>
<table>
    <thead>
    <tr>
        @foreach ($headers as $header)
            <th>{{ $header }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
            @foreach ($row as $cell)
                <td>{{ $cell }}</td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($headers) }}">No rows in this range.</td></tr>
    @endforelse
    </tbody>
</table>
</body>
</html>
