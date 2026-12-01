<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:24px;background:#f9fafb;color:#111827;font-family:Arial,Helvetica,sans-serif;">
    <div style="max-width:720px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;padding:24px;">
        <h1 style="margin:0 0 12px 0;font-size:22px;line-height:1.3;">{{ $title }}</h1>
        <p style="margin:0 0 4px 0;font-size:14px;color:#374151;">
            Period: {{ $periodLabel }}
        </p>
        <p style="margin:0 0 4px 0;font-size:14px;color:#6b7280;">
            Compared with: {{ $comparisonPeriodLabel }}
        </p>
        <p style="margin:0 0 20px 0;font-size:13px;color:#9ca3af;">
            From {{ $start->toDateTimeString() }} to {{ $end->toDateTimeString() }}
        </p>

        @foreach ($sections as $section)
            <h2 style="margin:18px 0 8px 0;font-size:16px;line-height:1.3;">{{ $section['title'] }}</h2>
            <ul style="margin:0;padding-left:20px;">
                @foreach ($section['rows'] as $row)
                    @php
                        $periodValue = (int) ($row['period'] ?? 0);
                        $periodColor = match ($row['trend'] ?? 'none') {
                            'increase' => '#16a34a',
                            'decrease' => '#dc2626',
                            default => '#111827',
                        };
                    @endphp
                    <li style="margin:4px 0;font-size:14px;line-height:1.5;">
                        <span>{{ $row['label'] }}:</span>
                        <span style="color:{{ $periodColor }};font-weight:700;">
                            {{ number_format($periodValue, 0, '.', ',') }}
                        </span>
                        @if (!empty($row['show_comparison']))
                            <span style="color:#6b7280;">
                                ({{ $comparisonCaption }}: {{ number_format((int) ($row['comparison'] ?? 0), 0, '.', ',') }})
                            </span>
                        @endif
                        @if (!empty($row['show_total']))
                            <span style="color:#9ca3af;">
                                &middot; total {{ number_format((int) ($row['total'] ?? 0), 0, '.', ',') }}
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endforeach
    </div>
</body>
</html>
