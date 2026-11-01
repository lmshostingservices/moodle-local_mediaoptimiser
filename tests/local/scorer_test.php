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
 * Tests for the scorer.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mediaoptimiser\local\scorer
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_mediaoptimiser\local\scorer::class)]
final class scorer_test extends \basic_testcase {
    /**
     * Category mapping.
     */
    public function test_category(): void {
        $this->assertSame('image', scorer::category('image/png'));
        $this->assertSame('video', scorer::category('video/mp4'));
        $this->assertSame('audio', scorer::category('audio/x-wav'));
        $this->assertSame('pdf', scorer::category('application/pdf'));
        $this->assertSame('backup', scorer::category('application/vnd.moodle.backup'));
        $this->assertSame(
            'office',
            scorer::category('application/vnd.openxmlformats-officedocument.wordprocessingml.document')
        );
        $this->assertSame('zip', scorer::category('application/zip'));
        $this->assertSame('other', scorer::category('text/plain'));
        $this->assertSame('other', scorer::category(''));
    }

    /**
     * Scores stay within 0-100 and rank the obvious cases correctly.
     */
    public function test_impact_score(): void {
        $mb = 1048576;
        $this->assertSame(0, scorer::impact_score(1000, 1, 'text/plain'));
        $this->assertSame(100, scorer::impact_score(900 * $mb, 50, 'video/mp4'));
        $bmp = scorer::impact_score(6 * $mb, 1, 'image/bmp');
        $webp = scorer::impact_score(6 * $mb, 1, 'image/webp');
        $this->assertGreaterThan($webp, $bmp);
        // Measured oversize pushes a JPEG up.
        $this->assertGreaterThan(
            scorer::impact_score(2 * $mb, 1, 'image/jpeg', 1200),
            scorer::impact_score(2 * $mb, 1, 'image/jpeg', 4000)
        );
        // Reuse increases impact.
        $this->assertGreaterThan(
            scorer::impact_score(2 * $mb, 1, 'application/pdf'),
            scorer::impact_score(2 * $mb, 12, 'application/pdf')
        );
    }

    /**
     * Modern formats are never counted as savings; legacy and oversize are.
     */
    public function test_saving_fraction(): void {
        $mb = 1048576;
        $this->assertSame(0.0, scorer::saving_fraction('image/webp', 5 * $mb));
        $this->assertSame(0.0, scorer::saving_fraction('image/svg+xml', 5 * $mb));
        $this->assertSame(0.0, scorer::saving_fraction('image/jpeg', 50000));
        $this->assertEqualsWithDelta(0.9, scorer::saving_fraction('image/bmp', 5 * $mb), 0.001);
        // A 3840px JPEG: (1 - 0.65 * (1920/3840)^2) = 0.8375.
        $this->assertEqualsWithDelta(0.8375, scorer::saving_fraction('image/jpeg', 2 * $mb, 3840), 0.001);
        $this->assertSame(0, scorer::saving_bytes('text/plain', 10 * $mb));
        $this->assertSame((int) round(200 * $mb * 0.55), scorer::saving_bytes('video/mp4', 200 * $mb));
    }

    /**
     * Recommendations are specific and translatable.
     */
    public function test_recommendations(): void {
        $mb = 1048576;
        $this->assertSame([], scorer::recommendations('image/webp', 100000));
        $recs = scorer::recommendations('image/png', 3 * $mb, 4000, 3000, 3);
        $this->assertCount(3, $recs);
        $this->assertStringContainsString('1920 × 1440', $recs[1]);
        $this->assertStringContainsString('3 places', $recs[2]);
        $this->assertNotEmpty(scorer::recommendations('application/vnd.moodle.backup', 10 * $mb));
    }

    /**
     * Severity buckets.
     */
    public function test_severity(): void {
        $this->assertSame('danger', scorer::severity(80));
        $this->assertSame('warning', scorer::severity(50));
        $this->assertSame('info', scorer::severity(25));
        $this->assertSame('success', scorer::severity(10));
    }
}
