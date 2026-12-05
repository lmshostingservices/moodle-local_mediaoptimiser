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

use core\lock\lock_config;
use local_mediaoptimiser\task\analyse_files_adhoc;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_mediaoptimiser\local\analyser::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_mediaoptimiser\task\analyse_files_adhoc::class)]
/**
 * Tests for the incremental analyser.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mediaoptimiser\local\analyser
 * @covers     \local_mediaoptimiser\task\analyse_files_adhoc
 */
final class analyser_test extends \advanced_testcase {
    /** @var \context_course */
    private \context_course $context;

    /**
     * Common setup.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        set_config('excludedrafts', 1, 'local_mediaoptimiser');
        set_config('excludesystem', 1, 'local_mediaoptimiser');
        set_config('probeimages', 1, 'local_mediaoptimiser');
        set_config('scaninterval', DAYSECS, 'local_mediaoptimiser');
        // Start from an empty file table so counts are exact (core installs a few stamp images).
        $DB->delete_records('files');
        $course = $this->getDataGenerator()->create_course();
        $this->context = \context_course::instance($course->id);
    }

    /**
     * Store a file in the course summary area.
     *
     * @param string $name
     * @param string $content
     * @param int $itemid
     * @param string $component
     * @param string $area
     * @param int|null $contextid
     * @return \stored_file
     */
    private function add_file(
        string $name,
        string $content,
        int $itemid = 0,
        string $component = 'course',
        string $area = 'summary',
        ?int $contextid = null
    ): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $contextid ?? $this->context->id,
            'component' => $component,
            'filearea' => $area,
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $name,
        ], $content);
    }

    /**
     * A real PNG of the given size.
     *
     * @param int $width
     * @param int $height
     * @return string
     */
    private function png(int $width, int $height): string {
        $im = imagecreatetruecolor($width, $height);
        imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, imagecolorallocate($im, 127, 16, 249));
        ob_start();
        imagepng($im);
        imagedestroy($im);
        return ob_get_clean();
    }

    /**
     * Run to completion.
     *
     * @param analyser $analyser
     * @param bool $force
     * @return \stdClass
     */
    private function complete(analyser $analyser, bool $force = true): \stdClass {
        $run = null;
        for ($i = 0; $i < 500; $i++) {
            $run = $analyser->run_slice(0, $force && $i === 0);
            if (!$run || (int) $run->stage === analyser::STAGE_DONE) {
                break;
            }
        }
        $this->assertNotNull($run);
        $this->assertSame(analyser::STAGE_DONE, (int) $run->stage);
        return $run;
    }

    /**
     * First run builds the cache and summary; a second run writes nothing.
     */
    public function test_full_then_incremental(): void {
        global $DB;

        $this->add_file('a.txt', 'alpha');
        $this->add_file('b.pdf', str_repeat('pdf', 1000));
        $this->add_file('copy-of-a.txt', 'alpha', 1);
        $this->add_file('big.png', $this->png(2400, 1200));

        $run = $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertEquals(3, $run->physicalfiles);
        $this->assertEquals(4, $run->logicalfiles);
        $this->assertEquals(1, $run->duplicategroups);
        $this->assertEquals(3, $run->inserted);

        $png = $DB->get_record('local_mediaoptimiser_cache', ['filename' => 'big.png']);
        $this->assertEquals(1, $png->probed);
        $this->assertEquals(2400, $png->imagewidth);
        $this->assertEquals(1200, $png->imageheight);
        $this->assertEquals('image', $png->category);

        $breakdown = json_decode($run->breakdown, true);
        $this->assertArrayHasKey('image', $breakdown['categories']);
        $this->assertArrayHasKey('course', $breakdown['components']);

        // Nothing changed, so nothing is written.
        $before = $DB->get_records('local_mediaoptimiser_cache', null, 'id', 'id, analysed');
        $this->waitForSecond();
        $run2 = $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertEquals(0, $run2->inserted);
        $this->assertEquals(0, $run2->updated);
        $this->assertEquals(0, $run2->deleted);
        $this->assertEquals(0, $run2->probedcount);
        $this->assertEquals($before, $DB->get_records('local_mediaoptimiser_cache', null, 'id', 'id, analysed'));
    }

    /**
     * New usage updates a row; deleting every copy purges it.
     */
    public function test_updates_and_purge(): void {
        global $DB;

        $file = $this->add_file('a.txt', 'alpha');
        $this->complete(new analyser(1000, 100, 20000, false));

        $copy = $this->add_file('a2.txt', 'alpha', 7);
        $run = $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertEquals(1, $run->updated);
        $this->assertEquals(2, $DB->get_field(
            'local_mediaoptimiser_cache',
            'usagecount',
            ['contenthash' => $file->get_contenthash()]
        ));

        $file->delete();
        $copy->delete();
        $run = $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertEquals(1, $run->deleted);
        $this->assertFalse($DB->record_exists('local_mediaoptimiser_cache', ['contenthash' => $file->get_contenthash()]));
    }

    /**
     * Draft and system files are excluded by default, and included when the settings are off.
     */
    public function test_scope_settings(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $usercontext = \context_user::instance($user->id);
        $this->add_file('draft.txt', 'draft content', 5, 'user', 'draft', $usercontext->id);
        $this->add_file('logo.txt', 'theme content', 0, 'theme_boost', 'logo', \context_system::instance()->id);
        $this->add_file('real.txt', 'course content');

        $run = $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertEquals(1, $run->physicalfiles);

        set_config('excludedrafts', 0, 'local_mediaoptimiser');
        set_config('excludesystem', 0, 'local_mediaoptimiser');
        $run = $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertGreaterThanOrEqual(3, $run->physicalfiles);

        // Turning exclusions back on purges the rows that are now out of scope.
        set_config('excludedrafts', 1, 'local_mediaoptimiser');
        set_config('excludesystem', 1, 'local_mediaoptimiser');
        $run = $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertEquals(1, $run->physicalfiles);
        $this->assertEquals(1, $DB->count_records('local_mediaoptimiser_cache'));
    }

    /**
     * A zero time budget does one unit of work per slice and resumes from the saved position.
     */
    public function test_resume_across_slices(): void {
        global $DB;

        for ($i = 0; $i < 7; $i++) {
            $this->add_file("f{$i}.txt", "content {$i}");
        }
        $analyser = new analyser(2, 100, 20000, false);

        $run = $analyser->run_slice(0, true);
        $this->assertSame(analyser::STAGE_SCAN, (int) $run->stage);
        $this->assertEquals(2, $run->processed);
        $this->assertEquals(2, $DB->count_records('local_mediaoptimiser_cache'));

        $run = $analyser->run_slice(0);
        $this->assertEquals(4, $run->processed);
        $this->assertEquals(2, $run->slices);

        $run = $this->complete($analyser, false);
        $this->assertEquals(7, $run->physicalfiles);
        $this->assertEquals(1, $DB->count_records('local_mediaoptimiser_run'));
    }

    /**
     * Interval gating, and the scan lock held by another process.
     */
    public function test_due_and_lock(): void {
        global $CFG;

        $this->add_file('a.txt', 'alpha');
        $analyser = new analyser(1000, 100, 20000, false);
        $this->assertTrue(analyser::is_due());
        $this->complete($analyser);
        $this->assertFalse(analyser::is_due());
        $this->assertNull($analyser->run_slice(60));

        // Database lock factories are re-entrant within one connection; flock-based file locks are not, so use those
        // to simulate a second process holding the lock.
        $previous = $CFG->lock_factory ?? null;
        $CFG->lock_factory = '\\core\\lock\\file_lock_factory';
        $lock = lock_config::get_lock_factory('local_mediaoptimiser')->get_lock('scan', 0);
        $this->assertNotFalse($lock);
        try {
            $this->assertNull($analyser->run_slice(60, true));
            $lock->release();
            $this->assertNotNull($analyser->run_slice(60, true));
        } finally {
            $CFG->lock_factory = $previous;
        }
    }

    /**
     * Unreadable images are marked failed rather than retried forever.
     */
    public function test_probe_missing_content(): void {
        global $DB, $CFG;

        $file = $this->add_file('gone.png', $this->png(10, 10));
        $hash = $file->get_contenthash();
        unlink($CFG->dataroot . '/filedir/' . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . '/' . $hash);

        $this->complete(new analyser(1000, 100, 20000, false));
        $this->assertEquals(2, $DB->get_field('local_mediaoptimiser_cache', 'probed', ['contenthash' => $hash]));
    }

    /**
     * On-demand runs are deduplicated and chain themselves until finished.
     */
    public function test_adhoc_chain(): void {
        global $DB;

        for ($i = 0; $i < 5; $i++) {
            $this->add_file("f{$i}.txt", "content {$i}");
        }
        set_config('timelimit', 1, 'local_mediaoptimiser');

        $this->assertTrue(analyse_files_adhoc::queue());
        $this->assertFalse(analyse_files_adhoc::queue());
        $this->assertTrue(analyse_files_adhoc::is_queued());

        $this->expectOutputRegex('/complete/');
        $this->runAdhocTasks(analyse_files_adhoc::class);

        $latest = analyser::get_latest_run();
        $this->assertNotNull($latest);
        $this->assertEquals(5, $latest->physicalfiles);
        $this->assertEquals(0, $DB->count_records('task_adhoc', ['classname' => '\\' . analyse_files_adhoc::class]));
    }
}
