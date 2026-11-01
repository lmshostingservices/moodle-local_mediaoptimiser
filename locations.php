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
 * Where a piece of content is used: every file record sharing a content hash, with a link to its context.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_mediaoptimiser\local\analyser;
use local_mediaoptimiser\local\scorer;
use local_mediaoptimiser\output\tabs;

$hash = required_param('hash', PARAM_ALPHANUM);
$limit = 200;

require_login();
admin_externalpage_setup(
    'local_mediaoptimiser_files',
    '',
    ['hash' => $hash],
    new moodle_url('/local/mediaoptimiser/locations.php')
);
$context = context_system::instance();
require_capability('local/mediaoptimiser:viewdashboard', $context);
\core\session\manager::write_close();

$c = 'local_mediaoptimiser';
$PAGE->set_url(new moodle_url('/local/mediaoptimiser/locations.php', ['hash' => $hash]));
$PAGE->set_title(get_string('locations', $c));
$PAGE->set_heading(get_string('pluginname', $c));

// Both lookups use the contenthash indexes.
$cached = $DB->get_record('local_mediaoptimiser_cache', ['contenthash' => $hash]);
[$scope, $params] = analyser::scope_sql('f');
$params['hash'] = $hash;
$records = $DB->get_records_sql("SELECT f.id, f.contextid, f.component, f.filearea, f.itemid, f.filepath, f.filename,
                                        f.filesize, f.timecreated
                                   FROM {files} f
                                  WHERE f.contenthash = :hash AND {$scope}
                               ORDER BY f.timecreated", $params, 0, $limit);

echo $OUTPUT->header();
echo tabs::render('files');
echo html_writer::start_div('local-mo local-mo-locations');

if (!$records) {
    echo $OUTPUT->notification(get_string('notfound', $c), \core\output\notification::NOTIFY_WARNING);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    die();
}

$first = reset($records);
$mimetype = $cached->mimetype ?? 'application/octet-stream';
echo html_writer::tag('h3', $OUTPUT->pix_icon(file_mimetype_icon($mimetype), '') . s($first->filename), ['class' => 'local-mo-h']);
echo html_writer::div(s($mimetype) . ' · ' . display_size((int) $first->filesize) . ' · ' .
    html_writer::span(s($hash), 'local-mo-hash'), 'mb-2');

if ($cached) {
    $recs = scorer::recommendations(
        $cached->mimetype,
        (int) $cached->filesize,
        (int) $cached->imagewidth,
        (int) $cached->imageheight,
        (int) $cached->usagecount
    );
    if ($recs) {
        echo html_writer::alist(array_map('s', $recs), ['class' => 'local-mo-recs mb-3']);
    }
}
echo html_writer::tag('p', get_string('locations_desc', $c), ['class' => 'text-muted']);

$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm local-mo-table';
$table->head = [get_string('location_context', $c), get_string('component', $c), get_string('location_area', $c),
    get_string('filename', $c), get_string('firstuploaded', $c)];
foreach ($records as $r) {
    $ctx = context::instance_by_id($r->contextid, IGNORE_MISSING);
    if ($ctx) {
        $name = $ctx->get_context_name(false, true);
        $link = html_writer::link($ctx->get_url(), s($name));
    } else {
        $link = get_string('contextunknown', $c, $r->contextid);
    }
    $table->data[] = [
        $link,
        html_writer::tag('code', s($r->component)),
        s($r->filearea) . ' #' . (int) $r->itemid,
        s($r->filepath . $r->filename),
        userdate($r->timecreated, get_string('strftimedate', 'core_langconfig')),
    ];
}
echo html_writer::table($table);
if (count($records) >= $limit) {
    echo html_writer::tag('p', get_string('locations_more', $c, $limit), ['class' => 'text-muted']);
}

echo html_writer::end_div();
echo $OUTPUT->footer();
