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
 * Upgrade steps for local_mediaoptimiser.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute local_mediaoptimiser upgrade from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_mediaoptimiser_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026110100) {
        // Version 2.0.0: the 1.x cache table is a pure, rebuildable cache with a different shape (no category/usage
        // columns, a TEXT recommendations column on every row, no indexes). Altering it in place on a large
        // site would mean adding NOT NULL columns to hundreds of thousands of rows inside the upgrade, which
        // locks the table for minutes. Dropping and recreating is instant; the incremental scanner rebuilds it.
        $table = new xmldb_table('local_mediaoptimiser_cache');
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }
        $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_mediaoptimiser_cache');

        $table = new xmldb_table('local_mediaoptimiser_run');
        if (!$dbman->table_exists($table)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_mediaoptimiser_run');
        }

        // Settings that were read in 1.x but never had a sensible meaning are left as-is; new settings get defaults
        // from settings.php on the upgrade settings page.

        upgrade_plugin_savepoint(true, 2026110100, 'local', 'mediaoptimiser');
    }

    return true;
}
