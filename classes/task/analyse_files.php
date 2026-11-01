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
 * Scheduled task: continue or start a time-bounded slice of file analysis.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyse_files extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_analyse_files', 'local_mediaoptimiser');
    }

    /**
     * Run one slice. Exits after a single indexed query when no scan is due.
     */
    public function execute(): void {
        (new analyser())->run_slice(self::get_time_limit());
    }

    /**
     * Configured slice length in seconds.
     *
     * @return int
     */
    public static function get_time_limit(): int {
        $limit = (int) get_config('local_mediaoptimiser', 'timelimit');
        return $limit > 0 ? $limit : 5 * MINSECS;
    }
}
