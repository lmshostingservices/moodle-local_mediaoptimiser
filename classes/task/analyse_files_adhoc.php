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

namespace local_mediaoptimiser\task;

use local_mediaoptimiser\local\analyser;

/**
 * Ad hoc task: on-demand analysis, executed as a chain of time-bounded slices.
 *
 * Each slice re-queues the next one until the run completes, so a large site never ties up a cron runner for long and
 * other ad hoc work (course backups, emails, etc.) can interleave.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyse_files_adhoc extends \core\task\adhoc_task {
    /**
     * Queue an on-demand run (deduplicated: repeated clicks do not stack up work).
     *
     * @return bool True if a new task was queued, false if one was already waiting.
     */
    public static function queue(): bool {
        // Check first: from Moodle 5.3 queue_adhoc_task() returns the existing task's id for a duplicate instead of false.
        if (self::is_queued()) {
            return false;
        }
        $task = new self();
        $task->set_custom_data((object) ['slice' => 0]);
        return (bool) \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Whether an on-demand run is queued or executing.
     *
     * @return bool
     */
    public static function is_queued(): bool {
        return !empty(\core\task\manager::get_adhoc_tasks(self::class));
    }

    /**
     * Run one slice and chain the next if the run is unfinished.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $slice = (int) ($data->slice ?? 0);

        // The first slice forces a new run if none is in progress; later slices only continue.
        $run = (new analyser())->run_slice(analyse_files::get_time_limit(), $slice === 0);

        $unfinished = $run && (int) $run->stage !== analyser::STAGE_DONE;
        // No run returned but one exists: the scheduled task holds the lock. Try again shortly rather than dropping
        // the administrator's request.
        $contended = !$run && analyser::get_current_run();

        if ($unfinished || $contended) {
            $next = new self();
            // A distinct slice number keeps deduplication from matching this (still running) task.
            $next->set_custom_data((object) ['slice' => $slice + 1]);
            if ($contended) {
                $next->set_next_run_time(time() + MINSECS);
            }
            \core\task\manager::queue_adhoc_task($next, true);
        }
    }
}
