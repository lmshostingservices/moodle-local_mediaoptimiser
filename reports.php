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
 * Summary reports, rendered from the stored breakdown of the latest completed run.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_mediaoptimiser\local\analyser;
use local_mediaoptimiser\output\tabs;

require_login();
admin_externalpage_setup('local_mediaoptimiser_reports');
$context = context_system::instance();
require_capability('local/mediaoptimiser:viewdashboard', $context);
\core\session\manager::write_close();

$c = 'local_mediaoptimiser';
$PAGE->set_url(new moodle_url('/local/mediaoptimiser/reports.php'));
$PAGE->set_title(get_string('reports', $c));
$PAGE->set_heading(get_string('pluginname', $c));

echo $OUTPUT->header();
echo tabs::render('reports');
echo html_writer::start_div('local-mo');

$latest = analyser::get_latest_run();
if (!$latest) {
    echo $OUTPUT->notification(get_string('never_analysed', $c), \core\output\notification::NOTIFY_INFO);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    die();
}

$breakdown = json_decode((string) $latest->breakdown, true) ?: [];

// Build a table whose numeric columns ($numeric, by index) are right-aligned.
$maketable = static function (array $head, array $rows, array $numeric): string {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm local-mo-table';
    $table->head = $head;
    $table->data = $rows;
    foreach ($numeric as $i) {
        $table->align[$i] = 'right';
    }
    return html_writer::table($table);
};

// By category.
$rows = [];
$categories = $breakdown['categories'] ?? [];
uasort($categories, static fn($a, $b) => $b['bytes'] <=> $a['bytes']);
foreach ($categories as $key => $cat) {
    $rows[] = [
        get_string('category_' . $key, $c),
        number_format($cat['files']),
        number_format($cat['instances']),
        display_size($cat['bytes']),
        display_size($cat['logicalbytes']),
        $cat['savingbytes'] ? display_size($cat['savingbytes']) : '-',
    ];
}
echo html_writer::tag('h3', get_string('bycategory', $c), ['class' => 'local-mo-h']);
$head = [
    get_string('category', $c),
    get_string('uniquefiles', $c),
    get_string('instances', $c),
    get_string('physical', $c),
    get_string('logicalbytes', $c),
    get_string('estsaving', $c),
];
echo $maketable($head, $rows, [1, 2, 3, 4, 5]);

// Image formats.
$rows = [];
$formats = $breakdown['imageformats'] ?? [];
uasort($formats, static fn($a, $b) => $b['bytes'] <=> $a['bytes']);
foreach ($formats as $mime => $f) {
    $rows[] = [s($mime), number_format($f['files']), number_format($f['instances']), display_size($f['bytes']),
        $f['savingbytes'] ? display_size($f['savingbytes']) : '-'];
}
if ($rows) {
    echo html_writer::tag('h3', get_string('imageformats', $c), ['class' => 'local-mo-h mt-4']);
    $head = [
        get_string('mimetype', $c),
        get_string('uniquefiles', $c),
        get_string('instances', $c),
        get_string('physical', $c),
        get_string('estsaving', $c),
    ];
    echo $maketable($head, $rows, [1, 2, 3, 4]);
}

// By component.
$rows = [];
foreach ($breakdown['components'] ?? [] as $component => $comp) {
    $rows[] = [html_writer::tag('code', s($component)), number_format($comp['instances']), display_size($comp['logicalbytes'])];
}
echo html_writer::tag('h3', get_string('bycomponent', $c), ['class' => 'local-mo-h mt-4']);
$head = [get_string('component', $c), get_string('instances', $c), get_string('logicalbytes', $c)];
echo $maketable($head, $rows, [1, 2]);

// Run history (growth trend).
$runs = $DB->get_records_select('local_mediaoptimiser_run', 'timefinished > 0', [], 'timefinished DESC', '*', 0, 14);
$rows = [];
foreach ($runs as $run) {
    $rows[] = [
        userdate($run->timefinished, get_string('strftimedatetimeshort', 'core_langconfig')),
        number_format($run->physicalfiles),
        display_size($run->physicalbytes),
        number_format($run->inserted) . ' / ' . number_format($run->updated) . ' / ' . number_format($run->deleted),
        format_time(max(1, $run->timefinished - $run->timestarted)),
    ];
}
echo html_writer::tag('h3', get_string('runhistory', $c), ['class' => 'local-mo-h mt-4']);
$head = [
    get_string('date'),
    get_string('uniquefiles', $c),
    get_string('physical', $c),
    get_string('runchanges', $c),
    get_string('duration', $c),
];
echo $maketable($head, $rows, [1, 2, 3, 4]);

echo html_writer::end_div();
echo $OUTPUT->footer();
