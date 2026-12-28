<?php

/*
 * QR encoding ported from chillerlan/php-qrcode 5.0.5
 * (MIT License, Copyright 2015 Smiley / smiley@chillerlan.net).
 * Capacity, block, alignment, format, and version tables are ISO/IEC 18004
 * spec data. The Reed-Solomon codec is standard GF(256) arithmetic in the
 * style of the ZXing-derived approach (Apache License 2.0).
 */

declare(strict_types=1);

namespace ZanHosting\ZanQR;

use InvalidArgumentException;
use ZanHosting\ZanQR\_dto\QrMatrix;
use ZanHosting\ZanQR\_dto\QrOptions;
use ZanHosting\ZanQR\_enum\QrEccLevel;
use ZanHosting\ZanQR\_enum\QrModuleStyle;
use ZanHosting\ZanQR\_enum\QrModuleType;
use function abs;
use function array_column;
use function array_fill;
use function array_shift;
use function count;
use function htmlspecialchars;
use function implode;
use function intdiv;
use function max;
use function min;
use function ord;
use function sprintf;
use function strlen;
use const ENT_QUOTES;
use const PHP_INT_MAX;

/**
 * A QR Code encoder (byte mode, no reader).
 * Encodes UTF-8 byte strings into a version 1-40 matrix with automatic
 * version and mask selection, and renders SVG. Module roles are preserved
 * in QrMatrix so future styles (rounded dots, per-pattern styling, center
 * logos) plug into the renderer without touching the encoder.
 */
final class ZanQR
{
    private const int MODE_BYTE = 0b0100;
    private const int MODE_TERMINATOR = 0b0000;
    private const int PAD_EVEN = 0b11101100;
    private const int PAD_ODD = 0b00010001;
    private const int MASK_AUTO = -1;

    /** Character-count indicator bits for byte mode at versions 1-9, 10-26, 27-40. */
    private const array BYTE_COUNT_BITS = [8, 16, 16];

    /** Data capacity in bits per version, columns L M Q H. */
    private const array MAX_BITS = [
        [0,     0,     0,     0],
        [152,   128,   104,   72],
        [272,   224,   176,   128],
        [440,   352,   272,   208],
        [640,   512,   384,   288],
        [864,   688,   496,   368],
        [1088,  864,   608,   480],
        [1248,  992,   704,   528],
        [1552,  1232,  880,   688],
        [1856,  1456,  1056,  800],
        [2192,  1728,  1232,  976],
        [2592,  2032,  1440,  1120],
        [2960,  2320,  1648,  1264],
        [3424,  2672,  1952,  1440],
        [3688,  2920,  2088,  1576],
        [4184,  3320,  2360,  1784],
        [4712,  3624,  2600,  2024],
        [5176,  4056,  2936,  2264],
        [5768,  4504,  3176,  2504],
        [6360,  5016,  3560,  2728],
        [6888,  5352,  3880,  3080],
        [7456,  5712,  4096,  3248],
        [8048,  6256,  4544,  3536],
        [8752,  6880,  4912,  3712],
        [9392,  7312,  5312,  4112],
        [10208, 8000,  5744,  4304],
        [10960, 8496,  6032,  4768],
        [11744, 9024,  6464,  5024],
        [12248, 9544,  6968,  5288],
        [13048, 10136, 7288,  5608],
        [13880, 10984, 7880,  5960],
        [14744, 11640, 8264,  6344],
        [15640, 12328, 8920,  6760],
        [16568, 13048, 9368,  7208],
        [17528, 13800, 9848,  7688],
        [18448, 14496, 10288, 7888],
        [19472, 15312, 10832, 8432],
        [20528, 15936, 11408, 8768],
        [21616, 16816, 12016, 9136],
        [22496, 17728, 12656, 9776],
        [23648, 18672, 13328, 10208],
    ];

    /** Total codewords per version. */
    private const array TOTAL_CODEWORDS = [
        0,
        26,
        44,
        70,
        100,
        134,
        172,
        196,
        242,
        292,
        346,
        404,
        466,
        532,
        581,
        655,
        733,
        815,
        901,
        991,
        1085,
        1156,
        1258,
        1364,
        1474,
        1588,
        1706,
        1828,
        1921,
        2051,
        2185,
        2323,
        2465,
        2611,
        2761,
        2876,
        3034,
        3196,
        3362,
        3532,
        3706,
    ];

