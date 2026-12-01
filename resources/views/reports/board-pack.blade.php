<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Board pack — {{ $organizationName }} · {{ $periodLabel }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 20px; margin-bottom: 0; }
        h2 { font-size: 15px; margin-top: 28px; border-bottom: 1px solid #999; padding-bottom: 4px; }
        p.meta { color: #555; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #bbb; padding: 5px 7px; text-align: left; }
        th { background: #eee; }
        dl { margin-top: 8px; }
        dt { font-weight: bold; float: left; clear: left; width: 260px; }
        dd { margin-left: 270px; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
<h1>Board pack — {{ $organizationName }}</h1>
<p class="meta">{{ $periodLabel }} · generated {{ now()->toDateString() }} · figures never sum across currencies</p>

@foreach ($datasets as $dataset)
    <h2>{{ $dataset['title'] }}</h2>
    @if ($dataset['rows'] === [])
        <p>No data in this period.</p>
    @else
        <table>
            <thead>
            <tr>
                @foreach ($dataset['columns'] as $column)
                    <th>{{ $column['label'] }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @foreach ($dataset['rows'] as $row)
                <tr>
                    @foreach ($dataset['columns'] as $column)
                        <td>{{ $row[$column['key']] ?? '—' }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if ($dataset['summary'] !== [])
        <dl>
            @foreach ($dataset['summary'] as $label => $value)
                <dt>{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            @endforeach
        </dl>
    @endif
    @if (! $loop->last)
        <div class="page-break"></div>
    @endif
@endforeach
</body>
</html>
