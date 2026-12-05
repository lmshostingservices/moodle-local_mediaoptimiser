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
 * English strings for local_mediaoptimiser.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['analysis_alreadyqueued'] = 'An analysis is already queued. It will run on the next cron cycle.';
$string['analysis_queued'] = 'Analysis queued. It runs in short background slices, so the site stays responsive. Refresh this page to see progress.';
$string['bycategory'] = 'Storage by file type';
$string['bycomponent'] = 'Storage by Moodle component';
$string['category'] = 'Type';
$string['category_audio'] = 'Audio';
$string['category_backup'] = 'Moodle backups';
$string['category_image'] = 'Images';
$string['category_office'] = 'Office documents';
$string['category_other'] = 'Other';
$string['category_pdf'] = 'PDFs';
$string['category_video'] = 'Videos';
$string['category_zip'] = 'Archives and packages';
$string['component'] = 'Component';
$string['contextunknown'] = 'Unknown context ({$a})';
$string['dashboard'] = 'Dashboard';
$string['datasource_files'] = 'Media Optimiser files';
$string['dedup'] = 'Saved by Moodle deduplication';
$string['dedup_desc'] = 'Identical files are stored once';
$string['dimensions'] = 'Dimensions';
$string['dimensions_value'] = '{$a->width} × {$a->height} px';
$string['downloadname'] = 'media-optimiser-{$a}';
$string['duplicates'] = 'Shared files';
$string['duplicates_desc'] = 'Content used in more than one place';
$string['duration'] = 'Duration';
$string['entity_file'] = 'Analysed file';
$string['estsaving'] = 'Estimated saving';
$string['estsaving_desc'] = 'If the flagged files were optimised';
$string['filebrowser'] = 'File browser';
$string['filecount'] = '{$a} files';
$string['filecount_one'] = '1 file';
$string['filename'] = 'File name';
$string['filesize'] = 'Size';
$string['firstuploaded'] = 'First uploaded';
$string['highimpact'] = 'High-impact files';
$string['highimpact_desc'] = 'Impact score 50 or more';
$string['imageformats'] = 'Image formats';
$string['imagewidth'] = 'Image width (px)';
$string['impactscore'] = 'Impact';
$string['instances'] = 'File records';
$string['lastrun'] = 'Last analysed {$a->time}. Took {$a->duration} over {$a->slices} background slices.';
$string['location_area'] = 'File area';
$string['location_context'] = 'Location';
$string['locations'] = 'Where this file is used';
$string['locations_desc'] = 'Every place this content appears. Moodle stores it once, so replacing it with an optimised version in each place is what frees the space.';
$string['locations_more'] = 'Showing the first {$a} locations.';
$string['logicalbytes'] = 'Logical size';
$string['mediaoptimiser:manage'] = 'Run Media Optimiser analysis';
$string['mediaoptimiser:viewdashboard'] = 'View Media Optimiser dashboard and reports';
$string['mimetype'] = 'File format';
$string['never_analysed'] = 'No analysis has finished yet. Select Run analysis now, or wait for the next scheduled run.';
$string['nofiles'] = 'No files match. Change the filters, or run the analysis if it has not finished yet.';
$string['notfound'] = 'That file is no longer on this site. It may have been deleted since the last analysis.';
$string['physical'] = 'Storage used';
$string['physical_desc'] = '{$a} unique files on disk';
$string['pluginname'] = 'Media Optimiser';
$string['potential'] = 'Potential saving';
$string['preset_all'] = 'All files';
$string['preset_audio'] = 'Audio';
$string['preset_backup'] = 'Backups';
$string['preset_image'] = 'Images';
$string['preset_impact'] = 'Highest impact';
$string['preset_largest'] = 'Largest';
$string['preset_oldest'] = 'Oldest large files';
$string['preset_pdf'] = 'PDFs';
$string['preset_shared'] = 'Used in many places';
$string['preset_video'] = 'Videos';
$string['privacy:metadata'] = 'Media Optimiser stores file statistics keyed by file content hash. It stores no user ids, and each entry is removed on the next scan after its file is deleted.';
$string['rec_backup'] = 'Check whether this backup is still needed. Download it to external storage and delete it from Moodle if not.';
$string['rec_gif'] = 'Large GIF. Convert animations to MP4 or WebM, or stills to WebP (about 50% smaller).';
$string['rec_jpeg'] = 'Re-compress this JPEG at quality 80, or convert it to WebP (about 35% smaller).';
$string['rec_largeaudio'] = 'Large audio file. For speech, 64–96 kbps mono is plenty.';
$string['rec_legacyimage'] = 'Uncompressed BMP or TIFF. Convert it to WebP or JPEG (about 90% smaller).';
$string['rec_losslessaudio'] = 'Uncompressed audio. Convert it to MP3 or AAC at 128 kbps (about 85% smaller).';
$string['rec_none'] = 'No action needed';
$string['rec_pdf'] = 'Compress this PDF. Reducing embedded image resolution usually saves 30–50%.';
$string['rec_pdfhuge'] = 'Very large PDF, probably high-resolution scans. Re-save it at 150 dpi with OCR.';
$string['rec_png'] = 'Convert this PNG photo or screenshot to WebP (about 70% smaller).';
$string['rec_resize'] = 'Resize from {$a->width} × {$a->height} px to {$a->max} × {$a->newheight} px. Larger images are wasted on screen.';
$string['rec_shared'] = 'Used in {$a} places. Optimising it once and replacing each copy saves the space everywhere.';
$string['rec_video'] = 'Transcode to H.264 MP4 at 720p, or host it on a video service and embed it.';
$string['rec_videohuge'] = 'Very large video. Host it on a video platform or CDN and embed it in Moodle.';
$string['rec_videolarge'] = 'Large video. Transcode to H.264 720p (about 55% smaller) or host it externally.';
$string['rec_zip'] = 'Large archive or SCORM package. Check it for embedded high-resolution video or images.';
$string['recommendations'] = 'Recommendations';
$string['reports'] = 'Reports';
$string['run_analysis'] = 'Run analysis now';
$string['runchanges'] = 'New / changed / removed';
$string['runhistory'] = 'Analysis history';
$string['runinprogress'] = 'Analysis in progress: {$a->stage}, {$a->processed} unique files checked so far.';
$string['runqueued'] = 'Analysis queued. It starts on the next cron run.';
$string['settings'] = 'Settings';
$string['settings_excludedrafts'] = 'Exclude draft files';
$string['settings_excludedrafts_desc'] = 'Ignore files in user draft areas. Moodle deletes these automatically after a few days.';
$string['settings_excludesystem'] = 'Exclude system files';
$string['settings_excludesystem_desc'] = 'Ignore site logos, core images, theme files and H5P libraries.';
$string['settings_load'] = 'Server load';
$string['settings_load_desc'] = 'The analysis runs in short slices in the background. After the first run, only new or changed files are processed.';
$string['settings_probeimages'] = 'Read image dimensions';
$string['settings_probeimages_desc'] = 'Read the first 256 KB of each new image to find its pixel size, so oversized images can be flagged. Works with object storage (tool_objectfs) without downloading whole files.';
$string['settings_scaninterval'] = 'Analyse every';
$string['settings_scaninterval_desc'] = 'How often a new analysis starts. The scheduled task checks hourly and does nothing until this time has passed.';
$string['settings_scope'] = 'What to analyse';
$string['settings_timelimit'] = 'Time limit per slice';
$string['settings_timelimit_desc'] = 'Longest time one cron run spends on the analysis before pausing. Unfinished work continues on the next run.';
$string['shared'] = 'Used in';
$string['showlocations'] = 'Show where this file is used';
$string['stage_0'] = 'scanning files';
$string['stage_1'] = 'removing deleted files';
$string['stage_2'] = 'reading image sizes';
$string['stage_3'] = 'building the summary';
$string['stage_4'] = 'finished';
$string['task_analyse_files'] = 'Analyse site files for optimisation opportunities';
$string['top_impact'] = 'Fix these first';
$string['top_largest'] = 'Largest files';
$string['uniquefiles'] = 'Unique files';
$string['usagecount'] = 'Used in';
$string['viewall'] = 'View all';
