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

namespace local_mediaoptimiser\output;

use local_mediaoptimiser\local\analyser;
use local_mediaoptimiser\local\scorer;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Dashboard view model. Reads only the run summary and two indexed top-10 lists.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard implements renderable, templatable {
    /** @var bool Whether the viewer may queue a run. */
    protected bool $canmanage;

    /** @var bool Whether an on-demand run is waiting in the queue. */
    protected bool $queued;

    /**
     * Constructor.
     *
     * @param bool $canmanage
     * @param bool $queued
     */
    public function __construct(bool $canmanage, bool $queued) {
        $this->canmanage = $canmanage;
        $this->queued = $queued;
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $c = 'local_mediaoptimiser';

        $latest = analyser::get_latest_run();
        $current = analyser::get_current_run();

        $data = [
            'canmanage' => $this->canmanage,
            'actionurl' => (new moodle_url('/local/mediaoptimiser/index.php'))->out(false),
            'sesskey' => sesskey(),
            'hasrun' => (bool) $latest,
            'never' => !$latest,
        ];

        if ($current) {
            $data['status'] = get_string('runinprogress', $c, [
                'stage' => get_string('stage_' . (int) $current->stage, $c),
                'processed' => number_format((int) $current->processed),
            ]);
            $data['running'] = true;
        } else if ($this->queued) {
            $data['status'] = get_string('runqueued', $c);
            $data['running'] = true;
        }

        if (!$latest) {
            return $data;
        }

        $data['lastrun'] = get_string('lastrun', $c, [
            'time' => userdate($latest->timefinished),
            'duration' => format_time(max(1, $latest->timefinished - $latest->timestarted)),
            'slices' => (int) $latest->slices,
        ]);

        $physical = (int) $latest->physicalbytes;
        $data['cards'] = [
            ['label' => get_string('physical', $c), 'value' => display_size($physical),
                'sub' => get_string('physical_desc', $c, number_format((int) $latest->physicalfiles)), 'tone' => 'primary'],
            ['label' => get_string('estsaving', $c), 'value' => display_size((int) $latest->savingbytes),
                'sub' => get_string('estsaving_desc', $c), 'tone' => 'warning',
                'percent' => $physical ? round(100 * $latest->savingbytes / $physical) . '%' : null],
            ['label' => get_string('highimpact', $c), 'value' => number_format((int) $latest->highimpact),
                'sub' => get_string('highimpact_desc', $c), 'tone' => 'danger',
                'url' => (new moodle_url('/local/mediaoptimiser/files.php', ['preset' => 'impact']))->out(false)],
            ['label' => get_string('dedup', $c),
                'value' => display_size(max(0, (int) $latest->logicalbytes - $physical)),
                'sub' => get_string('dedup_desc', $c), 'tone' => 'success'],
            ['label' => get_string('duplicates', $c), 'value' => number_format((int) $latest->duplicategroups),
                'sub' => get_string('duplicates_desc', $c), 'tone' => 'info',
                'url' => (new moodle_url('/local/mediaoptimiser/files.php', ['preset' => 'shared']))->out(false)],
        ];

        // Category bars.
        $breakdown = json_decode((string) $latest->breakdown, true) ?: [];
        $categories = $breakdown['categories'] ?? [];
        uasort($categories, static fn($a, $b) => $b['bytes'] <=> $a['bytes']);
        $data['categories'] = [];
        foreach ($categories as $key => $cat) {
            $share = $physical ? 100 * $cat['bytes'] / $physical : 0;
            $data['categories'][] = [
                'key' => $key,
                'label' => get_string('category_' . $key, $c),
                'filecount' => get_string($cat['files'] === 1 ? 'filecount_one' : 'filecount', $c, number_format($cat['files'])),
                'size' => display_size($cat['bytes']),
                'saving' => $cat['savingbytes'] ? display_size($cat['savingbytes']) : '-',
                'share' => round($share, 1),
                'width' => max(0.5, round($share, 1)),
                'url' => in_array($key, ['image', 'video', 'audio', 'pdf', 'backup'], true)
                    ? (new moodle_url('/local/mediaoptimiser/files.php', ['preset' => $key]))->out(false) : null,
            ];
        }

        $data['impact'] = $this->top($output, 'impactscore DESC, filesize DESC', 'impactscore >= 25');
        $data['largest'] = $this->top($output, 'filesize DESC', '');
        $data['impacturl'] = (new moodle_url('/local/mediaoptimiser/files.php', ['preset' => 'impact']))->out(false);
        $data['largesturl'] = (new moodle_url('/local/mediaoptimiser/files.php', ['preset' => 'largest']))->out(false);

        return $data;
    }

    /**
     * Ten rows from the cache table using an index-backed sort.
     *
     * @param renderer_base $output
     * @param string $sort
     * @param string $where
     * @return array
     */
    protected function top(renderer_base $output, string $sort, string $where): array {
        global $DB;
        $rows = $DB->get_records_select(
            'local_mediaoptimiser_cache',
            $where ?: '1 = 1',
            [],
            $sort,
            'id, contenthash, filename, mimetype, filesize, usagecount, imagewidth, imageheight, impactscore, savingbytes',
            0,
            10
        );
        $out = [];
        foreach ($rows as $r) {
            $recs = scorer::recommendations(
                $r->mimetype,
                (int) $r->filesize,
                (int) $r->imagewidth,
                (int) $r->imageheight,
                (int) $r->usagecount
            );
            $out[] = [
                'filename' => $r->filename,
                'icon' => $output->pix_icon(file_mimetype_icon($r->mimetype), '', 'moodle', ['class' => 'icon']),
                'url' => (new moodle_url('/local/mediaoptimiser/locations.php', ['hash' => $r->contenthash]))->out(false),
                'mimetype' => $r->mimetype,
                'size' => display_size((int) $r->filesize),
                'usage' => (int) $r->usagecount,
                'score' => (int) $r->impactscore,
                'severity' => scorer::severity((int) $r->impactscore),
                'saving' => $r->savingbytes ? display_size((int) $r->savingbytes) : '-',
                'rec' => $recs[0] ?? get_string('rec_none', 'local_mediaoptimiser'),
            ];
        }
        return $out;
    }
}
