<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Stock Management Report</title>
    <style>
        @page { margin: 14mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #111827; margin: 0; }
        .header { border-bottom: 2px solid #111827; padding-bottom: 10px; margin-bottom: 14px; display: table; width: 100%; }
        .header-left { display: table-cell; vertical-align: middle; }
        .header-right { display: table-cell; text-align: right; vertical-align: middle; font-size: 10px; color: #4b5563; }
        h1 { font-size: 16px; margin: 0 0 2px 0; text-transform: uppercase; letter-spacing: 1px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background: #111827; color: #ffffff; text-align: left; padding: 7px 6px; font-size: 9px; text-transform: uppercase; letter-spacing: 0.5px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 6px; font-size: 10px; }
        tr:nth-child(even) td { background: #f9fafb; }
        .num { text-align: right; }
        .badge { padding: 2px 5px; font-size: 9px; font-weight: bold; text-transform: uppercase; border: 1px solid #d1d5db; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-left">
            <h1>Menahem &ndash; Stock Management Report</h1>
            <div style="font-size: 10px; color: #4b5563;">
                @if($search || $statusFilter)
                    Filtered Report
                    @if($search) | Search: "{{ $search }}" @endif
                    @if($statusFilter) | Status: {{ strtoupper(str_replace('_', ' ', $statusFilter)) }} @endif
                @else
                    Complete Stock Inventory Report
                @endif
            </div>
        </div>
        <div class="header-right">
            <div><strong>Generated:</strong> {{ $generatedAt->format('d M Y, h:i A') }}</div>
            <div><strong>Total Products:</strong> {{ count($rows) }} | <strong>Total Units:</strong> {{ number_format($totalUnits) }}</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>SKU</th>
                <th>Product Name</th>
                <th>Category</th>
                <th>Subcategory</th>
                <th class="num">Stock Qty</th>
                <th class="num">Threshold</th>
                <th class="num">Sold</th>
                <th class="num">Price (INR)</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>#{{ $row['id'] }}</td>
                    <td>{{ $row['sku'] }}</td>
                    <td><strong>{{ $row['name'] }}</strong></td>
                    <td>{{ $row['category'] }}</td>
                    <td>{{ $row['subcategory'] }}</td>
                    <td class="num"><strong>{{ number_format($row['stock_quantity']) }}</strong></td>
                    <td class="num">{{ number_format($row['low_stock_threshold']) }}</td>
                    <td class="num">{{ number_format($row['sold_quantity']) }}</td>
                    <td class="num">{{ number_format($row['numeric_price'], 2) }}</td>
                    <td><span class="badge">{{ $row['status'] }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" style="text-align:center; padding: 20px; color: #6b7280;">No stock records found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
