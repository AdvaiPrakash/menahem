<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Address Label - {{ $order->order_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm; }
        body { font-family: Arial, Helvetica, sans-serif; color: #111827; background: #f3f4f6; margin: 0; padding: 24px; }
        .toolbar { max-width: 720px; margin: 0 auto 16px auto; display: flex; gap: 10px; justify-content: flex-end; }
        .btn { padding: 9px 16px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; cursor: pointer; text-decoration: none; border: 1px solid #111827; }
        .btn-primary { background: #111827; color: #fff; }
        .btn-secondary { background: #fff; color: #111827; }
        .sheet { max-width: 720px; margin: 0 auto; background: #fff; padding: 28px; border: 2px solid #111827; box-sizing: border-box; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111827; padding-bottom: 14px; margin-bottom: 20px; }
        .brand { font-size: 22px; font-weight: 800; letter-spacing: 2px; text-transform: uppercase; }
        .sub { font-size: 11px; color: #4b5563; margin-top: 2px; }
        .meta { text-align: right; font-size: 12px; line-height: 1.5; }
        .box-to { border: 2px solid #111827; background: #f9fafb; padding: 18px; margin-bottom: 18px; }
        .box-from { border: 1px solid #9ca3af; padding: 16px; margin-bottom: 18px; }
        .label-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; color: #4b5563; margin-bottom: 8px; }
        .to-name { font-size: 20px; font-weight: 700; margin-bottom: 6px; }
        .from-name { font-size: 16px; font-weight: 700; margin-bottom: 4px; }
        .line { font-size: 14px; line-height: 1.55; }
        .pin { margin-top: 8px; font-size: 15px; font-weight: 700; }
        .footer { border-top: 1px dashed #9ca3af; padding-top: 10px; font-size: 12px; color: #4b5563; display: flex; justify-content: space-between; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { max-width: 100%; border: 2px solid #111827; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-secondary">&larr; Back to Order</a>
        <a href="{{ route('admin.orders.address-label', $order) }}" class="btn btn-secondary">Download PDF</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Print Address Label</button>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <div class="brand">{{ $from['name'] }}</div>
                <div class="sub">COURIER SHIPPING ADDRESS LABEL</div>
            </div>
            <div class="meta">
                <div><strong>Order #:</strong> {{ $order->order_number }}</div>
                <div><strong>Date:</strong> {{ $order->created_at?->format('d M Y') }}</div>
                <div><strong>Payment:</strong> {{ strtoupper($order->payment_status ?? 'PENDING') }}</div>
            </div>
        </div>

        <div class="box-to">
            <div class="label-title">TO ADDRESS &ndash; Customer</div>
            <div class="to-name">{{ $to['name'] }}</div>
            @if(!empty($to['address']))
                <div class="line">{{ $to['address'] }}</div>
            @endif
            <div class="line">{{ collect([$to['city'], $to['state'], $to['country']])->filter()->implode(', ') }}</div>
            <div class="pin">PIN / Postal Code: {{ $to['pincode'] ?: 'N/A' }}</div>
            @if(!empty($to['phone']))
                <div class="line" style="margin-top: 4px;"><strong>Phone:</strong> {{ $to['phone'] }}</div>
            @endif
        </div>

        <div class="box-from">
            <div class="label-title">FROM ADDRESS &ndash; Sender</div>
            <div class="from-name">{{ $from['name'] }}</div>
            <div class="line">{!! nl2br(e($from['address'])) !!}</div>
            <div class="line" style="margin-top: 6px;"><strong>PIN Code:</strong> {{ $from['pincode'] }}</div>
            <div class="line"><strong>Phone:</strong> {{ $from['phone'] }}</div>
        </div>

        <div class="footer">
            <span><strong>Items:</strong> {{ $order->items->sum('quantity') }} item(s)</span>
            <span><strong>Order Total:</strong> ₹{{ number_format((float) $order->grand_total, 2) }}</span>
        </div>
    </div>
</body>
</html>
