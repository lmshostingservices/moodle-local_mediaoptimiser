<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_mediaoptimiser\local;

/**
 * Pure scoring functions: category, impact score, estimated saving and recommendations.
 *
 * Nothing in here touches the database or the file system, so it is cheap to call from report column callbacks and
 * straightforward to unit test.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scorer {
    /** @var int Width (px) above which an image is considered oversized for web delivery. */
    public const MAX_WEB_WIDTH = 1920;

    /** @var string[] Category keys, in display order. */
    public const CATEGORIES = ['image', 'video', 'audio', 'pdf', 'office', 'zip', 'backup', 'other'];

    /** @var string[] Uncompressed / legacy image formats. */
    private const LEGACY_IMAGES = ['image/bmp', 'image/x-bmp', 'image/x-ms-bmp', 'image/tiff', 'image/x-tiff'];

    /** @var string[] Modern or vector image formats that need no conversion. */
    private const MODERN_IMAGES = ['image/webp', 'image/avif', 'image/svg+xml', 'image/jxl'];

    /** @var string[] Uncompressed / lossless audio formats. */
    private const LOSSLESS_AUDIO = ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/flac', 'audio/x-flac', 'audio/aiff',
        'audio/x-aiff'];

    /** @var string[] Office MIME prefixes. */
    private const OFFICE_PREFIXES = [
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument',
        'application/vnd.ms-excel',
        'application/msword',
        'application/vnd.oasis.opendocument',
        'application/rtf',
    ];

    /** @var string[] Archive MIME types. */
    private const ARCHIVES = ['application/zip', 'application/x-zip', 'application/x-zip-compressed', 'application/x-gzip',
        'application/gzip', 'application/x-tar', 'application/x-7z-compressed', 'application/x-rar-compressed',
        'application/vnd.rar'];

    /**
     * Map a MIME type to a category key.
     *
     * @param string $mimetype
     * @return string One of {@see self::CATEGORIES}.
     */
    public static function category(string $mimetype): string {
        $mimetype = strtolower(trim($mimetype));
        if (str_starts_with($mimetype, 'image/')) {
            return 'image';
        }
        if (str_starts_with($mimetype, 'video/')) {
            return 'video';
        }
        if (str_starts_with($mimetype, 'audio/')) {
            return 'audio';
        }
        if ($mimetype === 'application/pdf') {
            return 'pdf';
        }
        if ($mimetype === 'application/vnd.moodle.backup') {
            return 'backup';
        }
        foreach (self::OFFICE_PREFIXES as $prefix) {
            if (str_starts_with($mimetype, $prefix)) {
                return 'office';
            }
        }
        if (in_array($mimetype, self::ARCHIVES, true)) {
            return 'zip';
        }
        return 'other';
    }

    /**
     * Whether the scanner should read the image header to obtain pixel dimensions.
     *
     * @param string $mimetype
     * @return bool
     */
    public static function needs_probe(string $mimetype): bool {
        return self::category($mimetype) === 'image' && $mimetype !== 'image/svg+xml';
    }

    /**
     * Impact score (0-100): size (max 40) + reuse (max 20) + format penalty (max 40).
     *
     * @param int $filesize Bytes.
     * @param int $usagecount Number of file records sharing this content.
     * @param string $mimetype
     * @param int $width Image width in px, 0 if unknown.
     * @return int
     */
    public static function impact_score(int $filesize, int $usagecount, string $mimetype, int $width = 0): int {
        $mb = $filesize / 1048576;
        $score = match (true) {
            $mb >= 100 => 40,
            $mb >= 50 => 35,
            $mb >= 20 => 28,
            $mb >= 10 => 22,
            $mb >= 5 => 16,
            $mb >= 1 => 10,
            $mb >= 0.5 => 5,
            default => 0,
        };

        $score += match (true) {
            $usagecount >= 20 => 20,
            $usagecount >= 10 => 15,
            $usagecount >= 5 => 10,
            $usagecount >= 2 => 5,
            default => 0,
        };

        $penalty = 0;
        switch (self::category($mimetype)) {
            case 'image':
                if (in_array($mimetype, self::LEGACY_IMAGES, true)) {
                    $penalty = 40;
                } else if ($mimetype === 'image/png' && $mb > 0.5) {
                    $penalty = 25;
                } else if ($mimetype === 'image/jpeg' && $mb > 0.3) {
                    $penalty = 12;
                } else if ($mimetype === 'image/gif' && $mb > 1) {
                    $penalty = 20;
                }
                if ($width > 3000) {
                    $penalty += 15;
                } else if ($width > self::MAX_WEB_WIDTH) {
                    $penalty += 8;
                }
                break;
            case 'audio':
                if (in_array($mimetype, self::LOSSLESS_AUDIO, true)) {
                    $penalty = 35;
                } else if ($mb > 5) {
                    $penalty = 10;
                }
                break;
            case 'video':
                $penalty = match (true) {
                    $mb > 500 => 40,
                    $mb > 100 => 30,
                    $mb > 50 => 20,
                    $mb > 10 => 10,
                    default => 5,
                };
                break;
            case 'pdf':
                $penalty = $mb > 10 ? 25 : ($mb > 2 ? 10 : 0);
                break;
            case 'backup':
                $penalty = 20;
                break;
        }

        return (int) min(100, $score + min(40, $penalty));
    }

    /**
     * Fraction (0-1) of the file size that optimisation could realistically recover.
     *
     * These are mid-points of typical published ranges and are deliberately conservative. Files already in efficient
     * formats return 0, which is why the v2 dashboard estimate is far lower (and far more honest) than v1, which
     * applied a flat 50% to every image including WebP/AVIF/SVG.
     *
     * @param string $mimetype
     * @param int $filesize Bytes.
     * @param int $width Image width in px, 0 if unknown.
     * @return float
     */
    public static function saving_fraction(string $mimetype, int $filesize, int $width = 0): float {
        $mb = $filesize / 1048576;
        $fraction = 0.0;
        switch (self::category($mimetype)) {
            case 'image':
                if (in_array($mimetype, self::LEGACY_IMAGES, true)) {
                    $fraction = 0.90;
                } else if ($mimetype === 'image/png' && $mb > 0.1) {
                    $fraction = 0.70;
                } else if ($mimetype === 'image/jpeg' && $mb > 0.2) {
                    $fraction = 0.35;
                } else if ($mimetype === 'image/gif' && $mb > 0.5) {
                    $fraction = 0.50;
                }
                if ($width > self::MAX_WEB_WIDTH && !in_array($mimetype, self::MODERN_IMAGES, true)) {
                    // Downscaling saves roughly in proportion to pixel count; combine with the format saving.
                    $pixelratio = (self::MAX_WEB_WIDTH / $width) ** 2;
                    $fraction = 1 - (1 - $fraction) * $pixelratio;
                }
                break;
            case 'audio':
                if (in_array($mimetype, self::LOSSLESS_AUDIO, true)) {
                    $fraction = 0.85;
                } else if ($mb > 5) {
                    $fraction = 0.20;
                }
                break;
            case 'video':
                $fraction = $mb > 100 ? 0.55 : ($mb > 10 ? 0.30 : 0.0);
                break;
            case 'pdf':
                $fraction = $mb > 10 ? 0.60 : ($mb > 2 ? 0.40 : 0.0);
                break;
        }
        return round(min(0.95, max(0.0, $fraction)), 4);
    }

    /**
     * Estimated recoverable bytes for one physical file.
     *
     * @param string $mimetype
     * @param int $filesize
     * @param int $width
     * @return int
     */
    public static function saving_bytes(string $mimetype, int $filesize, int $width = 0): int {
        return (int) round($filesize * self::saving_fraction($mimetype, $filesize, $width));
    }

    /**
     * Human-readable recommendations for a file.
     *
     * @param string $mimetype
     * @param int $filesize
     * @param int $width
     * @param int $height
     * @param int $usagecount
     * @return string[]
     */
    public static function recommendations(
        string $mimetype,
        int $filesize,
        int $width = 0,
        int $height = 0,
        int $usagecount = 1
    ): array {
        $mb = $filesize / 1048576;
        $c = 'local_mediaoptimiser';
        $recs = [];

        switch (self::category($mimetype)) {
            case 'image':
                if (in_array($mimetype, self::LEGACY_IMAGES, true)) {
                    $recs[] = get_string('rec_legacyimage', $c);
                } else if ($mimetype === 'image/png' && $mb > 0.1) {
                    $recs[] = get_string('rec_png', $c);
                } else if ($mimetype === 'image/jpeg' && $mb > 0.2) {
                    $recs[] = get_string('rec_jpeg', $c);
                } else if ($mimetype === 'image/gif' && $mb > 0.5) {
                    $recs[] = get_string('rec_gif', $c);
                }
                if ($width > self::MAX_WEB_WIDTH) {
                    $recs[] = get_string('rec_resize', $c, (object) [
                        'width' => $width,
                        'height' => $height,
                        'max' => self::MAX_WEB_WIDTH,
                        'newheight' => (int) round(self::MAX_WEB_WIDTH * $height / max(1, $width)),
                    ]);
                }
                break;
            case 'audio':
                if (in_array($mimetype, self::LOSSLESS_AUDIO, true)) {
                    $recs[] = get_string('rec_losslessaudio', $c);
                } else if ($mb > 10) {
                    $recs[] = get_string('rec_largeaudio', $c);
                }
                break;
            case 'video':
                if ($mb > 500) {
                    $recs[] = get_string('rec_videohuge', $c);
                } else if ($mb > 100) {
                    $recs[] = get_string('rec_videolarge', $c);
                } else if ($mb > 10) {
                    $recs[] = get_string('rec_video', $c);
                }
                break;
            case 'pdf':
                if ($mb > 10) {
                    $recs[] = get_string('rec_pdfhuge', $c);
                } else if ($mb > 2) {
                    $recs[] = get_string('rec_pdf', $c);
                }
                break;
            case 'backup':
                $recs[] = get_string('rec_backup', $c);
                break;
            case 'zip':
                if ($mb > 50) {
                    $recs[] = get_string('rec_zip', $c);
                }
                break;
        }

        if ($usagecount > 1 && $recs) {
            $recs[] = get_string('rec_shared', $c, $usagecount);
        }

        return $recs;
    }

    /**
     * Visual severity for an impact score.
     *
     * @param int $score
     * @return string danger|warning|info|success
     */
    public static function severity(int $score): string {
        return match (true) {
            $score >= 75 => 'danger',
            $score >= 50 => 'warning',
            $score >= 25 => 'info',
            default => 'success',
        };
    }
}
