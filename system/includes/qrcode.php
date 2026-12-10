<?php
/**
 * Minimal self-contained QR Code generator (byte mode, error correction level M, versions 1–10).
 * Outputs SVG, so no external library or network access is required.
 * Based on the ISO/IEC 18004 algorithm.
 */
declare(strict_types=1);

final class QrCode
{
    // [ecc codewords per block, [[blocks, data codewords per block], ...]] for level M
    private const BLOCKS_M = [
        1  => [10, [[1, 16]]],
        2  => [16, [[1, 28]]],
        3  => [26, [[1, 44]]],
        4  => [18, [[2, 32]]],
        5  => [24, [[2, 43]]],
        6  => [16, [[4, 27]]],
        7  => [18, [[4, 31]]],
        8  => [22, [[2, 38], [2, 39]]],
        9  => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];
    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];
    private const REMAINDER_BITS = [1 => 0, 2 => 7, 3 => 7, 4 => 7, 5 => 7, 6 => 7, 7 => 0, 8 => 0, 9 => 0, 10 => 0];

    private int $version;
    private int $size;
    /** @var array<int, array<int, bool>> */
    private array $modules = [];
    /** @var array<int, array<int, bool>> */
    private array $isFunction = [];

    public static function svg(string $text, int $pixelSize = 200, string $dark = '#111827'): string
    {
        $qr = new self($text);
        return $qr->toSvg($pixelSize, $dark);
    }

    public static function png(string $text, int $scale = 6): string
    {
        $qr = new self($text);
        return $qr->toPng($scale);
    }

    public function __construct(string $text)
    {
        $data = array_values(unpack('C*', $text) ?: []);
        $len  = count($data);

        $this->version = 0;
        for ($v = 1; $v <= 10; $v++) {
            $capacityBits = $this->dataCodewords($v) * 8;
            $needed = 4 + ($v < 10 ? 8 : 16) + 8 * $len;
            if ($needed <= $capacityBits) {
                $this->version = $v;
                break;
            }
        }
        if ($this->version === 0) {
            throw new InvalidArgumentException('Text too long for QR code.');
        }
        $this->size = $this->version * 4 + 17;

        // Build the data bit stream
        $bits = [];
        $this->appendBits($bits, 0b0100, 4);
        $this->appendBits($bits, $len, $this->version < 10 ? 8 : 16);
        foreach ($data as $b) {
            $this->appendBits($bits, $b, 8);
        }
        $capacityBits = $this->dataCodewords($this->version) * 8;
        $this->appendBits($bits, 0, min(4, $capacityBits - count($bits)));
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $codewords[] = $byte;
        }
        for ($pad = 0xEC; count($codewords) < $this->dataCodewords($this->version); $pad ^= 0xEC ^ 0x11) {
            $codewords[] = $pad;
        }

        $all = $this->addEccAndInterleave($codewords);

        for ($y = 0; $y < $this->size; $y++) {
            $this->modules[$y]    = array_fill(0, $this->size, false);
            $this->isFunction[$y] = array_fill(0, $this->size, false);
        }
        $this->drawFunctionPatterns();
        $this->drawCodewords($all);

        // Choose the mask with the lowest penalty
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->applyMask($m);
            $this->drawFormatBits($m);
            $p = $this->penalty();
            if ($p < $bestPenalty) {
                $bestPenalty = $p;
                $bestMask = $m;
            }
            $this->applyMask($m); // undo (XOR)
        }
        $this->applyMask($bestMask);
        $this->drawFormatBits($bestMask);
    }

    private function dataCodewords(int $v): int
    {
        $n = 0;
        foreach (self::BLOCKS_M[$v][1] as [$count, $dc]) {
            $n += $count * $dc;
        }
        return $n;
    }

    private function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    /* ---------------- Reed–Solomon ---------------- */

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::gfMul($coef, $factor);
            }
        }
        return $result;
    }

    private function addEccAndInterleave(array $data): array
    {
        [$eccLen, $groups] = self::BLOCKS_M[$this->version];
        $divisor = self::rsDivisor($eccLen);
        $dataBlocks = [];
        $eccBlocks  = [];
        $k = 0;
        foreach ($groups as [$count, $dc]) {
            for ($b = 0; $b < $count; $b++) {
                $block = array_slice($data, $k, $dc);
                $k += $dc;
                $dataBlocks[] = $block;
                $eccBlocks[]  = self::rsRemainder($block, $divisor);
            }
        }
        $result = [];
        $maxData = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($dataBlocks as $block) {
                if ($i < count($block)) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccLen; $i++) {
            foreach ($eccBlocks as $block) {
                $result[] = $block[$i];
            }
        }
        return $result;
    }

    /* ---------------- Module drawing ---------------- */

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }
        $this->drawFinder(3, 3);
        $this->drawFinder($this->size - 4, 3);
        $this->drawFinder(3, $this->size - 4);

        $pos = self::ALIGN[$this->version];
        $n = count($pos);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                $this->drawAlignment($pos[$i], $pos[$j]);
            }
        }
        $this->drawFormatBits(0); // reserve area; real bits drawn after masking
        $this->drawVersion();
    }

    private function drawFinder(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $dist = max(abs($dx), abs($dy));
                    $this->setFunction($x, $y, $dist !== 2 && $dist !== 4);
                }
            }
        }
    }

    private function drawAlignment(int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunction($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (0 << 3) | $mask; // ECC level M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = fn(int $i): bool => (($bits >> $i) & 1) === 1;
        $s = $this->size;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($s - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $s - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $s - 8, true); // dark module
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }
        $rem = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($this->version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunction($a, $b, $dark);
            $this->setFunction($b, $a, $dark);
        }
    }

    private function drawCodewords(array $data): void
    {
        $totalBits = count($data) * 8;
        $i = 0;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $totalBits) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                    // Remaining (remainder) modules stay light.
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                switch ($mask) {
                    case 0: $inv = ($x + $y) % 2 === 0; break;
                    case 1: $inv = $y % 2 === 0; break;
                    case 2: $inv = $x % 3 === 0; break;
                    case 3: $inv = ($x + $y) % 3 === 0; break;
                    case 4: $inv = (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0; break;
                    case 5: $inv = ($x * $y) % 2 + ($x * $y) % 3 === 0; break;
                    case 6: $inv = (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0; break;
                    default: $inv = (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0; break;
                }
                if ($inv) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    private function penalty(): int
    {
        $s = $this->size;
        $p = 0;
        $lines = [];
        for ($y = 0; $y < $s; $y++) {
            $row = '';
            $col = '';
            for ($x = 0; $x < $s; $x++) {
                $row .= $this->modules[$y][$x] ? '1' : '0';
                $col .= $this->modules[$x][$y] ? '1' : '0';
            }
            $lines[] = $row;
            $lines[] = $col;
        }
        foreach ($lines as $line) {
            // Rule 1: runs of 5+ same-colour modules
            if (preg_match_all('/0{5,}|1{5,}/', $line, $m)) {
                foreach ($m[0] as $run) {
                    $p += 3 + strlen($run) - 5;
                }
            }
            // Rule 3: finder-like patterns
            $padded = '0000' . $line . '0000';
            $p += 40 * (substr_count($padded, '10111010000') + substr_count($padded, '00001011101'));
        }
        // Rule 2: 2x2 blocks
        $dark = 0;
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                $c = $this->modules[$y][$x];
                if ($c) {
                    $dark++;
                }
                if ($x < $s - 1 && $y < $s - 1 && $c === $this->modules[$y][$x + 1]
                    && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        // Rule 4: dark/light balance
        $total = $s * $s;
        $k = intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) - 1;
        $p += max(0, $k) * 10;
        return $p;
    }

    public function toSvg(int $pixelSize, string $dark): string
    {
        $border = 4;
        $dim = $this->size + $border * 2;
        $path = '';
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->modules[$y][$x]) {
                    $path .= 'M' . ($x + $border) . ',' . ($y + $border) . 'h1v1h-1z';
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $dim . ' ' . $dim . '" width="' . $pixelSize . '" height="' . $pixelSize
            . '" shape-rendering="crispEdges" role="img" aria-label="QR code">'
            . '<rect width="100%" height="100%" fill="#fff"/><path d="' . $path . '" fill="' . htmlspecialchars($dark, ENT_QUOTES) . '"/></svg>';
    }

    /**
     * Pure-PHP 8-bit grayscale PNG encoder (no GD required, uses zlib only).
     */
    public function toPng(int $scale = 6): string
    {
        $scale  = max(2, min(16, $scale));
        $border = 4;
        $dim    = ($this->size + $border * 2) * $scale;
        $raw    = '';
        for ($py = 0; $py < $dim; $py++) {
            $my = intdiv($py, $scale) - $border;
            $row = "\x00"; // PNG filter type 0 (None)
            for ($px = 0; $px < $dim; $px++) {
                $mx = intdiv($px, $scale) - $border;
                $isDark = ($my >= 0 && $my < $this->size && $mx >= 0 && $mx < $this->size && $this->modules[$my][$mx]);
                $row .= $isDark ? "\x11" : "\xFF";
            }
            $raw .= $row;
        }
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };
        $ihdr = pack('NNCCCCC', $dim, $dim, 8, 0, 0, 0, 0); // 8-bit grayscale
        $idat = gzcompress($raw, 6);
        return "\x89PNG\r\n\x1A\n" . $chunk('IHDR', $ihdr) . $chunk('IDAT', $idat) . $chunk('IEND', '');
    }
}
