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

namespace local_mediaoptimiser\reportbuilder\datasource;

use core_reportbuilder\datasource;
use local_mediaoptimiser\reportbuilder\local\entities\cached_file;

/**
 * Custom report source: lets administrators build their own reports, schedules and dashboards in Report builder.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class files extends datasource {
    /**
     * Name shown in Report builder.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('datasource_files', 'local_mediaoptimiser');
    }

    /**
     * Set up entities.
     */
    protected function initialise(): void {
        $entity = new cached_file();
        $alias = $entity->get_table_alias('local_mediaoptimiser_cache');
        $this->set_main_table('local_mediaoptimiser_cache', $alias);
        $this->add_entity($entity);
        $this->add_all_from_entities();
    }

    /**
     * Default columns.
     *
     * @return string[]
     */
    public function get_default_columns(): array {
        return ['cached_file:filename', 'cached_file:filesize', 'cached_file:usagecount', 'cached_file:impactscore',
            'cached_file:savingbytes'];
    }

    /**
     * Default sorting.
     *
     * @return array
     */
    public function get_default_column_sorting(): array {
        return ['cached_file:impactscore' => SORT_DESC];
    }

    /**
     * Default filters.
     *
     * @return string[]
     */
    public function get_default_filters(): array {
        return ['cached_file:category', 'cached_file:filesize', 'cached_file:impactscore'];
    }

    /**
     * Default conditions.
     *
     * @return string[]
     */
    public function get_default_conditions(): array {
        return ['cached_file:category'];
    }
}
