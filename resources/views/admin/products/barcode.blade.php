<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barcode — {{ $product->name }}</title>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; margin: 24px; color: #171717; background: #f5f5f5; }
        .card { max-width: 340px; margin: 0 auto; background: #fff; border: 1px solid #d4d4d4; padding: 20px; text-align: center; }
        .brand { font-size: 10px; letter-spacing: 0.2em; text-transform: uppercase; color: #737373; margin-bottom: 6px; }
        .name { font-size: 14px; font-weight: 700; margin-bottom: 4px; }
        .price { font-size: 13px; font-weight: 700; margin-bottom: 12px; }
        .code { font-family: monospace; font-size: 12px; font-weight: 700; letter-spacing: 0.08em; margin-top: 4px; }
        .actions { margin-top: 18px; display: flex; gap: 8px; justify-content: center; }
        .btn { padding: 8px 16px; font-size: 12px; font-weight: 700; text-transform: uppercase; cursor: pointer; border: 1px solid #171717; background: #171717; color: #fff; text-decoration: none; }
        .btn-sec { background: #fff; color: #171717; }
        @media print { body { background: #fff; margin: 0; } .actions { display: none; } .card { border: none; } }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">Menahem</div>
        <div class="name">{{ $product->name }}</div>
        @if($product->numeric_price > 0)
            <div class="price">{{ $product->formatted_price }}</div>
        @endif
        <svg id="barcode"></svg>
        <div class="code">{{ $barcodeValue }}</div>
    </div>

    <div class="actions">
        <button type="button" class="btn" onclick="window.print()">Print Barcode</button>
        <a href="{{ route('admin.products.index') }}" class="btn btn-sec">Back</a>
    </div>

    <script>
        if (window.JsBarcode) {
            JsBarcode('#barcode', @json($barcodeValue), {
                format: 'CODE128',
                width: 2,
                height: 54,
                displayValue: false,
                margin: 4
            });
        }
    </script>
</body>
</html>
