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

/**
 * File browser: a Report builder system report over the indexed cache table (sortable, filterable, downloadable).
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core_reportbuilder\system_report_factory;
use local_mediaoptimiser\output\tabs;
use local_mediaoptimiser\reportbuilder\local\systemreports\files;

$preset = optional_param('preset', 'impact', PARAM_ALPHA);
if (!in_array($preset, files::PRESETS, true)) {
    $preset = 'impact';
}

require_login();
admin_externalpage_setup('local_mediaoptimiser_files', '', ['preset' => $preset]);
$context = context_system::instance();
require_capability('local/mediaoptimiser:viewdashboard', $context);
// The session stays open: Report builder keeps sort and paging state in it.

$PAGE->set_url(new moodle_url('/local/mediaoptimiser/files.php', ['preset' => $preset]));
$PAGE->set_title(get_string('filebrowser', 'local_mediaoptimiser'));
$PAGE->set_heading(get_string('pluginname', 'local_mediaoptimiser'));

$report = system_report_factory::create(files::class, $context, '', '', 0, ['preset' => $preset]);

echo $OUTPUT->header();
echo tabs::render('files');
echo tabs::presets($preset);
echo $report->output();
echo $OUTPUT->footer();
