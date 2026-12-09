<?php

namespace App\Services;

/**
 * Pure-PHP Code 128-B SVG barcode generator for crisp, offline-safe HTML & DomPDF rendering.
 */
class Code128BarcodeSvg
{
    /**
     * Code 128 patterns (indices 0..106) where digits represent alternating bar/space widths.
     */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /**
     * Render a Code 128-B barcode as an inline SVG string.
     */
    public static function render(string $text, int $height = 44, float $moduleWidth = 1.4): string
    {
        $sanitized = preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
        if ($sanitized === '') {
            $sanitized = '0000';
        }

        // Start Code B (104)
        $codes = [104];
        $checksum = 104;

        $len = strlen($sanitized);
        for ($i = 0; $i < $len; $i++) {
            $val = ord($sanitized[$i]) - 32;
            $codes[] = $val;
            $checksum += $val * ($i + 1);
        }

        $codes[] = $checksum % 103;
        $codes[] = 106; // Stop

        $quietZone = 10;
        $x = $quietZone;
        $rects = [];

        foreach ($codes as $code) {
            $pattern = self::PATTERNS[$code] ?? self::PATTERNS[0];
            $pLen = strlen($pattern);
            for ($j = 0; $j < $pLen; $j++) {
                $w = ((int) $pattern[$j]) * $moduleWidth;
                if ($j % 2 === 0) {
                    $rects[] = sprintf(
                        '<rect x="%.2f" y="0" width="%.2f" height="%d" fill="#000000"/>',
                        $x,
                        $w,
                        $height
                    );
                }
                $x += $w;
            }
        }

        $totalWidth = $x + $quietZone;

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %.2f %d" width="%.2f" height="%d" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Barcode %s">%s</svg>',
            $totalWidth,
            $height,
            $totalWidth,
            $height,
            htmlspecialchars($sanitized, ENT_QUOTES, 'UTF-8'),
            implode('', $rects)
        );
    }
}
