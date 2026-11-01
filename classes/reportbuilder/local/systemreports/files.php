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

namespace local_mediaoptimiser\reportbuilder\local\systemreports;

use context_system;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\system_report;
use lang_string;
use local_mediaoptimiser\reportbuilder\local\entities\cached_file;

/**
 * File browser system report, with presets for the common questions administrators ask.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class files extends system_report {
    /** @var string[] Preset keys, in tab order. */
    public const PRESETS = ['impact', 'largest', 'shared', 'oldest', 'image', 'video', 'audio', 'pdf', 'backup', 'all'];

    /**
     * Build the report.
     */
    protected function initialise(): void {
        $entity = new cached_file();
        $alias = $entity->get_table_alias('local_mediaoptimiser_cache');
        $this->set_main_table('local_mediaoptimiser_cache', $alias);
        $this->add_entity($entity);
        $this->add_base_fields("{$alias}.id");

        $preset = $this->get_preset();
        $columns = ['filename', 'filesize', 'usagecount', 'impactscore', 'savingbytes', 'recommendations', 'component'];
        $sort = ['cached_file:impactscore', SORT_DESC];

        $p = database::generate_param_name();
        switch ($preset) {
            case 'impact':
                $this->add_base_condition_sql("{$alias}.impactscore >= :{$p}", [$p => 25]);
                break;
            case 'largest':
                $sort = ['cached_file:filesize', SORT_DESC];
                $columns = ['filename', 'mimetype', 'filesize', 'usagecount', 'savingbytes', 'component', 'timecreated'];
                break;
            case 'shared':
                $this->add_base_condition_sql("{$alias}.usagecount > :{$p}", [$p => 1]);
                $sort = ['cached_file:usagecount', SORT_DESC];
                $columns = ['filename', 'mimetype', 'filesize', 'usagecount', 'component'];
                break;
            case 'oldest':
                $this->add_base_condition_sql("{$alias}.filesize > :{$p}", [$p => 1048576]);
                $sort = ['cached_file:timecreated', SORT_ASC];
                $columns = ['filename', 'mimetype', 'filesize', 'timecreated', 'usagecount', 'component'];
                break;
            case 'image':
                $columns = ['filename', 'mimetype', 'filesize', 'dimensions', 'impactscore', 'savingbytes', 'recommendations'];
                $this->add_base_condition_simple("{$alias}.category", $preset);
                $sort = ['cached_file:filesize', SORT_DESC];
                break;
            case 'video':
            case 'audio':
            case 'pdf':
            case 'backup':
                $this->add_base_condition_simple("{$alias}.category", $preset);
                $sort = ['cached_file:filesize', SORT_DESC];
                break;
            case 'all':
                $columns = ['filename', 'mimetype', 'category', 'filesize', 'usagecount', 'impactscore', 'savingbytes',
                    'component'];
                $sort = ['cached_file:filesize', SORT_DESC];
                break;
        }

        $this->add_columns_from_entities(array_map(static fn(string $c): string => "cached_file:{$c}", $columns));
        $this->set_initial_sort_column($sort[0], $sort[1]);

        $this->add_filters_from_entities([
            'cached_file:filename',
            'cached_file:category',
            'cached_file:mimetype',
            'cached_file:filesize',
            'cached_file:usagecount',
            'cached_file:impactscore',
            'cached_file:imagewidth',
            'cached_file:component',
            'cached_file:timecreated',
        ]);

        $this->set_default_per_page(50);
        $this->set_default_no_results_notice(new lang_string('nofiles', 'local_mediaoptimiser'));
        $this->set_downloadable(true, get_string('downloadname', 'local_mediaoptimiser', $preset));
    }

    /**
     * Current preset (validated).
     *
     * @return string
     */
    public function get_preset(): string {
        $preset = (string) $this->get_parameter('preset', 'impact', PARAM_ALPHA);
        return in_array($preset, self::PRESETS, true) ? $preset : 'impact';
    }

    /**
     * Access check, used for initial render and every AJAX reload/download.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return has_capability('local/mediaoptimiser:viewdashboard', context_system::instance());
    }

    /**
     * Report name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('filebrowser', 'local_mediaoptimiser');
    }
}
