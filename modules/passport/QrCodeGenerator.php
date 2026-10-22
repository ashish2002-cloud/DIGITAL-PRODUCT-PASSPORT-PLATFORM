<?php
/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG Generator (Byte Mode, ECC Level L, Versions 1-8)
 * Generates crisp, offline-capable, scannable QR SVGs without external HTTP calls.
 */

declare(strict_types=1);

class QrCodeGenerator
{
    private const VERSION_SPECS = [
        1 => ['size' => 21, 'blocks' => 1, 'dataCw' => 19, 'ecCw' => 7,  'align' => []],
        2 => ['size' => 25, 'blocks' => 1, 'dataCw' => 34, 'ecCw' => 10, 'align' => [6, 18]],
        3 => ['size' => 29, 'blocks' => 1, 'dataCw' => 55, 'ecCw' => 15, 'align' => [6, 22]],
        4 => ['size' => 33, 'blocks' => 1, 'dataCw' => 80, 'ecCw' => 20, 'align' => [6, 26]],
        5 => ['size' => 37, 'blocks' => 1, 'dataCw' => 108, 'ecCw' => 26, 'align' => [6, 30]],
        6 => ['size' => 41, 'blocks' => 2, 'dataCw' => 68, 'ecCw' => 18, 'align' => [6, 34]],
        7 => ['size' => 45, 'blocks' => 2, 'dataCw' => 78, 'ecCw' => 20, 'align' => [6, 22, 38]],
        8 => ['size' => 49, 'blocks' => 2, 'dataCw' => 97, 'ecCw' => 24, 'align' => [6, 24, 42]],
    ];

    public static function toSvg(string $text, int $pixelSize = 220, int $quietZone = 4): string
    {
        $matrix = self::encodeMatrix($text);
        $dim = count($matrix);
        $total = $dim + $quietZone * 2;

        $paths = [];
        for ($r = 0; $r < $dim; $r++) {
            for ($c = 0; $c < $dim; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $quietZone;
                    $y = $r + $quietZone;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }
        $d = implode('', $paths);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" width="' . $pixelSize . '" height="' . $pixelSize . '" shape-rendering="crispEdges" role="img" aria-label="Product Passport QR Code">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#0f172a"/>'
            . '</svg>';
    }

    public static function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        $version = null;
        foreach (self::VERSION_SPECS as $v => $spec) {
            $totalDataCw = $spec['blocks'] * $spec['dataCw'];
            // 4 bits mode + 8 bits length = 12 bits -> 2 bytes overhead (minus 4-bit terminator fits inside byte padding)
            if ($len + 2 <= $totalDataCw) {
                $version = $v;
                break;
            }
        }
        if ($version === null) {
            throw new InvalidArgumentException('QR payload exceeds supported length (max 192 bytes).');
        }

        $spec = self::VERSION_SPECS[$version];
        $totalDataCw = $spec['blocks'] * $spec['dataCw'];

        // Build bitstream: mode (0100), count (8 bits), data bytes, terminator, pad
        $bits = [];
        self::pushBits($bits, 0b0100, 4);
        self::pushBits($bits, $len, 8);
        foreach ($bytes as $b) {
            self::pushBits($bits, $b, 8);
        }
        $maxBits = $totalDataCw * 8;
        $termLen = min(4, $maxBits - count($bits));
        self::pushBits($bits, 0, $termLen);
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($bits) < $maxBits) {
            self::pushBits($bits, $padBytes[$padIdx % 2], 8);
            $padIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < $maxBits; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $val;
        }

        // Split into blocks & compute Reed-Solomon EC codewords
        $blocks = $spec['blocks'];
        $cwPerBlock = $spec['dataCw'];
        $ecPerBlock = $spec['ecCw'];
        $dataBlocks = [];
        $ecBlocks = [];
        for ($b = 0; $b < $blocks; $b++) {
            $slice = array_slice($dataCodewords, $b * $cwPerBlock, $cwPerBlock);
            $dataBlocks[] = $slice;
            $ecBlocks[] = self::reedSolomonRemainder($slice, $ecPerBlock);
        }

        // Interleave data and EC codewords
        $finalCodewords = [];
        for ($i = 0; $i < $cwPerBlock; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                $finalCodewords[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                $finalCodewords[] = $ecBlocks[$b][$i];
            }
        }

        $size = $spec['size'];
        $grid = array_fill(0, $size, array_fill(0, $size, null));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::placeFinder($grid, $isFunc, 0, 0, $size);
        self::placeFinder($grid, $isFunc, 0, $size - 7, $size);
        self::placeFinder($grid, $isFunc, $size - 7, 0, $size);

