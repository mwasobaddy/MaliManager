<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Owner statement</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2A2621; font-size: 11px; }
        .brand { color: #9A4E2B; font-size: 18px; font-weight: bold; }
        .brand-logo { max-height: 46px; margin-bottom: 6px; }
        h1 { font-size: 20px; margin: 12px 0 2px; }
        h2 { font-size: 13px; margin: 18px 0 6px; }
        .muted { color: #6B635A; }
        .right { text-align: right; }
        .header { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .header td { vertical-align: top; }
        .totals { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .totals td { width: 25%; padding: 8px; background: #F5F2EB; border: 2px solid #FFFFFF; vertical-align: top; }
        .label { color: #6B635A; font-size: 9px; text-transform: uppercase; }
        .value { font-size: 15px; font-weight: bold; margin-top: 3px; }
        table.rows { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.rows td, table.rows th { padding: 6px 4px; border-bottom: 1px solid #E7E1D6; vertical-align: top; }
        table.rows td:not(:first-child), table.rows th:not(:first-child) { text-align: right; }
        .footer { margin-top: 24px; border-top: 1px solid #E7E1D6; padding-top: 6px; color: #6B635A; font-size: 9px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                @if($branding['logo_data_uri'])
                    <img class="brand-logo" src="{{ $branding['logo_data_uri'] }}" alt="">
                @endif
                <div class="brand">{{ $branding['display_name'] }}</div>
                @if($branding['address'])
                    <div class="muted">{{ $branding['address'] }}</div>
                @endif
                <div class="muted">
                    {{ collect([$branding['phone'], $branding['email']])->filter()->implode(' · ') }}
                </div>
            </td>
            <td class="right">
                <div class="muted" style="text-transform: uppercase; font-size: 9px;">Owner statement</div>
                <h1>{{ $month_label }}</h1>
                <div>{{ $property['name'] }}</div>
                <div class="muted">
                    {{ collect([$property['address'], $property['city']])->filter()->implode(', ') ?: $organization['name'] }}
                </div>
            </td>
        </tr>
    </table>

    @if($frozen)
        <p class="muted">Frozen at month-end close.</p>
    @endif

    <p class="muted">
        Occupancy: {{ $occupancy['occupied'] }} of {{ $occupancy['units'] }} units · {{ $occupancy['rate'] }}%
    </p>

    @foreach($sections as $section)
        <table class="totals">
            <tr>
                <td><span class="label">Collected</span><div class="value">{{ $section['currency'] }} {{ number_format((float) $section['collected'], 2) }}</div></td>
                <td><span class="label">Expenses</span><div class="value">{{ $section['currency'] }} {{ number_format((float) $section['expenses'], 2) }}</div></td>
                <td><span class="label">Net</span><div class="value">{{ $section['currency'] }} {{ number_format((float) $section['net'], 2) }}</div></td>
                <td><span class="label">Arrears</span><div class="value">{{ $section['currency'] }} {{ number_format((float) $section['outstanding'], 2) }}</div></td>
            </tr>
        </table>

        <h2>Collected</h2>
        <table class="rows">
            <tr><td>Rent</td><td>{{ $section['currency'] }} {{ number_format((float) $section['rent_collected'], 2) }}</td></tr>
            <tr><td>Utility</td><td>{{ $section['currency'] }} {{ number_format((float) $section['utility_collected'], 2) }}</td></tr>
            <tr><td>Fees</td><td>{{ $section['currency'] }} {{ number_format((float) $section['fee_collected'], 2) }}</td></tr>
        </table>

        @if(count($section['expense_categories']) > 0)
            <h2>Expenses by category</h2>
            <table class="rows">
                @foreach($section['expense_categories'] as $category => $amount)
                    <tr><td>{{ ucfirst($category) }}</td><td>{{ $section['currency'] }} {{ number_format((float) $amount, 2) }}</td></tr>
                @endforeach
            </table>
        @endif

        <h2>Tenancies</h2>
        @if(count($section['tenants']) === 0)
            <p class="muted">No tenancies for this month.</p>
        @else
            <table class="rows">
                <tr>
                    <th>Tenant</th>
                    <th>Rent due</th>
                    <th>Paid</th>
                    <th>Outstanding</th>
                </tr>
                @foreach($section['tenants'] as $tenant)
                    <tr>
                        <td>{{ $tenant['name'] }}{{ $tenant['unit'] ? ' · '.$tenant['unit'] : '' }}</td>
                        <td>{{ $section['currency'] }} {{ number_format((float) $tenant['rent_due'], 2) }}</td>
                        <td>{{ $section['currency'] }} {{ number_format((float) $tenant['paid'], 2) }}</td>
                        <td>{{ $section['currency'] }} {{ number_format((float) $tenant['outstanding'], 2) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    @endforeach

    @if($branding['footer'])
        <p class="footer">{{ $branding['footer'] }}</p>
    @endif
    <p class="footer">Generated by MaliManager.</p>
</body>
</html>