    /**
     * Error-correction block structure per version, columns L M Q H.
     * Each entry is [eccCodewordsPerBlock, [[blockCount, dataCodewords], ...]].
     */
    private const array RS_BLOCKS = [
        [],
        [
            [7, [[1, 19], [0, 0]]],
            [10, [[1, 16], [0, 0]]],
            [13, [[1, 13], [0, 0]]],
            [17, [[1, 9], [0, 0]]],
        ],
        [
            [10, [[1, 34], [0, 0]]],
            [16, [[1, 28], [0, 0]]],
            [22, [[1, 22], [0, 0]]],
            [28, [[1, 16], [0, 0]]],
        ],
        [
            [15, [[1, 55], [0, 0]]],
            [26, [[1, 44], [0, 0]]],
            [18, [[2, 17], [0, 0]]],
            [22, [[2, 13], [0, 0]]],
        ],
        [
            [20, [[1, 80], [0, 0]]],
            [18, [[2, 32], [0, 0]]],
            [26, [[2, 24], [0, 0]]],
            [16, [[4, 9], [0, 0]]],
        ],
        [
            [26, [[1, 108], [0, 0]]],
            [24, [[2, 43], [0, 0]]],
            [18, [[2, 15], [2, 16]]],
            [22, [[2, 11], [2, 12]]],
        ],
        [
            [18, [[2, 68], [0, 0]]],
            [16, [[4, 27], [0, 0]]],
            [24, [[4, 19], [0, 0]]],
            [28, [[4, 15], [0, 0]]],
        ],
        [
            [20, [[2, 78], [0, 0]]],
            [18, [[4, 31], [0, 0]]],
            [18, [[2, 14], [4, 15]]],
            [26, [[4, 13], [1, 14]]],
        ],
        [
            [24, [[2, 97], [0, 0]]],
            [22, [[2, 38], [2, 39]]],
            [22, [[4, 18], [2, 19]]],
            [26, [[4, 14], [2, 15]]],
        ],
        [
            [30, [[2, 116], [0, 0]]],
            [22, [[3, 36], [2, 37]]],
            [20, [[4, 16], [4, 17]]],
            [24, [[4, 12], [4, 13]]],
        ],
        [
            [18, [[2, 68], [2, 69]]],
            [26, [[4, 43], [1, 44]]],
            [24, [[6, 19], [2, 20]]],
            [28, [[6, 15], [2, 16]]],
        ],
        [
            [20, [[4, 81], [0, 0]]],
            [30, [[1, 50], [4, 51]]],
            [28, [[4, 22], [4, 23]]],
            [24, [[3, 12], [8, 13]]],
        ],
        [
            [24, [[2, 92], [2, 93]]],
            [22, [[6, 36], [2, 37]]],
            [26, [[4, 20], [6, 21]]],
            [28, [[7, 14], [4, 15]]],
        ],
        [
            [26, [[4, 107], [0, 0]]],
            [22, [[8, 37], [1, 38]]],
            [24, [[8, 20], [4, 21]]],
            [22, [[12, 11], [4, 12]]],
        ],
        [
            [30, [[3, 115], [1, 116]]],
            [24, [[4, 40], [5, 41]]],
            [20, [[11, 16], [5, 17]]],
            [24, [[11, 12], [5, 13]]],
        ],
        [
            [22, [[5, 87], [1, 88]]],
            [24, [[5, 41], [5, 42]]],
            [30, [[5, 24], [7, 25]]],
            [24, [[11, 12], [7, 13]]],
        ],
        [
            [24, [[5, 98], [1, 99]]],
            [28, [[7, 45], [3, 46]]],
            [24, [[15, 19], [2, 20]]],
            [30, [[3, 15], [13, 16]]],
        ],
        [
            [28, [[1, 107], [5, 108]]],
            [28, [[10, 46], [1, 47]]],
            [28, [[1, 22], [15, 23]]],
            [28, [[2, 14], [17, 15]]],
        ],
        [
            [30, [[5, 120], [1, 121]]],
            [26, [[9, 43], [4, 44]]],
            [28, [[17, 22], [1, 23]]],
            [28, [[2, 14], [19, 15]]],
        ],
        [
            [28, [[3, 113], [4, 114]]],
            [26, [[3, 44], [11, 45]]],
            [26, [[17, 21], [4, 22]]],
            [26, [[9, 13], [16, 14]]],
        ],
        [
            [28, [[3, 107], [5, 108]]],
            [26, [[3, 41], [13, 42]]],
            [30, [[15, 24], [5, 25]]],
            [28, [[15, 15], [10, 16]]],
        ],
        [
            [28, [[4, 116], [4, 117]]],
            [26, [[17, 42], [0, 0]]],
            [28, [[17, 22], [6, 23]]],
            [30, [[19, 16], [6, 17]]],
        ],
        [
            [28, [[2, 111], [7, 112]]],
            [28, [[17, 46], [0, 0]]],
            [30, [[7, 24], [16, 25]]],
            [24, [[34, 13], [0, 0]]],
        ],
        [
            [30, [[4, 121], [5, 122]]],
            [28, [[4, 47], [14, 48]]],
            [30, [[11, 24], [14, 25]]],
            [30, [[16, 15], [14, 16]]],
        ],
        [
            [30, [[6, 117], [4, 118]]],
            [28, [[6, 45], [14, 46]]],
            [30, [[11, 24], [16, 25]]],
            [30, [[30, 16], [2, 17]]],
        ],
        [
            [26, [[8, 106], [4, 107]]],
            [28, [[8, 47], [13, 48]]],
            [30, [[7, 24], [22, 25]]],
            [30, [[22, 15], [13, 16]]],
        ],
        [
            [28, [[10, 114], [2, 115]]],
            [28, [[19, 46], [4, 47]]],
            [28, [[28, 22], [6, 23]]],
            [30, [[33, 16], [4, 17]]],
        ],
        [
            [30, [[8, 122], [4, 123]]],
            [28, [[22, 45], [3, 46]]],
            [30, [[8, 23], [26, 24]]],
            [30, [[12, 15], [28, 16]]],
        ],
        [
            [30, [[3, 117], [10, 118]]],
            [28, [[3, 45], [23, 46]]],
            [30, [[4, 24], [31, 25]]],
            [30, [[11, 15], [31, 16]]],
        ],
        [
            [30, [[7, 116], [7, 117]]],
            [28, [[21, 45], [7, 46]]],
            [30, [[1, 23], [37, 24]]],
            [30, [[19, 15], [26, 16]]],
        ],
        [
            [30, [[5, 115], [10, 116]]],
            [28, [[19, 47], [10, 48]]],
            [30, [[15, 24], [25, 25]]],
            [30, [[23, 15], [25, 16]]],
        ],
        [
            [30, [[13, 115], [3, 116]]],
            [28, [[2, 46], [29, 47]]],
            [30, [[42, 24], [1, 25]]],
            [30, [[23, 15], [28, 16]]],
        ],
        [
            [30, [[17, 115], [0, 0]]],
            [28, [[10, 46], [23, 47]]],
            [30, [[10, 24], [35, 25]]],
            [30, [[19, 15], [35, 16]]],
        ],
        [
            [30, [[17, 115], [1, 116]]],
            [28, [[14, 46], [21, 47]]],
            [30, [[29, 24], [19, 25]]],
            [30, [[11, 15], [46, 16]]],
        ],
        [
            [30, [[13, 115], [6, 116]]],
            [28, [[14, 46], [23, 47]]],
            [30, [[44, 24], [7, 25]]],
            [30, [[59, 16], [1, 17]]],
        ],
        [
            [30, [[12, 121], [7, 122]]],
            [28, [[12, 47], [26, 48]]],
            [30, [[39, 24], [14, 25]]],
            [30, [[22, 15], [41, 16]]],
        ],
        [
            [30, [[6, 121], [14, 122]]],
            [28, [[6, 47], [34, 48]]],
            [30, [[46, 24], [10, 25]]],
            [30, [[2, 15], [64, 16]]],
        ],
        [
            [30, [[17, 122], [4, 123]]],
            [28, [[29, 46], [14, 47]]],
            [30, [[49, 24], [10, 25]]],
            [30, [[24, 15], [46, 16]]],
        ],
        [
            [30, [[4, 122], [18, 123]]],
            [28, [[13, 46], [32, 47]]],
            [30, [[48, 24], [14, 25]]],
            [30, [[42, 15], [32, 16]]],
        ],
        [
            [30, [[20, 117], [4, 118]]],
            [28, [[40, 47], [7, 48]]],
            [30, [[43, 24], [22, 25]]],
            [30, [[10, 15], [67, 16]]],
        ],
        [
            [30, [[19, 118], [6, 119]]],
            [28, [[18, 47], [31, 48]]],
            [30, [[34, 24], [34, 25]]],
            [30, [[20, 15], [61, 16]]],
        ],
    ];

