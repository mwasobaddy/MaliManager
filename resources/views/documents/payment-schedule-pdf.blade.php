<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payment schedule</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2A2621; font-size: 11px; }
        .brand { color: #9A4E2B; font-size: 18px; font-weight: bold; }
        h1 { font-size: 20px; margin: 12px 0 2px; }
        h2 { font-size: 13px; margin: 18px 0 6px; }
        .muted { color: #6B635A; }
        .right { text-align: right; }
        .header { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .header td { vertical-align: top; }
        .meta { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .meta td { padding: 5px 4px; border-bottom: 1px solid #E7E1D6; vertical-align: top; }
        .meta td:first-child { width: 28%; color: #6B635A; }
        table.rows { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.rows th, table.rows td { padding: 6px 4px; border-bottom: 1px solid #E7E1D6; text-align: left; vertical-align: top; }
        table.rows th { background: #F5F2EB; font-size: 9px; text-transform: uppercase; color: #6B635A; }
        table.rows td:last-child, table.rows th:last-child { text-align: right; }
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
                <div class="muted" style="text-transform: uppercase; font-size: 9px;">Payment schedule</div>
                <h1>{{ $property['name'] }}</h1>
                <div class="muted">{{ collect([$property['address'], $property['city']])->filter()->implode(', ') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr><td>Tenant</td><td>{{ $lease['tenant_name'] }}</td></tr>
        <tr><td>Unit</td><td>{{ $lease['unit_name'] ?? '—' }}</td></tr>
        <tr><td>Lease period</td><td>{{ $lease['starts_at'] ?? '—' }} → {{ $lease['ends_at'] ?? 'Open-ended' }}</td></tr>
        <tr><td>Rent</td><td>{{ $lease['currency'] }} {{ number_format((float) $lease['rent_amount'], 2) }} · {{ $lease['rent_frequency'] }}</td></tr>
    </table>

    <h2>Next 12 payments</h2>
    <table class="rows">
        <thead><tr><th>Due date</th><th>Amount</th></tr></thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td>{{ $row['due_on'] }}</td>
                    <td>{{ $lease['currency'] }} {{ number_format((float) $row['amount'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="muted" style="margin-top: 14px;">This schedule uses the current rent and does not include one-time charges, deposits or later rent amendments.</p>

    @if($branding && $branding['footer'])
        <p class="footer">{{ $branding['footer'] }}</p>
    @endif
    <p class="footer">Generated {{ $generated_at }} by MaliManager.</p>
</body>
</html>
