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

use moodle_url;
use tabobject;
use tabtree;

/**
 * Shared page navigation.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tabs {
    /**
     * Render the plugin's top-level tabs.
     *
     * @param string $current dashboard|files|reports
     * @return string
     */
    public static function render(string $current): string {
        global $OUTPUT;
        $c = 'local_mediaoptimiser';
        $tabs = [
            new tabobject('dashboard', new moodle_url('/local/mediaoptimiser/index.php'), get_string('dashboard', $c)),
            new tabobject('files', new moodle_url('/local/mediaoptimiser/files.php'), get_string('filebrowser', $c)),
            new tabobject('reports', new moodle_url('/local/mediaoptimiser/reports.php'), get_string('reports', $c)),
        ];
        return $OUTPUT->render(new tabtree($tabs, $current));
    }

    /**
     * Render the file browser preset pills.
     *
     * @param string $current
     * @return string
     */
    public static function presets(string $current): string {
        global $OUTPUT;
        $items = [];
        foreach (\local_mediaoptimiser\reportbuilder\local\systemreports\files::PRESETS as $preset) {
            $items[] = [
                'url' => (new moodle_url('/local/mediaoptimiser/files.php', ['preset' => $preset]))->out(false),
                'label' => get_string('preset_' . $preset, 'local_mediaoptimiser'),
                'active' => $preset === $current,
            ];
        }
        return $OUTPUT->render_from_template('local_mediaoptimiser/presets', ['items' => $items]);
    }
}
