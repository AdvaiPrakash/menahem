<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Barcode Labels — {{ $product->name }}</title>
    <style>
        @page {
            margin: {{ $marginMm }}mm;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            margin: 0;
            padding: 0;
            color: #171717;
        }
        table.sheet {
            width: 100%;
            border-collapse: separate;
            border-spacing: {{ $gapMm }}mm;
        }
        td.label-cell {
            border: 1px solid #d4d4d4;
            padding: {{ $size === 'small' ? '2mm' : ($size === 'large' ? '4mm' : '3mm') }};
            text-align: center;
            vertical-align: middle;
            width: {{ $size === 'small' ? '25%' : ($size === 'large' ? '50%' : '33.33%') }};
        }
        .brand {
            font-size: 7pt;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #737373;
            margin-bottom: 2px;
        }
        .name {
            font-size: {{ $size === 'small' ? '7.5pt' : ($size === 'large' ? '10pt' : '8.5pt') }};
            font-weight: bold;
            margin-bottom: 3px;
            line-height: 1.2;
        }
        .code {
            font-family: DejaVu Sans Mono, monospace;
            font-size: {{ $size === 'small' ? '7.5pt' : ($size === 'large' ? '9.5pt' : '8.5pt') }};
            font-weight: bold;
            margin-top: 2px;
        }
    </style>
</head>
<body>
    @php
        $cols = $size === 'small' ? 4 : ($size === 'large' ? 2 : 3);
        $rows = (int) ceil($qty / $cols);
        $rendered = 0;
    @endphp
    <table class="sheet">
        @for($r = 0; $r < $rows; $r++)
            <tr>
                @for($c = 0; $c < $cols; $c++)
                    @if($rendered < $qty)
                        <td class="label-cell">
                            <div class="brand">Menahem</div>
                            <div class="name">{{ \Illuminate\Support\Str::limit($product->name, 34) }}</div>
                            <div style="text-align: center; margin: 2px 0;">
                                <img src="{{ $barcodeDataUri }}" alt="Barcode {{ $barcodeValue }}" style="max-width: 100%; height: {{ $size === 'small' ? '30px' : ($size === 'large' ? '48px' : '38px') }}; display: inline-block;">
                            </div>
                            <div class="code">{{ $barcodeValue }}</div>
                        </td>
                        @php $rendered++; @endphp
                    @else
                        <td style="border: none;"></td>
                    @endif
                @endfor
            </tr>
        @endfor
    </table>
</body>
</html>
