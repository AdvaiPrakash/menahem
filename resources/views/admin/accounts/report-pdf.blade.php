<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Menahem – {{ $reportTitle }}</title>
    <style>
        @page { margin: 20px 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #222; }
        .header { border-bottom: 2px solid #171717; padding-bottom: 8px; margin-bottom: 12px; }
        h1 { font-size: 15px; margin: 0; text-transform: uppercase; letter-spacing: 1px; }
        .meta { font-size: 8.5px; color: #555; margin-top: 3px; }
        .summary-grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary-grid td { border: 1px solid #d4d4d4; padding: 5px 7px; background: #fafafa; }
        .label { font-size: 7.5px; text-transform: uppercase; color: #666; display: block; }
        .val { font-size: 11px; font-weight: bold; color: #111; }
        table.ledger { width: 100%; border-collapse: collapse; }
        table.ledger th { background: #171717; color: #fff; font-size: 8px; text-transform: uppercase; padding: 5px 6px; text-align: left; }
        table.ledger td { border-bottom: 1px solid #e5e5e5; padding: 5px 6px; font-size: 8.5px; }
        table.ledger tr.totals td { background: #f5f5f5; font-weight: bold; border-top: 2px solid #171717; }
        .text-right { text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Menahem &ndash; {{ $reportTitle }}</h1>
        <div class="meta">
            Generated: {{ $generatedAt->format('d M Y, h:i A') }}
            @if(!empty($filters['date_from']) || !empty($filters['date_to']))
                &nbsp;|&nbsp; Period: {{ $filters['date_from'] ?: 'Start' }} to {{ $filters['date_to'] ?: 'Present' }}
            @endif
            @if(!empty($filters['payment_method']))
                &nbsp;|&nbsp; Payment: {{ $filters['payment_method'] }}
            @endif
            @if(!empty($filters['category']))
                &nbsp;|&nbsp; Category: {{ $filters['category'] }}
            @endif
            @if(!empty($filters['purchase_reference']))
                &nbsp;|&nbsp; Ref: {{ $filters['purchase_reference'] }}
            @endif
        </div>
    </div>

    <table class="summary-grid">
        <tr>
            <td><span class="label">Total Income</span><span class="val">&#8377;{{ number_format($summary['total_income'], 2) }}</span></td>
            <td><span class="label">Total Expenses</span><span class="val">&#8377;{{ number_format($summary['total_expenses'], 2) }}</span></td>
            <td><span class="label">Net Balance</span><span class="val">&#8377;{{ number_format($summary['net_balance'], 2) }}</span></td>
            <td><span class="label">Purchase Value</span><span class="val">&#8377;{{ number_format($summary['total_purchase_value'], 2) }}</span></td>
            <td><span class="label">Stock Value</span><span class="val">&#8377;{{ number_format($summary['stock_value'], 2) }}</span></td>
            <td><span class="label">Total Debit / Credit</span><span class="val">&#8377;{{ number_format($summary['total_debit'], 2) }} / &#8377;{{ number_format($summary['total_credit'], 2) }}</span></td>
        </tr>
    </table>

    <table class="ledger">
        <thead>
            <tr>
                @foreach($headers as $header)
                    <th>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($row as $cell)
                        <td>
                            @if(is_float($cell))
                                {{ number_format($cell, 2) }}
                            @else
                                {{ $cell }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headers) }}" style="text-align: center; padding: 14px; color: #777;">
                        No records found for the selected filters.
                    </td>
                </tr>
            @endforelse
            @if(!empty($totalsRow))
                <tr class="totals">
                    @foreach($totalsRow as $cell)
                        <td>
                            @if(is_float($cell))
                                {{ number_format($cell, 2) }}
                            @else
                                {{ $cell }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>
</body>
</html>
