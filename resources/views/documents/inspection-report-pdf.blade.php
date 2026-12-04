<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Inspection report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2A2621; font-size: 11px; line-height: 1.45; }
        .brand { color: #9A4E2B; font-size: 18px; font-weight: bold; }
        h1 { font-size: 20px; margin: 12px 0 2px; }
        h2 { font-size: 13px; margin: 18px 0 6px; border-bottom: 1px solid #E7E1D6; padding-bottom: 3px; }
        .muted { color: #6B635A; }
        .right { text-align: right; }
        .header { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .header td { vertical-align: top; }
        .meta { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .meta td { padding: 5px 4px; border-bottom: 1px solid #E7E1D6; vertical-align: top; }
        .meta td:first-child { width: 28%; color: #6B635A; }
        table.areas { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.areas th, table.areas td { padding: 6px 4px; border-bottom: 1px solid #E7E1D6; text-align: left; vertical-align: top; }
        table.areas th { background: #F5F2EB; font-size: 9px; text-transform: uppercase; color: #6B635A; }
        ul { margin: 4px 0 0 16px; padding: 0; }
        li { margin-bottom: 4px; }
        .badge { display: inline-block; padding: 2px 6px; background: #F5F2EB; border-radius: 3px; font-size: 10px; }
        .footer { margin-top: 24px; border-top: 1px solid #E7E1D6; padding-top: 6px; color: #6B635A; font-size: 9px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                @if($branding && $branding['logo_data_uri'])
                    <img src="{{ $branding['logo_data_uri'] }}" alt="" style="max-height: 46px; margin-bottom: 6px;">
                @endif
                <div class="brand">{{ $branding['display_name'] ?? 'MaliManager' }}</div>
                @if($branding && $branding['address'])
                    <div class="muted">{{ $branding['address'] }}</div>
                @endif
                <div class="muted">{{ $branding ? collect([$branding['phone'], $branding['email']])->filter()->implode(' · ') : '' }}</div>
            </td>
            <td class="right">
                <div class="muted" style="text-transform: uppercase; font-size: 9px;">Property inspection</div>
                <h1>{{ $inspection['title'] }}</h1>
                <div>{{ $property['name'] }}</div>
                <div class="muted">{{ collect([$property['address'], $property['city']])->filter()->implode(', ') }}</div>
            </td>
        </tr>
    </table>

    @if($cover_data_uri ?? null)
        <img src="{{ $cover_data_uri }}" alt="" style="width: 100%; max-height: 240px; object-fit: cover; margin-bottom: 10px;">
    @endif

    <table class="meta">
        <tr><td>Unit</td><td>{{ $inspection['unit_name'] ?? '—' }}</td></tr>
        <tr><td>Inspection date</td><td>{{ $inspection['inspection_date'] ?? '—' }}</td></tr>
        <tr><td>Overall condition</td><td><span class="badge">{{ ucfirst((string) ($inspection['report']['overall_condition'] ?? '—')) }}</span></td></tr>
    </table>

    @if($inspection['notes'])
        <h2>Inspector notes</h2>
        <p>{{ $inspection['notes'] }}</p>
    @endif

    <h2>Areas</h2>
    <table class="areas">
        <thead>
            <tr><th>Area</th><th>Condition</th><th>Issues</th></tr>
        </thead>
        <tbody>
            @forelse($inspection['report']['areas'] ?? [] as $area)
                <tr>
                    <td>{{ $area['area'] ?? '—' }}</td>
                    <td><span class="badge">{{ ucfirst((string) ($area['condition'] ?? '—')) }}</span></td>
                    <td>{{ $area['issues'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No areas recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Recommendations</h2>
    @if(count($inspection['report']['recommendations'] ?? []) === 0)
        <p class="muted">No recommendations.</p>
    @else
        <ul>
            @foreach($inspection['report']['recommendations'] as $recommendation)
                <li>{{ is_array($recommendation) ? ($recommendation['recommendation'] ?? '') : $recommendation }}</li>
            @endforeach
        </ul>
    @endif

    @if(count($photos ?? []) > 0)
        <h2>Photo appendix</h2>
        <table style="width: 100%; border-collapse: collapse;">
            @foreach(array_chunk($photos, 2) as $chunk)
                <tr>
                    @foreach($chunk as $photo)
                        <td style="width: 50%; padding: 4px; vertical-align: top;">
                            @if($photo['data_uri'])
                                <img src="{{ $photo['data_uri'] }}" alt="" style="width: 100%; max-height: 220px; object-fit: cover;">
                            @endif
                            <div class="muted" style="font-size: 9px;">{{ $photo['caption'] ?: $photo['name'] }}</div>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Acknowledgement</h2>
    <table class="meta">
        <tr><td>Inspected by</td><td>{{ $inspection['inspector'] ?? '—' }}</td></tr>
        <tr><td>Tenant</td><td>{{ $inspection['tenant'] ?? '—' }}</td></tr>
        @if($inspection['acknowledged_by_name'] ?? null)
            <tr><td>Acknowledged by</td><td>{{ $inspection['acknowledged_by_name'] }}</td></tr>
            <tr><td>Acknowledged on</td><td>{{ $inspection['acknowledged_at'] ?? '—' }}</td></tr>
            @if($inspection['acknowledgement_notes'] ?? null)
                <tr><td>Notes</td><td>{{ $inspection['acknowledgement_notes'] }}</td></tr>
            @endif
        @else
            <tr><td>Signature</td><td>________________________________________</td></tr>
            <tr><td>Date</td><td>________________________________________</td></tr>
        @endif
    </table>

    @if($branding && $branding['footer'])
        <p class="footer">{{ $branding['footer'] }}</p>
    @endif
    <p class="footer">Generated by MaliManager.</p>
</body>
</html>