    /** Alignment-pattern center coordinates per version. */
    private const array ALIGNMENT_PATTERNS = [
        [],
        [],
        [6, 18],
        [6, 22],
        [6, 26],
        [6, 30],
        [6, 34],
        [6, 22, 38],
        [6, 24, 42],
        [6, 26, 46],
        [6, 28, 50],
        [6, 30, 54],
        [6, 32, 58],
        [6, 34, 62],
        [6, 26, 46, 66],
        [6, 26, 48, 70],
        [6, 26, 50, 74],
        [6, 30, 54, 78],
        [6, 30, 56, 82],
        [6, 30, 58, 86],
        [6, 34, 62, 90],
        [6, 28, 50, 72, 94],
        [6, 26, 50, 74, 98],
        [6, 30, 54, 78, 102],
        [6, 28, 54, 80, 106],
        [6, 32, 58, 84, 110],
        [6, 30, 58, 86, 114],
        [6, 34, 62, 90, 118],
        [6, 26, 50, 74, 98, 122],
        [6, 30, 54, 78, 102, 126],
        [6, 26, 52, 78, 104, 130],
        [6, 30, 56, 82, 108, 134],
        [6, 34, 60, 86, 112, 138],
        [6, 30, 58, 86, 114, 142],
        [6, 34, 62, 90, 118, 146],
        [6, 30, 54, 78, 102, 126, 150],
        [6, 24, 50, 76, 102, 128, 154],
        [6, 28, 54, 80, 106, 132, 158],
        [6, 32, 58, 84, 110, 136, 162],
        [6, 26, 54, 82, 110, 138, 166],
        [6, 30, 58, 86, 114, 142, 170],
    ];

    /** 18-bit version-information patterns for versions 7-40. */
    private const array VERSION_PATTERNS = [
        7 => 0b000111110010010100,
        8 => 0b001000010110111100,
        9 => 0b001001101010011001,
        10 => 0b001010010011010011,
        11 => 0b001011101111110110,
        12 => 0b001100011101100010,
        13 => 0b001101100001000111,
        14 => 0b001110011000001101,
        15 => 0b001111100100101000,
        16 => 0b010000101101111000,
        17 => 0b010001010001011101,
        18 => 0b010010101000010111,
        19 => 0b010011010100110010,
        20 => 0b010100100110100110,
        21 => 0b010101011010000011,
        22 => 0b010110100011001001,
        23 => 0b010111011111101100,
        24 => 0b011000111011000100,
        25 => 0b011001000111100001,
        26 => 0b011010111110101011,
        27 => 0b011011000010001110,
        28 => 0b011100110000011010,
        29 => 0b011101001100111111,
        30 => 0b011110110101110101,
        31 => 0b011111001001010000,
        32 => 0b100000100111010101,
        33 => 0b100001011011110000,
        34 => 0b100010100010111010,
        35 => 0b100011011110011111,
        36 => 0b100100101100001011,
        37 => 0b100101010000101110,
        38 => 0b100110101001100100,
        39 => 0b100111010101000001,
        40 => 0b101000110001101001,
    ];

