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
 * Admin settings and navigation for local_mediaoptimiser.
 *
 * This file is read whenever the admin tree is built, so it deliberately loads nothing else.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('localplugins', new admin_category(
    'local_mediaoptimiser_cat',
    new lang_string('pluginname', 'local_mediaoptimiser')
));

$ADMIN->add('local_mediaoptimiser_cat', new admin_externalpage(
    'local_mediaoptimiser_dashboard',
    new lang_string('dashboard', 'local_mediaoptimiser'),
    new moodle_url('/local/mediaoptimiser/index.php'),
    'local/mediaoptimiser:viewdashboard'
));
$ADMIN->add('local_mediaoptimiser_cat', new admin_externalpage(
    'local_mediaoptimiser_files',
    new lang_string('filebrowser', 'local_mediaoptimiser'),
    new moodle_url('/local/mediaoptimiser/files.php'),
    'local/mediaoptimiser:viewdashboard'
));
$ADMIN->add('local_mediaoptimiser_cat', new admin_externalpage(
    'local_mediaoptimiser_reports',
    new lang_string('reports', 'local_mediaoptimiser'),
    new moodle_url('/local/mediaoptimiser/reports.php'),
    'local/mediaoptimiser:viewdashboard'
));

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_mediaoptimiser_settings', new lang_string('settings', 'local_mediaoptimiser'));
    $ADMIN->add('local_mediaoptimiser_cat', $settings);

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_mediaoptimiser/scopeheading',
            new lang_string('settings_scope', 'local_mediaoptimiser'),
            ''
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_mediaoptimiser/excludedrafts',
            new lang_string('settings_excludedrafts', 'local_mediaoptimiser'),
            new lang_string('settings_excludedrafts_desc', 'local_mediaoptimiser'),
            1
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_mediaoptimiser/excludesystem',
            new lang_string('settings_excludesystem', 'local_mediaoptimiser'),
            new lang_string('settings_excludesystem_desc', 'local_mediaoptimiser'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_mediaoptimiser/loadheading',
            new lang_string('settings_load', 'local_mediaoptimiser'),
            new lang_string('settings_load_desc', 'local_mediaoptimiser')
        ));
        $settings->add(new admin_setting_configduration(
            'local_mediaoptimiser/scaninterval',
            new lang_string('settings_scaninterval', 'local_mediaoptimiser'),
            new lang_string('settings_scaninterval_desc', 'local_mediaoptimiser'),
            DAYSECS,
            HOURSECS
        ));
        $settings->add(new admin_setting_configduration(
            'local_mediaoptimiser/timelimit',
            new lang_string('settings_timelimit', 'local_mediaoptimiser'),
            new lang_string('settings_timelimit_desc', 'local_mediaoptimiser'),
            5 * MINSECS,
            MINSECS
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_mediaoptimiser/probeimages',
            new lang_string('settings_probeimages', 'local_mediaoptimiser'),
            new lang_string('settings_probeimages_desc', 'local_mediaoptimiser'),
            1
        ));
    }
}
