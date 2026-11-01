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
 * Media Optimiser dashboard. Reads precomputed data only; never aggregates {files}.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_mediaoptimiser\output\dashboard;
use local_mediaoptimiser\output\tabs;
use local_mediaoptimiser\task\analyse_files_adhoc;

require_login();
admin_externalpage_setup('local_mediaoptimiser_dashboard');
$context = context_system::instance();
require_capability('local/mediaoptimiser:viewdashboard', $context);
$canmanage = has_capability('local/mediaoptimiser:manage', $context);

$url = new moodle_url('/local/mediaoptimiser/index.php');

if (optional_param('action', '', PARAM_ALPHA) === 'analyse') {
    require_sesskey();
    require_capability('local/mediaoptimiser:manage', $context);
    $queued = analyse_files_adhoc::queue();
    redirect(
        $url,
        get_string($queued ? 'analysis_queued' : 'analysis_alreadyqueued', 'local_mediaoptimiser'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Release the session lock before rendering so other tabs are not blocked.
\core\session\manager::write_close();

$PAGE->set_url($url);
$PAGE->set_title(get_string('pluginname', 'local_mediaoptimiser'));
$PAGE->set_heading(get_string('pluginname', 'local_mediaoptimiser'));

$renderable = new dashboard($canmanage, analyse_files_adhoc::is_queued());

echo $OUTPUT->header();
echo tabs::render('dashboard');
echo $OUTPUT->render_from_template('local_mediaoptimiser/dashboard', $renderable->export_for_template($OUTPUT));
echo $OUTPUT->footer();