        // Alignment patterns
        $align = $spec['align'];
        $nAlign = count($align);
        for ($i = 0; $i < $nAlign; $i++) {
            for ($j = 0; $j < $nAlign; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $nAlign - 1) || ($i === $nAlign - 1 && $j === 0)) {
                    continue;
                }
                self::placeAlignment($grid, $isFunc, $align[$i], $align[$j]);
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2 === 0);
            $grid[6][$i] = $dark;
            $isFunc[6][$i] = true;
            $grid[$i][6] = $dark;
            $isFunc[$i][6] = true;
        }

        // Dark module
        $grid[$size - 8][8] = true;
        $isFunc[$size - 8][8] = true;

        // Reserve format info areas
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $isFunc[8][$i] = true;
                $isFunc[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunc[8][$size - 1 - $i] = true;
            if ($i < 7) {
                $isFunc[$size - 1 - $i][8] = true;
            }
        }

        // Version info for >= 7
        if ($version >= 7) {
            self::placeVersionInfo($grid, $isFunc, $version, $size);
        }

        // Place data bits in zigzag
        $dataBits = [];
        foreach ($finalCodewords as $cw) {
            self::pushBits($dataBits, $cw, 8);
        }
        $bitIdx = 0;
        $upward = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($rowOffset = 0; $rowOffset < $size; $rowOffset++) {
                $row = $upward ? ($size - 1 - $rowOffset) : $rowOffset;
                for ($dx = 0; $dx <= 1; $dx++) {
                    $c = $col - $dx;
                    if (!$isFunc[$row][$c]) {
                        $grid[$row][$c] = ($bitIdx < count($dataBits)) ? ($dataBits[$bitIdx] === 1) : false;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }

        // Evaluate all 8 masks and pick lowest penalty
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestGrid = $grid;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $grid;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (!$isFunc[$r][$c] && self::maskBit($mask, $r, $c)) {
                        $cand[$r][$c] = !$cand[$r][$c];
                    }
                }
            }
            self::placeFormatInfo($cand, $mask, $size);
            $score = self::penaltyScore($cand, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestGrid = $cand;
            }
        }

        return $bestGrid;
    }

    private static function pushBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hi = $a & 0x80;
            $a = ($a << 1) & 0xFF;
            if ($hi !== 0) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }
        return $res;
    }

    private static function reedSolomonRemainder(array $data, int $ecCount): array
    {
        // Build generator polynomial of degree ecCount
        $gen = [1];
        $root = 1;
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            for ($j = 0; $j < count($gen); $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= self::gfMul($gen[$j], $root);
            }
            $gen = $next;
            $root = self::gfMul($root, 2);
        }

        $rem = array_fill(0, $ecCount, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $rem[0];
            array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $ecCount; $i++) {
                $rem[$i] ^= self::gfMul($gen[$i + 1], $factor);
            }
        }
        return $rem;
    }

    private static function placeFinder(array &$grid, array &$isFunc, int $top, int $left, int $size): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $r = $top + $dy;
                $c = $left + $dx;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $dist = max(abs($dy - 3), abs($dx - 3));
                $grid[$r][$c] = ($dist !== 2 && $dist !== 4);
                $isFunc[$r][$c] = true;
            }
        }
    }

    private static function placeAlignment(array &$grid, array &$isFunc, int $cy, int $cx): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dy), abs($dx));
                $grid[$cy + $dy][$cx + $dx] = ($dist !== 1);
                $isFunc[$cy + $dy][$cx + $dx] = true;
            }
        }
    }

    private static function placeFormatInfo(array &$grid, int $mask, int $size): void
    {
        // ECC Level L = 01
        $data = (0b01 << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        for ($i = 0; $i <= 5; $i++) {
            $grid[8][$i] = (($bits >> (14 - $i)) & 1) === 1;
        }
        $grid[8][7] = (($bits >> 8) & 1) === 1;
        $grid[8][8] = (($bits >> 7) & 1) === 1;
        $grid[7][8] = (($bits >> 6) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $grid[5 - $i][8] = (($bits >> (5 - $i)) & 1) === 1;
        }

        for ($i = 0; $i <= 7; $i++) {
            $grid[8][$size - 1 - $i] = (($bits >> $i) & 1) === 1;
        }
        for ($i = 0; $i <= 6; $i++) {
            $grid[$size - 1 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }
    }

    private static function placeVersionInfo(array &$grid, array &$isFunc, int $version, int $size): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = intdiv($i, 3);
            $b = $size - 11 + ($i % 3);
            $grid[$a][$b] = $dark;
            $isFunc[$a][$b] = true;
            $grid[$b][$a] = $dark;
            $isFunc[$b][$a] = true;
        }
    }

    private static function maskBit(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => ($r + $c) % 2 === 0,
            1 => $r % 2 === 0,
            2 => $c % 3 === 0,
            3 => ($r + $c) % 3 === 0,
            4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
            5 => (($r * $c) % 2 + ($r * $c) % 3) === 0,
            6 => ((($r * $c) % 2 + ($r * $c) % 3) % 2) === 0,
            7 => ((($r + $c) % 2 + ($r * $c) % 3) % 2) === 0,
            default => false,
        };
    }

    private static function penaltyScore(array $grid, int $size): int
    {
        $score = 0;
        // Rule 1: horizontal & vertical runs >= 5
        for ($r = 0; $r < $size; $r++) {
            $run = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($grid[$r][$c] === $grid[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        for ($c = 0; $c < $size; $c++) {
            $run = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($grid[$r][$c] === $grid[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        // Rule 2: 2x2 blocks
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $grid[$r][$c];
                if ($grid[$r][$c + 1] === $v && $grid[$r + 1][$c] === $v && $grid[$r + 1][$c + 1] === $v) {
                    $score += 3;
                }
            }
        }
        return $score;
    }
}
