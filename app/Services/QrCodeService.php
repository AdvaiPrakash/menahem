<?php

namespace App\Services;

/**
 * Pure-PHP ISO/IEC 18004 QR Code (Model 2, Byte mode, ECC Level M) SVG generator.
 */
class QrCodeService
{
    /**
     * Version capacities (total data codewords for ECC Level M, Versions 1..10).
     *
     * @var array<int, array{total_data: int, ecc_per_block: int, blocks: array<int, array{count: int, data: int}>, align: array<int, int>}>
     */
    private const VERSION_SPECS = [
        1 => ['total_data' => 16, 'ecc_per_block' => 10, 'blocks' => [['count' => 1, 'data' => 16]], 'align' => []],
        2 => ['total_data' => 28, 'ecc_per_block' => 16, 'blocks' => [['count' => 1, 'data' => 28]], 'align' => [6, 18]],
        3 => ['total_data' => 44, 'ecc_per_block' => 26, 'blocks' => [['count' => 1, 'data' => 44]], 'align' => [6, 22]],
        4 => ['total_data' => 64, 'ecc_per_block' => 18, 'blocks' => [['count' => 2, 'data' => 32]], 'align' => [6, 26]],
        5 => ['total_data' => 86, 'ecc_per_block' => 24, 'blocks' => [['count' => 2, 'data' => 43]], 'align' => [6, 30]],
        6 => ['total_data' => 108, 'ecc_per_block' => 16, 'blocks' => [['count' => 4, 'data' => 27]], 'align' => [6, 34]],
        7 => ['total_data' => 124, 'ecc_per_block' => 18, 'blocks' => [['count' => 4, 'data' => 31]], 'align' => [6, 22, 38]],
        8 => ['total_data' => 154, 'ecc_per_block' => 22, 'blocks' => [['count' => 2, 'data' => 38], ['count' => 2, 'data' => 39]], 'align' => [6, 24, 42]],
        9 => ['total_data' => 182, 'ecc_per_block' => 22, 'blocks' => [['count' => 3, 'data' => 36], ['count' => 2, 'data' => 37]], 'align' => [6, 26, 46]],
        10 => ['total_data' => 216, 'ecc_per_block' => 26, 'blocks' => [['count' => 4, 'data' => 43], ['count' => 1, 'data' => 44]], 'align' => [6, 28, 50]],
    ];

