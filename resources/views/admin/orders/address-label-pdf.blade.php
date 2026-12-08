<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Address Label - {{ $order->order_number }}</title>
    <style>
        @page { margin: 18mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #111827; font-size: 13px; margin: 0; padding: 0; }
        .label-box { border: 2px solid #111827; padding: 20px; width: 100%; box-sizing: border-box; }
        .header { border-bottom: 2px solid #111827; padding-bottom: 12px; margin-bottom: 16px; display: table; width: 100%; }
        .header-left { display: table-cell; vertical-align: middle; }
        .header-right { display: table-cell; text-align: right; vertical-align: middle; font-size: 12px; }
        .brand { font-size: 20px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; }
        .section { border: 1px solid #9ca3af; padding: 14px 16px; margin-bottom: 16px; }
        .section-to { border: 2px solid #111827; background: #f9fafb; padding: 16px; margin-bottom: 16px; }
        .section-label { font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 1.5px; color: #4b5563; margin-bottom: 6px; }
        .name { font-size: 16px; font-weight: bold; margin-bottom: 4px; color: #000; }
        .to-name { font-size: 18px; font-weight: bold; margin-bottom: 6px; color: #000; }
        .line { line-height: 1.5; margin-bottom: 2px; }
        .pincode-row { margin-top: 8px; font-weight: bold; font-size: 14px; }
        .footer-meta { font-size: 11px; color: #4b5563; border-top: 1px dashed #9ca3af; padding-top: 10px; }
    </style>
</head>
<body>
    <div class="label-box">
        <div class="header">
            <div class="header-left">
                <div class="brand">{{ $from['name'] }}</div>
                <div style="font-size: 11px; color: #4b5563;">COURIER SHIPPING ADDRESS LABEL</div>
            </div>
            <div class="header-right">
                <div><strong>Order #:</strong> {{ $order->order_number }}</div>
                <div><strong>Date:</strong> {{ $order->created_at?->format('d M Y') }}</div>
                <div><strong>Payment:</strong> {{ strtoupper($order->payment_status ?? 'PENDING') }}</div>
            </div>
        </div>

        <div class="section-to">
            <div class="section-label">TO ADDRESS &ndash; CUSTOMER (DELIVER TO)</div>
            <div class="to-name">{{ $to['name'] }}</div>
            @if(!empty($to['address']))
                <div class="line">{{ $to['address'] }}</div>
            @endif
            <div class="line">
                {{ collect([$to['city'], $to['state'], $to['country']])->filter()->implode(', ') }}
            </div>
            <div class="pincode-row">
                PIN / Postal Code: {{ $to['pincode'] ?: 'N/A' }}
            </div>
            @if(!empty($to['phone']))
                <div class="line" style="margin-top: 4px;"><strong>Phone:</strong> {{ $to['phone'] }}</div>
            @endif
        </div>

        <div class="section">
            <div class="section-label">FROM ADDRESS &ndash; SENDER</div>
            <div class="name">{{ $from['name'] }}</div>
            <div class="line">{!! nl2br(e($from['address'])) !!}</div>
            <div class="line" style="margin-top: 4px;"><strong>PIN Code:</strong> {{ $from['pincode'] }}</div>
            <div class="line"><strong>Phone:</strong> {{ $from['phone'] }}</div>
        </div>

        <div class="footer-meta">
            <strong>Items:</strong> {{ $order->items->sum('quantity') }} item(s)
            &nbsp;|&nbsp;
            <strong>Order Total:</strong> INR {{ number_format((float) $order->grand_total, 2) }}
        </div>
    </div>
</body>
</html>
