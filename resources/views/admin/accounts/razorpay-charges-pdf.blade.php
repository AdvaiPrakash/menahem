<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Razorpay Gateway Charges Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #171717; margin: 16px; }
        h1 { font-size: 15px; margin: 0 0 4px 0; text-transform: uppercase; letter-spacing: 0.05em; }
        .meta { font-size: 8.5px; color: #525252; margin-bottom: 12px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #d4d4d4; padding: 6px 8px; background: #fafafa; }
        .summary .label { font-size: 7.5px; text-transform: uppercase; color: #525252; display: block; }
        .summary .val { font-size: 11px; font-weight: bold; color: #171717; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th, table.grid td { border: 1px solid #d4d4d4; padding: 5px 6px; text-align: left; }
        table.grid th { background: #f5f5f5; font-size: 8px; text-transform: uppercase; color: #404040; }
        .num { text-align: right; }
        .tot td { background: #f5f5f5; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Menahem — Razorpay Payment Gateway Charges Report</h1>
    <div class="meta">
        Generated: {{ $generatedAt->format('d M Y, h:i A') }}
        &nbsp;|&nbsp; Transactions: {{ $transactions->count() }}
        @if(!empty($filters['from_date']) || !empty($filters['to_date']))
            &nbsp;|&nbsp; Period: {{ $filters['from_date'] ?: 'Start' }} to {{ $filters['to_date'] ?: 'Present' }}
        @endif
        @if(!empty($filters['reconciliation_status']))
            &nbsp;|&nbsp; Status: {{ ucfirst($filters['reconciliation_status']) }}
        @endif
    </div>

    <table class="summary">
        <tr>
            <td><span class="label">Total Customer Payments</span><span class="val">₹{{ number_format($summary['total_customer_payments'], 2) }}</span></td>
            <td><span class="label">Total Gateway Fee</span><span class="val">₹{{ number_format($summary['total_gateway_fee'], 2) }}</span></td>
            <td><span class="label">GST on Gateway Fee</span><span class="val">₹{{ number_format($summary['total_gateway_tax'], 2) }}</span></td>
            <td><span class="label">Total Gateway Charges</span><span class="val">₹{{ number_format($summary['total_gateway_deductions'], 2) }}</span></td>
            <td><span class="label">Net Settlement</span><span class="val">₹{{ number_format($summary['total_net_settlement'], 2) }}</span></td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th>Payment Date</th>
                <th>Order ID</th>
                <th>Razorpay Payment ID</th>
                <th class="num">Payment Amt</th>
                <th class="num">Razorpay Fee</th>
                <th class="num">GST on Fee</th>
                <th class="num">Total Charges</th>
                <th class="num">Net Settlement</th>
                <th>Settlement Ref</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transactions as $tx)
                <tr>
                    <td>{{ $tx->payment_date?->format('d M Y, h:i A') }}</td>
                    <td>{{ $tx->order ? '#'.$tx->order->order_number : '—' }}</td>
                    <td>{{ $tx->razorpay_payment_id ?? '—' }}</td>
                    <td class="num">₹{{ number_format((float) $tx->order_amount, 2) }}</td>
                    <td class="num">₹{{ number_format((float) $tx->gateway_fee, 2) }}</td>
                    <td class="num">₹{{ number_format((float) $tx->gateway_tax, 2) }}</td>
                    <td class="num">₹{{ number_format((float) $tx->total_deduction, 2) }}</td>
                    <td class="num">₹{{ number_format((float) $tx->net_settlement_amount, 2) }}</td>
                    <td>{{ $tx->settlement_id ?? '—' }}</td>
                    <td>{{ ucfirst((string) $tx->reconciliation_status) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" style="text-align: center;">No Razorpay transactions match the selected filters.</td>
                </tr>
            @endforelse
            <tr class="tot">
                <td colspan="3">TOTAL ({{ $transactions->count() }} transactions)</td>
                <td class="num">₹{{ number_format($summary['total_customer_payments'], 2) }}</td>
                <td class="num">₹{{ number_format($summary['total_gateway_fee'], 2) }}</td>
                <td class="num">₹{{ number_format($summary['total_gateway_tax'], 2) }}</td>
                <td class="num">₹{{ number_format($summary['total_gateway_deductions'], 2) }}</td>
                <td class="num">₹{{ number_format($summary['total_net_settlement'], 2) }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