    /**
     * Format info strings for ECC Level M (00) + mask patterns 0..7 (already XORed with 101010000010010).
     *
     * @var array<int, int>
     */
    private const FORMAT_INFO_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /**
     * Generate a crisp inline SVG QR code for the given payload.
     */
    public function svg(string $payload, int $size = 160, int $quietZone = 2): string
    {
        $matrix = $this->encodeMatrix($payload);
        $dim = count($matrix);
        $fullDim = $dim + ($quietZone * 2);

        $paths = [];
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $px = $x + $quietZone;
                    $py = $y + $quietZone;
                    $paths[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }

        $pathData = implode('', $paths);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" shape-rendering="crispEdges" role="img" aria-label="QR Code"><rect width="100%%" height="100%%" fill="#ffffff"/><path d="%s" fill="#111111"/></svg>',
            $fullDim,
            $fullDim,
            $size,
            $size,
            $pathData
        );
    }

    /**
     * Build the QR code module matrix (0 = light, 1 = dark).
     *
     * @return array<int, array<int, int>>
     */
    public function encodeMatrix(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $byteLen = count($bytes);

        $version = $this->selectVersion($byteLen);
        $spec = self::VERSION_SPECS[$version];

        $dataCodewords = $this->buildDataCodewords($bytes, $version, $spec['total_data']);
        $finalCodewords = $this->interleaveBlocks($dataCodewords, $spec);

        $size = 17 + ($version * 4);
        $matrix = array_fill(0, $size, array_fill(0, $size, -1));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $this->placeFinderPatterns($matrix, $reserved, $size);
        $this->placeTimingPatterns($matrix, $reserved, $size);
        $this->placeAlignmentPatterns($matrix, $reserved, $spec['align']);
        $this->reserveFormatAndVersionAreas($matrix, $reserved, $size, $version);

        $this->placeDataBits($matrix, $reserved, $size, $finalCodewords);

        // Evaluate mask patterns 0..7 and pick lowest penalty
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $this->applyMask($matrix, $reserved, $size, $mask);
            $this->placeFormatInfo($candidate, $size, $mask);
            $penalty = $this->calculatePenalty($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        if ($version >= 7) {
            $this->placeVersionInfo($bestMatrix, $size, $version);
        }

        return $bestMatrix;
    }

    private function selectVersion(int $byteLen): int
    {
        foreach (self::VERSION_SPECS as $ver => $spec) {
            $headerBits = $ver <= 9 ? 12 : 20; // 4-bit mode + 8/16-bit count
            $availableBytes = (int) floor((($spec['total_data'] * 8) - $headerBits) / 8);
            if ($byteLen <= $availableBytes) {
                return $ver;
            }
        }

        return 10;
    }

    /**
     * @param  array<int, int>  $bytes
     * @return array<int, int>
     */
    private function buildDataCodewords(array $bytes, int $version, int $totalDataCodewords): array
    {
        $bits = [];
        // Mode: Byte (0100)
        $this->appendBits($bits, 0b0100, 4);
        // Character count indicator
        $countBits = $version <= 9 ? 8 : 16;
        $maxBytes = (int) floor((($totalDataCodewords * 8) - 4 - $countBits) / 8);
        $bytes = array_slice($bytes, 0, $maxBytes);
        $this->appendBits($bits, count($bytes), $countBits);

        foreach ($bytes as $b) {
            $this->appendBits($bits, $b, 8);
        }

        // Terminator (up to 4 zeros)
        $maxBits = $totalDataCodewords * 8;
        $terminatorLen = min(4, $maxBits - count($bits));
        if ($terminatorLen > 0) {
            $this->appendBits($bits, 0, $terminatorLen);
        }

        // Pad to byte boundary
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        $bitCount = count($bits);
        for ($i = 0; $i < $bitCount; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $codewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $totalDataCodewords) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        return $codewords;
    }

    /**
     * @param  array<int, int>  $bits
     */
    private function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /**
     * @param  array<int, int>  $dataCodewords
     * @param  array{total_data: int, ecc_per_block: int, blocks: array<int, array{count: int, data: int}>, align: array<int, int>}  $spec
     * @return array<int, int>
     */
    private function interleaveBlocks(array $dataCodewords, array $spec): array
    {
        $dataBlocks = [];
        $eccBlocks = [];
        $offset = 0;
        $eccLen = $spec['ecc_per_block'];

        foreach ($spec['blocks'] as $group) {
            for ($i = 0; $i < $group['count']; $i++) {
                $block = array_slice($dataCodewords, $offset, $group['data']);
                $offset += $group['data'];
                $dataBlocks[] = $block;
                $eccBlocks[] = $this->computeReedSolomon($block, $eccLen);
            }
        }

        $result = [];
        $maxDataLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $eccLen; $i++) {
            foreach ($eccBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private function computeReedSolomon(array $data, int $eccCount): array
    {
        $gen = $this->rsGeneratorPoly($eccCount);
        $res = array_merge($data, array_fill(0, $eccCount, 0));

        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $factor = $res[$i];
            if ($factor !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $res[$i + $j] ^= $this->gfMul($gen[$j], $factor);
                }
            }
        }

        return array_slice($res, $dataLen);
    }

    /**
     * @return array<int, int>
     */
    private function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $alpha = $this->gfPow(2, $i);
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j] ^= $poly[$j];
                $next[$j + 1] ^= $this->gfMul($poly[$j], $alpha);
            }
            $poly = $next;
        }

        return $poly;
    }

    private function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hiBit = $a & 0x80;
            $a = ($a << 1) & 0xFF;
            if ($hiBit !== 0) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }

        return $res;
    }

    private function gfPow(int $base, int $exp): int
    {
        $res = 1;
        for ($i = 0; $i < $exp; $i++) {
            $res = $this->gfMul($res, $base);
        }

        return $res;
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function placeFinderPatterns(array &$matrix, array &$reserved, int $size): void
    {
        $positions = [[0, 0], [$size - 7, 0], [0, $size - 7]];
        foreach ($positions as [$ox, $oy]) {
            for ($y = -1; $y <= 7; $y++) {
                for ($x = -1; $x <= 7; $x++) {
                    $px = $ox + $x;
                    $py = $oy + $y;
                    if ($px < 0 || $py < 0 || $px >= $size || $py >= $size) {
                        continue;
                    }
                    $isDark = ($x >= 0 && $x <= 6 && $y >= 0 && $y <= 6)
                        && ($x === 0 || $x === 6 || $y === 0 || $y === 6 || ($x >= 2 && $x <= 4 && $y >= 2 && $y <= 4));
                    $matrix[$py][$px] = $isDark ? 1 : 0;
                    $reserved[$py][$px] = true;
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function placeTimingPatterns(array &$matrix, array &$reserved, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (! $reserved[6][$i]) {
                $matrix[6][$i] = $bit;
                $reserved[6][$i] = true;
            }
            if (! $reserved[$i][6]) {
                $matrix[$i][6] = $bit;
                $reserved[$i][6] = true;
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @param  array<int, int>  $centers
     */
    private function placeAlignmentPatterns(array &$matrix, array &$reserved, array $centers): void
    {
        foreach ($centers as $cy) {
            foreach ($centers as $cx) {
                if ($reserved[$cy][$cx]) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $isDark = max(abs($dx), abs($dy)) === 2 || ($dx === 0 && $dy === 0);
                        $matrix[$cy + $dy][$cx + $dx] = $isDark ? 1 : 0;
                        $reserved[$cy + $dy][$cx + $dx] = true;
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function reserveFormatAndVersionAreas(array &$matrix, array &$reserved, int $size, int $version): void
    {
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i] = true;
            $reserved[$size - 1 - $i][8] = true;
        }
        // Dark module
        $matrix[$size - 8][8] = 1;
        $reserved[$size - 8][8] = true;

        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $reserved[$i][$size - 11 + $j] = true;
                    $reserved[$size - 11 + $j][$i] = true;
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @param  array<int, int>  $codewords
     */
    private function placeDataBits(array &$matrix, array $reserved, int $size, array $codewords): void
    {
        $bits = [];
        foreach ($codewords as $cw) {
            $this->appendBits($bits, $cw, 8);
        }

        $bitIdx = 0;
        $totalBits = count($bits);
        $up = true;

        for ($x = $size - 1; $x >= 1; $x -= 2) {
            if ($x === 6) {
                $x--;
            }

            for ($i = 0; $i < $size; $i++) {
                $y = $up ? ($size - 1 - $i) : $i;
                for ($dx = 0; $dx <= 1; $dx++) {
                    $col = $x - $dx;
                    if (! $reserved[$y][$col]) {
                        $matrix[$y][$col] = $bitIdx < $totalBits ? $bits[$bitIdx++] : 0;
                    }
                }
            }
            $up = ! $up;
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @param  array<int, array<int, bool>>  $reserved
     * @return array<int, array<int, int>>
     */
    private function applyMask(array $matrix, array $reserved, int $size, int $mask): array
    {
        $out = $matrix;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($reserved[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($x + $y) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($x + $y) % 3) === 0,
                    4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                    5 => (($x * $y) % 2) + (($x * $y) % 3) === 0,
                    6 => (((($x * $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    7 => (((($x + $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$y][$x] ^= 1;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     */
    private function placeFormatInfo(array &$matrix, int $size, int $mask): void
    {
        $info = self::FORMAT_INFO_M[$mask];

        for ($i = 0; $i <= 5; $i++) {
            $bit = ($info >> $i) & 1;
            $matrix[8][$i] = $bit;
            $matrix[$size - 1 - $i][8] = $bit;
        }

        $matrix[8][7] = ($info >> 6) & 1;
        $matrix[$size - 7][8] = ($info >> 6) & 1;

        $matrix[8][8] = ($info >> 7) & 1;
        $matrix[8][$size - 8] = ($info >> 7) & 1;

        $matrix[7][8] = ($info >> 8) & 1;
        $matrix[8][$size - 7] = ($info >> 8) & 1;

        for ($i = 9; $i < 15; $i++) {
            $bit = ($info >> $i) & 1;
            $matrix[14 - $i][8] = $bit;
            $matrix[8][$size - 15 + $i] = $bit;
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     */
    private function placeVersionInfo(array &$matrix, int $size, int $version): void
    {
        $versionBits = [
            7 => 0x07C94,
            8 => 0x085BC,
            9 => 0x09A99,
            10 => 0x0A4D3,
        ];
        $bits = $versionBits[$version] ?? 0;

        for ($i = 0; $i < 18; $i++) {
            $bit = ($bits >> $i) & 1;
            $a = intdiv($i, 3);
            $b = $size - 11 + ($i % 3);
            $matrix[$a][$b] = $bit;
            $matrix[$b][$a] = $bit;
        }
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     */
    private function calculatePenalty(array $matrix, int $size): int
    {
        $penalty = 0;

        // Rule 1: 5+ consecutive same-color modules in row/col
        for ($y = 0; $y < $size; $y++) {
            $run = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($matrix[$y][$x] === $matrix[$y][$x - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $penalty += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $penalty += 3 + ($run - 5);
            }
        }

        for ($x = 0; $x < $size; $x++) {
            $run = 1;
            for ($y = 1; $y < $size; $y++) {
                if ($matrix[$y][$x] === $matrix[$y - 1][$x]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $penalty += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $penalty += 3 + ($run - 5);
            }
        }

        // Rule 2: 2x2 blocks of same color
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $matrix[$y][$x];
                if ($c === $matrix[$y][$x + 1] && $c === $matrix[$y + 1][$x] && $c === $matrix[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        return $penalty;
    }
}