    /** 15-bit format-information patterns, rows L M Q H, columns mask 0-7. */
    private const array FORMAT_PATTERNS = [
        [
            0b111011111000100,
            0b111001011110011,
            0b111110110101010,
            0b111100010011101,
            0b110011000101111,
            0b110001100011000,
            0b110110001000001,
            0b110100101110110,
        ],
        [
            0b101010000010010,
            0b101000100100101,
            0b101111001111100,
            0b101101101001011,
            0b100010111111001,
            0b100000011001110,
            0b100111110010111,
            0b100101010100000,
        ],
        [
            0b011010101011111,
            0b011000001101000,
            0b011111100110001,
            0b011101000000110,
            0b010010010110100,
            0b010000110000011,
            0b010111011011010,
            0b010101111101101,
        ],
        [
            0b001011010001001,
            0b001001110111110,
            0b001110011100111,
            0b001100111010000,
            0b000011101100010,
            0b000001001010101,
            0b000110100001100,
            0b000100000111011,
        ],
    ];

    /** @var array<int, int> */
    private static array $gfExp = [];

    /** @var array<int, int> */
    private static array $gfLog = [];

    public function encode(
        string $data,
        QrOptions $options = new QrOptions(),
    ): QrMatrix {
        if ($data === '') {
            throw new InvalidArgumentException('ZanQR cannot encode an empty string.');
        }
        if ($options->maskPattern < -1 || $options->maskPattern > 7) {
            throw new InvalidArgumentException('ZanQR mask pattern must be -1 (auto) or 0-7.');
        }
        $minVersion = max(1, $options->minVersion);
        $maxVersion = min(40, $options->maxVersion);
        if ($minVersion > $maxVersion) {
            throw new InvalidArgumentException('ZanQR min version exceeds max version.');
        }
        $ecc = $options->eccLevel->value;
        $version = $this->selectVersion($data, $ecc, $minVersion, $maxVersion);
        $codewords = $this->buildCodewords($data, $version, $ecc);
        [$dark, $types] = $this->buildMatrix($codewords, $version);
        $mask = $options->maskPattern === self::MASK_AUTO
            ? $this->bestMask(
                $dark,
                $types,
                $version,
                $ecc,
            ) : $options->maskPattern;
        $this->writeFormatBits($dark, $types, $version, $ecc, $mask);
        $this->applyMask($dark, $types, $mask);
        $this->clearLogoSpace($dark, $types, $version, $options);
        [$dark, $types] = $this->addQuietZone(
            $dark,
            $types,
            $version,
            $options->quietZoneSize,
        );
        return new QrMatrix(
            size: count($dark),
            dark: $dark,
            types: $types,
            version: $version,
            eccLevel: $options->eccLevel,
            maskPattern: $mask,
        );
    }

    public function renderSvg(
        string $data,
        QrOptions $options = new QrOptions(),
    ): string {
        return $this->renderMatrixSvg($this->encode($data, $options), $options);
    }

    private function selectVersion(
        string $data,
        int $ecc,
        int $minVersion,
        int $maxVersion,
    ): int {
        $dataBits = (strlen($data) * 8) + 4;
        $maxForEcc = array_column(self::MAX_BITS, $ecc);
        $provisional = null;
        foreach ($maxForEcc as $version => $maxBits) {
            if ($version > 0 && $dataBits <= $maxBits) {
                $provisional = $version;
            }
        }
        if ($provisional === null) {
            throw new InvalidArgumentException('ZanQR data exceeds version 40 capacity.');
        }
        $total = $dataBits + self::countBits($provisional) - 4;
        if (
            $total > $maxForEcc[$provisional]
            && !isset($maxForEcc[$provisional + 1])
        ) {
            throw new InvalidArgumentException('ZanQR data exceeds version 40 capacity.');
        }
        for ($version = $minVersion; $version <= $maxVersion; $version++) {
            if ($total <= $maxForEcc[$version] - 4) {
                return $version;
            }
        }
        throw new InvalidArgumentException('ZanQR data does not fit the requested version range.');
    }

    private static function countBits(int $version): int
    {
        if ($version <= 9) {
            return self::BYTE_COUNT_BITS[0];
        }
        if ($version <= 26) {
            return self::BYTE_COUNT_BITS[1];
        }
        return self::BYTE_COUNT_BITS[2];
    }

