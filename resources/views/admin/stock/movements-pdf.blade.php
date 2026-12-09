<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Stock Movement History Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #171717; margin: 18px; }
        h1 { font-size: 16px; margin: 0 0 4px 0; text-transform: uppercase; letter-spacing: 0.05em; }
        .meta { font-size: 9px; color: #525252; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d4d4d4; padding: 5px 7px; text-align: left; }
        th { background: #f5f5f5; font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.04em; color: #404040; }
        .num { text-align: right; }
        .ctr { text-align: center; }
        .pos { color: #047857; font-weight: bold; }
        .neg { color: #be123c; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Menahem — Stock Movement History Report</h1>
    <div class="meta">
        Generated: {{ $generatedAt->format('d M Y, h:i A') }}
        &nbsp;|&nbsp; Total Records: {{ $movements->count() }}
        @if($search) &nbsp;|&nbsp; Search: "{{ $search }}" @endif
        @if($typeFilter) &nbsp;|&nbsp; Type: {{ strtoupper(str_replace('_', ' ', $typeFilter)) }} @endif
    </div>

    <table>
        <thead>
            <tr>
                <th>Date &amp; Time</th>
                <th>Product Name</th>
                <th>SKU</th>
                <th>Movement Type</th>
                <th class="ctr">Previous</th>
                <th class="ctr">Change</th>
                <th class="ctr">Updated</th>
                <th>Attributed To</th>
                <th>Reason / Ref</th>
            </tr>
        </thead>
        <tbody>
            @forelse($movements as $m)
                <tr>
                    <td>{{ $m->created_at ? $m->created_at->format('d M Y, h:i A') : '' }}</td>
                    <td><strong>{{ $m->product ? $m->product->name : 'Deleted Product' }}</strong></td>
                    <td>{{ $m->product?->sku ?? '—' }}</td>
                    <td>{{ strtoupper(str_replace('_', ' ', (string) $m->movement_type)) }}</td>
                    <td class="ctr">{{ $m->previous_quantity }}</td>
                    <td class="ctr {{ $m->quantity_changed > 0 ? 'pos' : ($m->quantity_changed < 0 ? 'neg' : '') }}">
                        {{ $m->quantity_changed > 0 ? '+'.$m->quantity_changed : $m->quantity_changed }}
                    </td>
                    <td class="ctr"><strong>{{ $m->updated_quantity }}</strong></td>
                    <td>
                        @if($m->user)
                            {{ $m->user->name }} ({{ ucfirst($m->user->role->value ?? 'Staff') }})
                        @elseif($m->order)
                            Order #{{ $m->order->order_number }}
                        @else
                            System
                        @endif
                    </td>
                    <td>{{ $m->reason ?: '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="ctr">No stock movements match the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
