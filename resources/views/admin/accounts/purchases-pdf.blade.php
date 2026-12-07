<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Menahem Purchase Ledger Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #171717; margin: 18px; }
        h1 { font-size: 16px; margin: 0 0 4px 0; text-transform: uppercase; letter-spacing: 0.05em; }
        .meta { font-size: 9px; color: #525252; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #d4d4d4; padding: 6px 8px; }
        .summary .label { font-size: 8px; text-transform: uppercase; color: #737373; display: block; }
        .summary .val { font-size: 12px; font-weight: bold; }
        table.ledger { width: 100%; border-collapse: collapse; }
        table.ledger th { background: #f5f5f5; border: 1px solid #d4d4d4; padding: 6px; text-align: left; font-size: 8px; text-transform: uppercase; }
        table.ledger td { border: 1px solid #e5e5e5; padding: 5px 6px; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <h1>Menahem — Purchase Ledger Report</h1>
    <div class="meta">Generated on {{ $generatedAt->format('d M Y, h:i A') }}</div>

    <table class="summary">
        <tr>
            <td><span class="label">Records</span><span class="val">{{ $summary['total_count'] }}</span></td>
            <td><span class="label">Total Purchase</span><span class="val">Rs. {{ number_format($summary['total_amount'], 2) }}</span></td>
            <td><span class="label">Total Paid</span><span class="val">Rs. {{ number_format($summary['total_paid'], 2) }}</span></td>
            <td><span class="label">Balance Due</span><span class="val">Rs. {{ number_format($summary['balance_due'], 2) }}</span></td>
        </tr>
    </table>

    <table class="ledger">
        <thead>
            <tr>
                <th>Date</th>
                <th>Purchase #</th>
                <th>Vendor</th>
                <th>Invoice #</th>
                <th>Method</th>
                <th class="right">Total</th>
                <th class="right">Paid</th>
                <th class="right">Balance</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($purchases as $purchase)
                <tr>
                    <td>{{ $purchase->purchase_date?->format('d M Y') }}</td>
                    <td>{{ $purchase->purchase_number }}</td>
                    <td>{{ $purchase->supplier_name }}</td>
                    <td>{{ $purchase->invoice_number ?: '-' }}</td>
                    <td>{{ $purchase->is_split_payment ? 'Split' : $purchase->payment_method }}</td>
                    <td class="right">{{ number_format((float) $purchase->total_amount, 2) }}</td>
                    <td class="right">{{ number_format((float) $purchase->total_paid, 2) }}</td>
                    <td class="right">{{ number_format((float) $purchase->balance_due, 2) }}</td>
                    <td>{{ ucfirst($purchase->payment_status) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