    /**
     * Build the full data codeword stream: mode, count, bytes, terminator,
     * byte-alignment padding, alternating pad bytes, Reed-Solomon interleave.
     *
     * @return array<int, int>
     */
    private function buildCodewords(string $data, int $version, int $ecc): array
    {
        $maxBits = self::MAX_BITS[$version][$ecc];
        $bytes = [];
        $bitLength = 0;
        $put = function (int $bits, int $length) use (&$bytes, &$bitLength): void {
            for ($i = 0; $i < $length; $i++) {
                $bit = (($bits >> ($length - $i - 1)) & 1) === 1;
                $byteIndex = intdiv($bitLength, 8);
                if (!isset($bytes[$byteIndex])) {
                    $bytes[$byteIndex] = 0;
                }
                if ($bit) {
                    $bytes[$byteIndex] |= 0x80 >> ($bitLength % 8);
                }
                $bitLength++;
            }
        };
        $put(self::MODE_BYTE, 4);
        $put(strlen($data), self::countBits($version));
        for ($i = 0, $length = strlen($data); $i < $length; $i++) {
            $put(ord($data[$i]), 8);
        }
        if ($bitLength > $maxBits) {
            throw new InvalidArgumentException('ZanQR data does not fit the requested version range.');
        }
        if ($bitLength + 4 <= $maxBits) {
            $put(self::MODE_TERMINATOR, 4);
        }
        while ($bitLength % 8 !== 0 && $bitLength < $maxBits) {
            $put(0, 1);
        }
        $alternate = false;
        while ($bitLength + 8 <= $maxBits) {
            $put($alternate ? self::PAD_ODD : self::PAD_EVEN, 8);
            $alternate = !$alternate;
        }
        return $this->interleaveBlocks($bytes, $version, $ecc);
    }

