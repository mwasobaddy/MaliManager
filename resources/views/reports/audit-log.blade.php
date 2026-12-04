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
@if($branding ?? null)
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
        <tr>
            <td style="vertical-align: top;">
                @if($branding['logo_data_uri'])
                    <img src="{{ $branding['logo_data_uri'] }}" alt="" style="max-height: 46px; margin-bottom: 6px;">
                @endif
                <div style="font-size: 18px; font-weight: bold; color: #9A4E2B;">{{ $branding['display_name'] }}</div>
                @if($branding['address'])
                    <div style="color: #555;">{{ $branding['address'] }}</div>
                @endif
                <div style="color: #555;">{{ collect([$branding['phone'], $branding['email']])->filter()->implode(' · ') }}</div>
            </td>
        </tr>
    </table>
@endif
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
@if(($branding ?? null) && $branding['footer'])
    <p class="meta" style="margin-top: 20px;">{{ $branding['footer'] }}</p>
@endif
</body>
</html>
