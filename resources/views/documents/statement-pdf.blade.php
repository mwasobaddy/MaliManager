<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Tenant statement</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #2A2621; font-size: 11px; }
        .brand { color: #9A4E2B; font-size: 18px; font-weight: bold; }
        h1 { font-size: 20px; margin: 12px 0 2px; }
        h2 { font-size: 13px; margin: 18px 0 6px; }
        .muted { color: #6B635A; }
        .totals { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .totals td { width: 25%; padding: 8px; background: #F5F2EB; border: 2px solid #FFFFFF; vertical-align: top; }
        .label { color: #6B635A; font-size: 9px; text-transform: uppercase; }
        .value { font-size: 15px; font-weight: bold; margin-top: 3px; }
        table.rows { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.rows td { padding: 6px 4px; border-bottom: 1px solid #E7E1D6; vertical-align: top; }
        table.rows td:not(:first-child) { text-align: right; }
        table.rows th { text-align: right; }
        .footer { margin-top: 24px; color: #6B635A; font-size: 9px; }
    </style>
</head>
<body>
    <table style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
        <tr>
            <td style="vertical-align: top;">
                @if($branding['logo_data_uri'])
                    <img src="{{ $branding['logo_data_uri'] }}" alt="" style="max-height: 46px; margin-bottom: 6px;">
                @endif
                <div class="brand">{{ $branding['display_name'] }}</div>
                @if($branding['address'])
                    <div class="muted">{{ $branding['address'] }}</div>
                @endif
                <div class="muted">
                    {{ collect([$branding['phone'], $branding['email']])->filter()->implode(' · ') }}
                </div>
            </td>
            <td style="vertical-align: top; text-align: right;">
                <div class="muted" style="text-transform: uppercase; font-size: 9px;">Tenant statement</div>
                <h1>{{ $month_label }}</h1>
                <p class="muted">{{ $tenant_name }} · {{ $property_name ?? '—' }}{{ $unit_name ? ' · '.$unit_name : '' }}</p>
            </td>
        </tr>
    </table>

    <table class="totals">
        <tr>
            <td><span class="label">Opening balance</span><div class="value">{{ $currency }} {{ number_format((float) $opening_balance, 2) }}</div>
                @if((float) $opening_credit > 0)<div class="muted">Credit {{ $currency }} {{ number_format((float) $opening_credit, 2) }}</div>@endif
            </td>
            <td><span class="label">Charges</span><div class="value">{{ $currency }} {{ number_format((float) $charges_total, 2) }}</div></td>
            <td><span class="label">Paid</span><div class="value">{{ $currency }} {{ number_format((float) $paid_total, 2) }}</div></td>
            <td><span class="label">Closing balance</span><div class="value">{{ $currency }} {{ number_format((float) $closing_balance, 2) }}</div>
                @if((float) $closing_credit > 0)<div class="muted">Credit {{ $currency }} {{ number_format((float) $closing_credit, 2) }}</div>@endif
            </td>
        </tr>
    </table>

    <h2>Charges</h2>
    <table class="rows">
        <tr><td>Rent</td><td>{{ $currency }} {{ number_format((float) $rent, 2) }}</td></tr>
        <tr><td>Fixed extras</td><td>{{ $currency }} {{ number_format((float) $fixed_charges, 2) }}</td></tr>
        @foreach($one_time_charges as $charge)
            <tr><td>{{ $charge['name'] }} ({{ $charge['date'] }})</td><td>{{ $currency }} {{ number_format((float) $charge['amount'], 2) }}</td></tr>
        @endforeach
    </table>

    <h2>Payments received</h2>
    @if(count($payments) === 0)
        <p class="muted">No payments this month.</p>
    @else
        <table class="rows">
            @foreach($payments as $payment)
                <tr>
                    <td>{{ $payment['paid_on'] }} · {{ $payment['method'] }}{{ $payment['reference'] ? ' · '.$payment['reference'] : '' }}</td>
                    <td>{{ $payment['currency'] }} {{ number_format((float) $payment['amount'], 2) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if(count($periods) > 0)
        <h2>Rent periods</h2>
        <table class="rows">
            <tr><td><strong>Due</strong></td><td><strong>Expected</strong></td><td><strong>Paid</strong></td><td><strong>Remaining</strong></td></tr>
            @foreach($periods as $period)
                <tr>
                    <td>{{ $period['due_date'] }}</td>
                    <td>{{ $currency }} {{ number_format((float) $period['expected'], 2) }}</td>
                    <td>{{ $currency }} {{ number_format((float) $period['paid'], 2) }}</td>
                    <td>{{ $currency }} {{ number_format((float) $period['remaining'], 2) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if($plan)
        <h2>Plan</h2>
        <p>{{ $plan['paid_count'] }}/{{ $plan['installments_count'] }} instalments paid.
            @if($plan['next_due'] && $plan['next_amount'])
                Next {{ $currency }} {{ number_format((float) $plan['next_amount'], 2) }} on {{ $plan['next_due'] }}.
            @endif
        </p>
    @endif

    @if($branding['footer'])
        <p class="footer">{{ $branding['footer'] }}</p>
    @endif
    <p class="footer">Generated by MaliManager.</p>
</body>
</html>