    /**
     * Split data codewords into Reed-Solomon blocks, append error-correction
     * bytes per block, and interleave data and ECC bytes across blocks.
     *
     * @param array<int, int> $bytes
     *
     * @return array<int, int>
     */
    private function interleaveBlocks(
        array $bytes,
        int $version,
        int $ecc,
    ): array {
        [$eccPerBlock, $groups] = self::RS_BLOCKS[$version][$ecc];
        $blocks = [];
        foreach ($groups as [$blockCount, $dataCount]) {
            for ($i = 0; $i < $blockCount; $i++) {
                $blocks[] = $dataCount;
            }
        }
        $dataBlocks = [];
        $eccBlocks = [];
        $offset = 0;
        $maxData = 0;
        foreach ($blocks as $index => $dataCount) {
            $block = [];
            for ($i = 0; $i < $dataCount; $i++) {
                $block[] = $bytes[$offset + $i] & 0xFF;
            }
            $dataBlocks[$index] = $block;
            $eccBlocks[$index] = $this->rsRemainder($block, $eccPerBlock);
            $maxData = max($maxData, $dataCount);
            $offset += $dataCount;
        }
        $interleaved = array_fill(0, self::TOTAL_CODEWORDS[$version], 0);
        $position = 0;
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $interleaved[$position++] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            foreach ($eccBlocks as $block) {
                $interleaved[$position++] = $block[$i];
            }
        }
        return $interleaved;
    }

    /**
     * Reed-Solomon error-correction bytes: the remainder of data(x) * x^degree
     * divided by the generator polynomial.
     *
     * @param array<int, int> $data
     *
     * @return array<int, int>
     */
    private function rsRemainder(array $data, int $degree): array
    {
        $divisor = self::rsGenerator($degree);
        $result = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($result as $i => $value) {
                $result[$i] = $value ^ self::gfMultiply($divisor[$i], $factor);
            }
        }
        return $result;
    }

    /**
     * Generator polynomial coefficients for the given ECC degree.
     *
     * @return array<int, int>
     */
    private static function rsGenerator(int $degree): array
    {
        $result = array_fill(0, $degree - 1, 0);
        $result[] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0, $count = count($result); $j < $count; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $count) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 2);
        }
        return $result;
    }

    private static function gfMultiply(int $left, int $right): int
    {
        if ($left === 0 || $right === 0) {
            return 0;
        }
        self::gfTables();
        return self::$gfExp[(self::$gfLog[$left] + self::$gfLog[$right]) % 255];
    }

    private static function gfTables(): void
    {
        if (self::$gfExp !== []) {
            return;
        }
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $value = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $value;
            $log[$value] = $i;
            $value <<= 1;
            if ($value >= 256) {
                $value ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }
        self::$gfExp = $exp;
        self::$gfLog = $log;
    }

    /**
     * Draw function patterns and place data codewords in the zigzag scan.
     *
     * @param array<int, int> $codewords
     *
     * @return array{array<int, array<int, bool>>, array<int, array<int,
     *     QrModuleType>>}
     */
    private function buildMatrix(
        array $codewords,
        int $version,
    ): array {
        $size = ($version * 4) + 17;
        $dark = array_fill(0, $size, array_fill(0, $size, false));
        $types = array_fill(0, $size, array_fill(0, $size, QrModuleType::DATA));
        $set = function (int $x, int $y, bool $isDark, QrModuleType $type) use (&$dark, &$types): void {
            $dark[$y][$x] = $isDark;
            $types[$y][$x] = $type;
        };
        $setArea = function (
            int $startX,
            int $startY,
            int $width,
            int $height,
            bool $isDark,
            QrModuleType $type,
        ) use ($set): void {
            for ($y = $startY; $y < $startY + $height; $y++) {
                for ($x = $startX; $x < $startX + $width; $x++) {
                    $set($x, $y, $isDark, $type);
                }
            }
        };
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$cornerX, $cornerY]) {
            $setArea($cornerX, $cornerY, 7, 7, true, QrModuleType::FINDER);
            $setArea(
                $cornerX + 1,
                $cornerY + 1,
                5,
                5,
                false,
                QrModuleType::FINDER,
            );
            $setArea(
                $cornerX + 2,
                $cornerY + 2,
                3,
                3,
                true,
                QrModuleType::FINDER,
            );
        }
        $horizontal = [[7, 0], [$size - 8, 0], [7, $size - 8]];
        $vertical = [[7, 7], [$size - 1, 7], [7, $size - 8]];
        for ($c = 0; $c < 3; $c++) {
            for ($i = 0; $i < 8; $i++) {
                $set(
                    $horizontal[$c][0],
                    $horizontal[$c][1] + $i,
                    false,
                    QrModuleType::SEPARATOR,
                );
                $set(
                    $vertical[$c][0] - $i,
                    $vertical[$c][1],
                    false,
                    QrModuleType::SEPARATOR,
                );
            }
        }
        foreach (self::ALIGNMENT_PATTERNS[$version] as $centerY) {
            foreach (self::ALIGNMENT_PATTERNS[$version] as $centerX) {
                if ($types[$centerY][$centerX] !== QrModuleType::DATA) {
                    continue;
                }
                $setArea(
                    $centerX - 2,
                    $centerY - 2,
                    5,
                    5,
                    true,
                    QrModuleType::ALIGNMENT,
                );
                $setArea(
                    $centerX - 1,
                    $centerY - 1,
                    3,
                    3,
                    false,
                    QrModuleType::ALIGNMENT,
                );
                $set($centerX, $centerY, true, QrModuleType::ALIGNMENT);
            }
        }
        for ($i = 8; $i < $size - 8; $i++) {
            if (
                $types[6][$i] !== QrModuleType::DATA
                || $types[$i][6] !== QrModuleType::DATA
            ) {
                continue;
            }
            $isDark = $i % 2 === 0;
            $set($i, 6, $isDark, QrModuleType::TIMING);
            $set(6, $i, $isDark, QrModuleType::TIMING);
        }
        $set(8, $size - 8, true, QrModuleType::DARK_MODULE);
        foreach (self::formatCoordinates($size) as [$formatX, $formatY]) {
            $set($formatX, $formatY, false, QrModuleType::FORMAT);
        }
        $versionBits = self::VERSION_PATTERNS[$version] ?? null;
        if ($versionBits !== null) {
            for ($i = 0; $i < 18; $i++) {
                $a = intdiv($i, 3);
                $b = ($i % 3) + $size - 11;
                $isDark = (($versionBits >> $i) & 1) === 1;
                $set($b, $a, $isDark, QrModuleType::VERSION);
                $set($a, $b, $isDark, QrModuleType::VERSION);
            }
        }
        $this->placeCodewords($codewords, $dark, $types, $size);
        return [$dark, $types];
    }

    /**
     * Format-info module coordinates: 15 around the top-left finder (bit
     * order) followed by their 15 mirrored copies. Bit i darkens both
     * copies.
     *
     * @return array<int, array{int, int}>
     */
    private static function formatCoordinates(int $size): array
    {
        $coordinates = [];
        for ($i = 0; $i < 15; $i++) {
            if ($i < 6) {
                $coordinates[] = [8, $i];
            } elseif ($i < 8) {
                $coordinates[] = [8, $i + 1];
            } else {
                $coordinates[] = [8, $size - 15 + $i];
            }
            if ($i < 8) {
                $coordinates[] = [$size - $i - 1, 8];
            } elseif ($i < 9) {
                $coordinates[] = [15 - $i, 8];
            } else {
                $coordinates[] = [15 - $i - 1, 8];
            }
        }
        return $coordinates;
    }

    /**
     * @param array<int, array<int, bool>> $dark
     * @param array<int, array<int, QrModuleType>> $types
     */
    private function writeFormatBits(
        array &$dark,
        array &$types,
        int $version,
        int $ecc,
        int $mask,
    ): void {
        $bits = self::FORMAT_PATTERNS[$ecc][$mask];
        $size = ($version * 4) + 17;
        $index = 0;
        foreach (self::formatCoordinates($size) as [$x, $y]) {
            $isDark = (($bits >> intdiv($index, 2)) & 1) === 1;
            $dark[$y][$x] = $isDark;
            $types[$y][$x] = QrModuleType::FORMAT;
            $index++;
        }
    }

    /**
     * @param array<int, array<int, bool>> $dark
     * @param array<int, array<int, QrModuleType>> $types
     */
    private function applyMask(array &$dark, array $types, int $mask): void
    {
        foreach ($dark as $y => $row) {
            foreach ($row as $x => $isDark) {
                if (
                    $types[$y][$x] === QrModuleType::DATA
                    && self::maskBit(
                        $mask,
                        $x,
                        $y,
                    )
                ) {
                    $dark[$y][$x] = !$isDark;
                }
            }
        }
    }

    private static function maskBit(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
            5 => ($x * $y) % 6 === 0,
            6 => ($x * $y) % 6 < 3,
            default => ($x + $y + (($x * $y) % 3)) % 2 === 0,
        };
    }

    /**
     * @param array<int, array<int, bool>> $dark
     */
    private static function penaltyRule1(array $dark, int $size): int
    {
        $penalty = 0;
        foreach ($dark as $row) {
            $penalty += self::runPenalty($row);
        }
        for ($x = 0; $x < $size; $x++) {
            $penalty += self::runPenalty(array_column($dark, $x));
        }
        return $penalty;
    }

    /**
     * @param array<int, bool> $line
     */
    private static function runPenalty(array $line): int
    {
        $penalty = 0;
        $runLength = 0;
        $previous = null;
        foreach ($line as $value) {
            if ($value === $previous) {
                $runLength++;
                continue;
            }
            if ($runLength >= 5) {
                $penalty += 3 + $runLength - 5;
            }
            $runLength = 1;
            $previous = $value;
        }
        if ($runLength >= 5) {
            $penalty += 3 + $runLength - 5;
        }
        return $penalty;
    }

    /**
     * @param array<int, array<int, bool>> $dark
     */
    private static function penaltyRule2(array $dark, int $size): int
    {
        $blocks = 0;
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $value = $dark[$y][$x];
                if (
                    $value === $dark[$y][$x + 1]
                    && $value === $dark[$y + 1][$x]
                    && $value === $dark[$y + 1][$x + 1]
                ) {
                    $blocks++;
                }
            }
        }
        return 3 * $blocks;
    }

    /**
     * @param array<int, array<int, bool>> $dark
     */
    private static function penaltyRule3(array $dark, int $size): int
    {
        $patterns = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (
                    $x + 6 < $size
                    && $dark[$y][$x]
                    && !$dark[$y][$x + 1]
                    && $dark[$y][$x + 2]
                    && $dark[$y][$x + 3]
                    && $dark[$y][$x + 4]
                    && !$dark[$y][$x + 5]
                    && $dark[$y][$x + 6]
                    && (
                        self::isWhiteRun($dark[$y], $x - 4, $x)
                        || self::isWhiteRun($dark[$y], $x + 7, $x + 11)
                    )
                ) {
                    $patterns++;
                }
                if (
                    $y + 6 < $size
                    && $dark[$y][$x]
                    && !$dark[$y + 1][$x]
                    && $dark[$y + 2][$x]
                    && $dark[$y + 3][$x]
                    && $dark[$y + 4][$x]
                    && !$dark[$y + 5][$x]
                    && $dark[$y + 6][$x]
                    && (
                        self::isWhiteColumn($dark, $x, $y - 4, $y)
                        || self::isWhiteColumn($dark, $x, $y + 7, $y + 11)
                    )
                ) {
                    $patterns++;
                }
            }
        }
        return 40 * $patterns;
    }

    /**
     * @param array<int, bool> $row
     */
    private static function isWhiteRun(array $row, int $from, int $to): bool
    {
        if ($from < 0 || count($row) < $to) {
            return false;
        }
        for ($x = $from; $x < $to; $x++) {
            if ($row[$x]) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<int, array<int, bool>> $dark
     */
    private static function isWhiteColumn(
        array $dark,
        int $x,
        int $from,
        int $to,
    ): bool {
        if ($from < 0 || count($dark) < $to) {
            return false;
        }
        for ($y = $from; $y < $to; $y++) {
            if ($dark[$y][$x]) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<int, array<int, bool>> $dark
     */
    private static function penaltyRule4(array $dark, int $size): int
    {
        $darkCount = 0;
        foreach ($dark as $row) {
            foreach ($row as $value) {
                if ($value) {
                    $darkCount++;
                }
            }
        }
        $total = $size * $size;
        return intdiv(abs(($darkCount * 2) - $total) * 10, $total) * 10;
    }

    /**
     * Clear a centered square for a logo overlay. Requires ECC H: only its
     * 30% error correction can absorb the destroyed modules.
     *
     * @param array<int, array<int, bool>> $dark
     * @param array<int, array<int, QrModuleType>> $types
     */
    private function clearLogoSpace(
        array &$dark,
        array &$types,
        int $version,
        QrOptions $options,
    ): int {
        $logoSize = $options->logoSize;
        if ($logoSize <= 0) {
            return 0;
        }
        if ($options->eccLevel !== QrEccLevel::H) {
            throw new InvalidArgumentException('ZanQR logo space requires ECC level H.');
        }
        $dimension = ($version * 4) + 17;
        if ($logoSize > $dimension) {
            throw new InvalidArgumentException('ZanQR logo size exceeds the matrix dimension.');
        }
        if ($logoSize % 2 === 0) {
            $logoSize++;
        }
        if ($logoSize * $logoSize > (int)($dimension * $dimension * 0.25)) {
            throw new InvalidArgumentException('ZanQR logo space exceeds error-correction capacity.');
        }
        $start = intdiv($dimension - $logoSize, 2);
        for ($y = $start; $y < $start + $logoSize; $y++) {
            for ($x = $start; $x < $start + $logoSize; $x++) {
                $dark[$y][$x] = false;
                $types[$y][$x] = QrModuleType::LOGO;
            }
        }
        return $logoSize;
    }

    /**
     * @param array<int, array<int, bool>> $dark
     * @param array<int, array<int, QrModuleType>> $types
     *
     * @return array{array<int, array<int, bool>>, array<int, array<int,
     *     QrModuleType>>}
     */
    private function addQuietZone(
        array $dark,
        array $types,
        int $version,
        int $quietZoneSize,
    ): array {
        if ($quietZoneSize < 1) {
            return [$dark, $types];
        }
        $dimension = ($version * 4) + 17;
        $newSize = $dimension + ($quietZoneSize * 2);
        $newDark = array_fill(0, $newSize, array_fill(0, $newSize, false));
        $newTypes = array_fill(
            0,
            $newSize,
            array_fill(0, $newSize, QrModuleType::QUIET_ZONE),
        );
        foreach ($dark as $y => $row) {
            foreach ($row as $x => $value) {
                $newDark[$y + $quietZoneSize][$x + $quietZoneSize] = $value;
                $newTypes[$y + $quietZoneSize][$x + $quietZoneSize] = $types[$y][$x];
            }
        }
        return [$newDark, $newTypes];
    }

    /**
     * @param array<int, array<int, bool>> $dark
     * @param array<int, array<int, QrModuleType>> $types
     */
    private function bestMask(
        array $dark,
        array $types,
        int $version,
        int $ecc,
    ): int {
        $size = ($version * 4) + 17;
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $trial = $dark;
            $this->writeFormatBits($trial, $types, $version, $ecc, $mask);
            $this->applyMask($trial, $types, $mask);
            $penalty =
                self::penaltyRule1($trial, $size)
                + self::penaltyRule2(
                    $trial,
                    $size,
                )
                + self::penaltyRule3($trial, $size)
                + self::penaltyRule4(
                    $trial,
                    $size,
                );
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
            }
        }
        return $bestMask;
    }

    /**
     * @param array<int, int> $codewords
     * @param array<int, array<int, bool>> $dark
     * @param array<int, array<int, QrModuleType>> $types
     */
    private function placeCodewords(
        array $codewords,
        array &$dark,
        array &$types,
        int $size,
    ): void {
        $byteCount = count($codewords);
        $byteIndex = 0;
        $bitIndex = 7;
        $upward = true;
        for ($x = $size - 1; $x > 0; $x -= 2) {
            if ($x === 6) {
                $x--;
            }
            for ($count = 0; $count < $size; $count++) {
                $y = $upward ? $size - 1 - $count : $count;
                for ($column = 0; $column < 2; $column++) {
                    $moduleX = $x - $column;
                    if ($types[$y][$moduleX] !== QrModuleType::DATA) {
                        continue;
                    }
                    $types[$y][$moduleX] = QrModuleType::DATA;
                    if (
                        $byteIndex < $byteCount
                        && (($codewords[$byteIndex] >> $bitIndex--) & 1)
                            === 1
                    ) {
                        $dark[$y][$moduleX] = true;
                    }
                    if ($bitIndex === -1) {
                        $byteIndex++;
                        $bitIndex = 7;
                    }
                }
            }
            $upward = !$upward;
        }
    }

    public function renderMatrixSvg(
        QrMatrix $matrix,
        QrOptions $options,
    ): string {
        $darkModules = [];
        $lightModules = [];
        foreach ($matrix->dark as $y => $row) {
            foreach ($row as $x => $isDark) {
                if ($isDark) {
                    $darkModules[] = $this->moduleSubpath($x, $y, $options);
                } elseif ($options->drawLightModules) {
                    $lightModules[] = $this->moduleSubpath($x, $y, $options);
                }
            }
        }
        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" class="qr-svg qrcode" viewBox="0 0 %1$d %1$d" preserveAspectRatio="xMidYMid">',
            $matrix->size,
        );
        $svg .= sprintf(
            '<path class="qr-dark" fill="%s" d="%s"/>',
            htmlspecialchars($options->darkColor, ENT_QUOTES),
            implode(' ', $darkModules),
        );
        if ($lightModules !== []) {
            $svg .= sprintf(
                '<path class="qr-light" fill="%s" d="%s"/>',
                htmlspecialchars($options->lightColor, ENT_QUOTES),
                implode(' ', $lightModules),
            );
        }
        if ($options->logoSvg !== '') {
            $logoSize = $options->logoSize % 2 === 0
                ? $options->logoSize + 1
                : $options->logoSize;
            $origin =
                intdiv(($matrix->version * 4) + 17 - $logoSize, 2)
                + $options->quietZoneSize;
            $svg .= sprintf(
                '<g transform="translate(%d,%d)">%s</g>',
                $origin,
                $origin,
                $options->logoSvg,
            );
        }
        return $svg . '</svg>';
    }

    private function moduleSubpath(int $x, int $y, QrOptions $options): string
    {
        if ($options->moduleStyle === QrModuleStyle::CIRCULAR) {
            $radius = $options->circleRadius;
            $diameter = $radius * 2;
            $startX = $x + 0.5 - $radius;
            $startY = $y + 0.5;
            return "M$startX $startY a$radius $radius 0 1 0 $diameter 0 a$radius $radius 0 1 0 -$diameter 0Z";
        }
        return "M$x $y h1 v1 h-1Z";
    }
}
