<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barcode Labels ({{ $qty }}x) — {{ $product->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 20px;
            color: #171717;
            background: #f5f5f5;
        }
        .toolbar {
            max-width: 960px;
            margin: 0 auto 20px;
            background: #ffffff;
            border: 1px solid #d4d4d4;
            padding: 14px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
        }
        .toolbar-fields {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
        }
        .field label {
            display: block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #525252;
            margin-bottom: 4px;
        }
        .field input, .field select {
            padding: 6px 10px;
            font-size: 12px;
            border: 1px solid #a3a3a3;
            background: #fff;
            color: #171717;
        }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            padding: 8px 14px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            cursor: pointer;
            border: 1px solid #171717;
            background: #171717;
            color: #fff;
            text-decoration: none;
            display: inline-block;
        }
        .btn-sec { background: #fff; color: #171717; }
        .sheet {
            max-width: 960px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #d4d4d4;
            padding: {{ $marginMm }}mm;
        }
        .labels-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax({{ $size === 'small' ? '38mm' : ($size === 'large' ? '64mm' : '48mm') }}, 1fr));
            gap: {{ $gapMm }}mm;
        }
        .label-card {
            border: 1px dashed #d4d4d4;
            padding: {{ $size === 'small' ? '2mm' : ($size === 'large' ? '4mm' : '3mm') }};
            text-align: center;
            background: #fff;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .brand {
            font-size: 8px;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #737373;
            margin-bottom: 2px;
        }
        .name {
            font-size: {{ $size === 'small' ? '9px' : ($size === 'large' ? '12px' : '10px') }};
            font-weight: 700;
            line-height: 1.25;
            margin-bottom: 4px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .svg-wrap {
            width: 100%;
            overflow: hidden;
            margin: 2px 0;
        }
        .code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: {{ $size === 'small' ? '9px' : ($size === 'large' ? '11px' : '10px') }};
            font-weight: 700;
            letter-spacing: 0.06em;
            margin-top: 2px;
        }
        @page {
            margin: {{ $marginMm }}mm;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; padding: 0; max-width: none; }
            .label-card { border-color: #e5e5e5; }
        }
    </style>
</head>
<body>
    <form method="GET" action="{{ route('admin.products.barcode', $product) }}" class="toolbar">
        <div class="toolbar-fields">
            <div class="field">
                <label for="qty">Quantity</label>
                <input id="qty" type="number" name="qty" min="1" max="500" value="{{ $qty }}" style="width: 78px;">
            </div>
            <div class="field">
                <label for="size">Label Size</label>
                <select id="size" name="size">
                    <option value="small" @selected($size === 'small')>Small (38mm)</option>
                    <option value="medium" @selected($size === 'medium')>Medium (48mm)</option>
                    <option value="large" @selected($size === 'large')>Large (64mm)</option>
                </select>
            </div>
            <div class="field">
                <label for="margin">Margin (mm)</label>
                <input id="margin" type="number" name="margin" min="0" max="15" value="{{ $marginMm }}" style="width: 72px;">
            </div>
            <div class="field">
                <label for="gap">Spacing (mm)</label>
                <input id="gap" type="number" name="gap" min="1" max="15" value="{{ $gapMm }}" style="width: 72px;">
            </div>
            <button type="submit" class="btn btn-sec">Update Preview</button>
        </div>

        <div class="actions">
            <button type="button" class="btn" onclick="window.print()">Print {{ $qty }} Label{{ $qty > 1 ? 's' : '' }}</button>
            <a href="{{ route('admin.products.barcode.pdf', ['product' => $product, 'qty' => $qty, 'size' => $size, 'margin' => $marginMm, 'gap' => $gapMm]) }}" class="btn btn-sec">Download PDF</a>
            <a href="{{ route('admin.products.index') }}" class="btn btn-sec">Back</a>
        </div>
    </form>

    <div class="sheet">
        <div class="labels-grid">
            @for($i = 0; $i < $qty; $i++)
                <div class="label-card">
                    <div class="brand">Menahem</div>
                    <div class="name" title="{{ $product->name }}">{{ $product->name }}</div>
                    <div class="svg-wrap">{!! $barcodeSvg !!}</div>
                    <div class="code">{{ $barcodeValue }}</div>
                </div>
            @endfor
        </div>
    </div>
</body>
</html>
