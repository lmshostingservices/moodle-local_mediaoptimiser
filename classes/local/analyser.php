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

namespace local_mediaoptimiser\local;

use core\lock\lock_config;
use stdClass;

/**
 * Incremental, resumable, time-bounded file scanner.
 *
 * Design goals (each one fixes a 1.x resource problem):
 *  - Never aggregate the whole {files} table in one statement. The scan walks {files} in contenthash order using
 *    keyset pagination ("contenthash > :lasthash ... ORDER BY contenthash LIMIT n"), which is served by the core
 *    contenthash index, so every query touches a small, bounded slice of the table.
 *  - Never rewrite unchanged rows. Each slice is compared to the cache in one batched read; only new content is
 *    inserted (in bulk) and only rows whose usage/size/name actually changed are updated.
 *  - Never run unbounded. Work happens in slices with a wall-clock budget; progress is persisted per chunk so the
 *    next cron run (or the next ad hoc slice) resumes exactly where the last one stopped.
 *  - Never run twice at once. A named lock serialises the scheduled task and on-demand runs.
 *  - Never download whole files. Image dimensions come from the first 256 KB of the stream, read through the
 *    file_system API (so tool_objectfs / S3 / Vultr object storage work) without touching the shared MUC caches.
 *  - All dashboard numbers are computed once per completed run and stored, so page views cost a few indexed reads.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyser {
    /** @var int Walking {files} for new/changed content. */
    public const STAGE_SCAN = 0;
    /** @var int Removing cache rows whose content no longer exists in scope. */
    public const STAGE_PURGE = 1;
    /** @var int Reading image headers for pixel dimensions. */
    public const STAGE_PROBE = 2;
    /** @var int Building the dashboard summary. */
    public const STAGE_SUMMARISE = 3;
    /** @var int Finished. */
    public const STAGE_DONE = 4;

    /** @var int Bytes read from the start of an image to find its dimensions. */
    public const PROBE_BYTES = 262144;

    /** @var string Cache table. */
    private const TABLE = 'local_mediaoptimiser_cache';

    /** @var string Run table. */
    private const RUNTABLE = 'local_mediaoptimiser_run';

    /** @var int Distinct contents per scan query (kept <= 1000 for Oracle/MSSQL IN-list limits). */
    private int $chunksize;

    /** @var int Images probed per probe batch. */
    private int $probechunk;

    /** @var int Cache ids examined per purge window. */
    private int $purgewindow;

    /** @var bool Emit progress through mtrace. */
    private bool $verbose;

    /**
     * Constructor.
     *
     * @param int $chunksize
     * @param int $probechunk
     * @param int $purgewindow
     * @param bool $verbose
     */
    public function __construct(
        int $chunksize = 1000,
        int $probechunk = 100,
        int $purgewindow = 20000,
        bool $verbose = true
    ) {
        $this->chunksize = max(1, min(1000, $chunksize));
        $this->probechunk = max(1, $probechunk);
        $this->purgewindow = max(1, $purgewindow);
        $this->verbose = $verbose;
    }

    /**
     * SQL fragment restricting {files} rows to the analysis scope.
     *
     * @param string $alias Table alias of {files}.
     * @return array [string $sql, array $params]
     */
    public static function scope_sql(string $alias = 'f'): array {
        $config = get_config('local_mediaoptimiser');
        $sql = "{$alias}.filesize > 0 AND {$alias}.filename <> :mo_dot";
        $params = ['mo_dot' => '.'];
        if (!empty($config->excludedrafts)) {
            $sql .= " AND {$alias}.filearea <> :mo_draft";
            $params['mo_draft'] = 'draft';
        }
        if (!empty($config->excludesystem)) {
            // Site-level system assets: core images, admin/site logos, H5P libraries and theme files.
            $sql .= " AND {$alias}.component NOT IN (:mo_c1, :mo_c2, :mo_c3) AND {$alias}.component NOT LIKE :mo_theme";
            $params += ['mo_c1' => 'core', 'mo_c2' => 'core_admin', 'mo_c3' => 'core_h5p', 'mo_theme' => 'theme\_%'];
        }
        return [$sql, $params];
    }

    /**
     * The run currently in progress, if any.
     *
     * @return stdClass|null
     */
    public static function get_current_run(): ?stdClass {
        global $DB;
        $runs = $DB->get_records(self::RUNTABLE, ['timefinished' => 0], 'id DESC', '*', 0, 1);
        return $runs ? reset($runs) : null;
    }

    /**
     * The most recent completed run, if any.
     *
     * @return stdClass|null
     */
    public static function get_latest_run(): ?stdClass {
        global $DB;
        $runs = $DB->get_records_select(self::RUNTABLE, 'timefinished > 0', [], 'timefinished DESC, id DESC', '*', 0, 1);
        return $runs ? reset($runs) : null;
    }

    /**
     * Whether a new run should start now according to the configured interval.
     *
     * @return bool
     */
    public static function is_due(): bool {
        $latest = self::get_latest_run();
        if (!$latest) {
            return true;
        }
        $interval = (int) get_config('local_mediaoptimiser', 'scaninterval');
        if ($interval <= 0) {
            $interval = DAYSECS;
        }
        return ($latest->timestarted + $interval) <= time();
    }

    /**
     * Execute one bounded slice of work.
     *
     * @param int $timelimit Seconds of wall-clock time to spend. At least one unit of work is always done.
     * @param bool $forcenew Start a new run even if the interval has not elapsed (on-demand runs).
     * @return stdClass|null The run worked on, or null if nothing was due or another process holds the lock.
     */
    public function run_slice(int $timelimit, bool $forcenew = false): ?stdClass {
        $factory = lock_config::get_lock_factory('local_mediaoptimiser');
        $lock = $factory->get_lock('scan', 0, max(HOURSECS, $timelimit * 4));
        if (!$lock) {
            $this->trace('another scan is in progress; skipping.');
            return null;
        }

        try {
            $run = self::get_current_run();
            if (!$run) {
                if (!$forcenew && !self::is_due()) {
                    $this->trace('not due yet; nothing to do.');
                    return null;
                }
                $run = $this->start_run();
            }
            return $this->work($run, time() + max(0, $timelimit));
        } finally {
            $lock->release();
        }
    }

    /**
     * Create a new run record.
     *
     * @return stdClass
     */
    private function start_run(): stdClass {
        global $DB;
        $run = (object) [
            'timestarted' => time(),
            'timefinished' => 0,
            'stage' => self::STAGE_SCAN,
            'lasthash' => '',
            'slices' => 0,
            'processed' => 0,
            'inserted' => 0,
            'updated' => 0,
            'deleted' => 0,
            'probedcount' => 0,
        ];
        $run->id = $DB->insert_record(self::RUNTABLE, $run);
        $this->trace("started run {$run->id}.");
        return $run;
    }

    /**
     * Advance the run through its stages until done or the deadline passes.
     *
     * @param stdClass $run
     * @param int $deadline Unix time.
     * @return stdClass
     */
    private function work(stdClass $run, int $deadline): stdClass {
        global $DB;

        $run->slices++;
        $DB->set_field(self::RUNTABLE, 'slices', $run->slices, ['id' => $run->id]);

        do {
            switch ((int) $run->stage) {
                case self::STAGE_SCAN:
                    if ($this->scan_chunk($run)) {
                        $this->advance($run, self::STAGE_PURGE, '0');
                    }
                    break;
                case self::STAGE_PURGE:
                    if ($this->purge_window($run)) {
                        $probe = (bool) get_config('local_mediaoptimiser', 'probeimages');
                        $this->advance($run, $probe ? self::STAGE_PROBE : self::STAGE_SUMMARISE, '');
                    }
                    break;
                case self::STAGE_PROBE:
                    if ($this->probe_chunk($run)) {
                        $this->advance($run, self::STAGE_SUMMARISE, '');
                    }
                    break;
                case self::STAGE_SUMMARISE:
                    $this->summarise($run);
                    break;
                default:
                    // Defensive: an unknown stage means a corrupt run; close it so a fresh one can start.
                    $run->stage = self::STAGE_DONE;
                    $run->timefinished = time();
                    $DB->update_record(self::RUNTABLE, $run);
            }
        } while ((int) $run->stage !== self::STAGE_DONE && time() < $deadline);

        if ((int) $run->stage !== self::STAGE_DONE) {
            $this->trace(sprintf(
                'time budget used; run %d paused at stage %d after %d files (resumes next slice).',
                $run->id,
                $run->stage,
                $run->processed
            ));
        }
        return $run;
    }

    /**
     * Move a run to its next stage.
     *
     * @param stdClass $run
     * @param int $stage
     * @param string $position Initial position marker for the new stage.
     */
    private function advance(stdClass $run, int $stage, string $position): void {
        global $DB;
        $run->stage = $stage;
        $run->lasthash = $position;
        $DB->update_record(self::RUNTABLE, $run);
    }

    /**
     * Process the next keyset chunk of {files}.
     *
     * @param stdClass $run
     * @return bool True when the end of {files} has been reached.
     */
    private function scan_chunk(stdClass $run): bool {
        global $DB;

        [$scope, $params] = self::scope_sql('f');
        $params['lasthash'] = (string) $run->lasthash;

        $sql = "SELECT f.contenthash,
                       COUNT(1) AS usagecount,
                       MAX(f.filesize) AS filesize,
                       MAX(f.mimetype) AS mimetype,
                       MIN(f.filename) AS filename,
                       MIN(f.component) AS component,
                       MIN(f.timecreated) AS timecreated
                  FROM {files} f
                 WHERE f.contenthash > :lasthash
                   AND {$scope}
              GROUP BY f.contenthash
              ORDER BY f.contenthash";
        $rows = $DB->get_records_sql($sql, $params, 0, $this->chunksize);
        if (!$rows) {
            return true;
        }

        $hashes = array_keys($rows);
        $existing = [];
        $fields = 'id, contenthash, mimetype, filesize, usagecount, filename, component, timecreated, imagewidth, ' .
            'imageheight, probed';
        foreach ($DB->get_records_list(self::TABLE, 'contenthash', $hashes, '', $fields) as $rec) {
            $existing[$rec->contenthash] = $rec;
        }

        $probe = (bool) get_config('local_mediaoptimiser', 'probeimages');
        $now = time();
        $inserts = [];
        $updates = [];

        foreach ($rows as $hash => $row) {
            $current = self::normalise($row);
            if (!isset($existing[$hash])) {
                $current->imagewidth = null;
                $current->imageheight = null;
                $current->probed = ($probe && scorer::needs_probe($current->mimetype)) ? 0 : 1;
                $inserts[] = self::with_scores($current, $now);
                continue;
            }

            $old = $existing[$hash];
            $changed = (int) $old->usagecount !== $current->usagecount
                || (int) $old->filesize !== $current->filesize
                || (int) $old->timecreated !== $current->timecreated
                || $old->mimetype !== $current->mimetype
                || $old->filename !== $current->filename
                || $old->component !== $current->component;
            if (!$changed) {
                continue;
            }
            $current->id = $old->id;
            $current->imagewidth = $old->imagewidth;
            $current->imageheight = $old->imageheight;
            $current->probed = $old->probed;
            $updates[] = self::with_scores($current, $now);
        }

        $transaction = $DB->start_delegated_transaction();
        if ($inserts) {
            $DB->insert_records(self::TABLE, $inserts);
        }
        foreach ($updates as $update) {
            $DB->update_record(self::TABLE, $update);
        }
        $run->lasthash = (string) end($hashes);
        $run->processed += count($rows);
        $run->inserted += count($inserts);
        $run->updated += count($updates);
        $DB->update_record(self::RUNTABLE, $run);
        $transaction->allow_commit();

        if ($run->processed % ($this->chunksize * 20) < count($rows)) {
            $this->trace("scanned {$run->processed} unique files ({$run->inserted} new, {$run->updated} changed).");
        }

        return count($rows) < $this->chunksize;
    }

    /**
     * Delete cache rows (within one id window) whose content is no longer referenced in scope.
     *
     * @param stdClass $run Position is the last cache id examined, stored in lasthash.
     * @return bool True when all windows have been examined.
     */
    private function purge_window(stdClass $run): bool {
        global $DB;

        $from = (int) $run->lasthash;
        $maxid = (int) $DB->get_field_sql('SELECT MAX(id) FROM {' . self::TABLE . '}');
        if ($from >= $maxid) {
            $this->trace("purge complete; {$run->deleted} stale entries removed.");
            return true;
        }
        $to = $from + $this->purgewindow;

        [$scope, $params] = self::scope_sql('f');
        $params += ['fromid' => $from, 'toid' => $to];
        $sql = "SELECT c.id
                  FROM {" . self::TABLE . "} c
                 WHERE c.id > :fromid AND c.id <= :toid
                   AND NOT EXISTS (SELECT 1 FROM {files} f WHERE f.contenthash = c.contenthash AND {$scope})";
        $stale = $DB->get_fieldset_sql($sql, $params);

        $transaction = $DB->start_delegated_transaction();
        foreach (array_chunk($stale, 1000) as $ids) {
            $DB->delete_records_list(self::TABLE, 'id', $ids);
        }
        $run->deleted += count($stale);
        $run->lasthash = (string) $to;
        $DB->update_record(self::RUNTABLE, $run);
        $transaction->allow_commit();

        return $to >= $maxid;
    }

    /**
     * Read dimensions for the next batch of unprobed images, largest first.
     *
     * @param stdClass $run
     * @return bool True when no unprobed images remain.
     */
    private function probe_chunk(stdClass $run): bool {
        global $DB;

        $pending = $DB->get_records(
            self::TABLE,
            ['probed' => 0],
            'filesize DESC',
            'id, contenthash, mimetype, filesize, usagecount',
            0,
            $this->probechunk
        );
        if (!$pending) {
            $this->trace("image probe complete; {$run->probedcount} images measured.");
            return true;
        }

        $now = time();
        foreach ($pending as $rec) {
            $dims = $this->probe_dimensions($rec->contenthash);
            $update = (object) [
                'id' => $rec->id,
                'probed' => $dims ? 1 : 2,
                'imagewidth' => $dims[0] ?? null,
                'imageheight' => $dims[1] ?? null,
                'analysed' => $now,
            ];
            $width = (int) ($dims[0] ?? 0);
            $update->impactscore = scorer::impact_score((int) $rec->filesize, (int) $rec->usagecount, $rec->mimetype, $width);
            $update->savingbytes = scorer::saving_bytes($rec->mimetype, (int) $rec->filesize, $width);
            $DB->update_record(self::TABLE, $update);
            $run->probedcount++;
        }
        $DB->set_field(self::RUNTABLE, 'probedcount', $run->probedcount, ['id' => $run->id]);

        return count($pending) < $this->probechunk;
    }

    /**
     * Read image dimensions from the first PROBE_BYTES of the stored content.
     *
     * Deliberately avoids stored_file::get_imageinfo(), which copies remote (object storage) files locally in full and
     * writes every result into the shared core/file_imageinfo application cache.
     *
     * @param string $contenthash
     * @return int[]|null [width, height] or null if unavailable.
     */
    protected function probe_dimensions(string $contenthash): ?array {
        global $DB;

        $records = $DB->get_records('files', ['contenthash' => $contenthash], '', '*', 0, 1);
        if (!$records) {
            return null;
        }
        try {
            $file = get_file_storage()->get_file_instance(reset($records));
            // Missing content raises a PHP warning from fopen(); it is an expected, handled case.
            set_error_handler(static fn(): bool => true);
            try {
                $handle = $file->get_content_file_handle();
            } finally {
                restore_error_handler();
            }
            if (!$handle) {
                return null;
            }
            $data = '';
            while (!feof($handle) && strlen($data) < self::PROBE_BYTES) {
                $buffer = fread($handle, self::PROBE_BYTES - strlen($data));
                if ($buffer === false || $buffer === '') {
                    break;
                }
                $data .= $buffer;
            }
            fclose($handle);
        } catch (\Throwable $e) {
            return null;
        }

        if ($data === '') {
            return null;
        }
        // Truncated or corrupt headers raise PHP notices; they are an expected, handled case.
        set_error_handler(static fn(): bool => true);
        try {
            $info = getimagesizefromstring($data);
        } finally {
            restore_error_handler();
        }
        if (!is_array($info) || empty($info[0]) || empty($info[1])) {
            return null;
        }
        return [(int) $info[0], (int) $info[1]];
    }

    /**
     * Compute and store the site summary for a completed scan.
     *
     * Everything except the per-component breakdown reads the (small, indexed) cache table, not {files}.
     *
     * @param stdClass $run
     */
    private function summarise(stdClass $run): void {
        global $DB;

        $t = '{' . self::TABLE . '}';
        $categories = [];
        $totals = ['physicalfiles' => 0, 'physicalbytes' => 0, 'logicalfiles' => 0, 'logicalbytes' => 0,
            'duplicategroups' => 0, 'savingbytes' => 0];

        $rs = $DB->get_recordset_sql("
            SELECT category,
                   COUNT(1) AS files,
                   SUM(filesize) AS bytes,
                   SUM(usagecount) AS instances,
                   SUM(filesize * usagecount) AS logicalbytes,
                   SUM(CASE WHEN usagecount > 1 THEN 1 ELSE 0 END) AS duplicates,
                   SUM(savingbytes) AS savingbytes
              FROM {$t}
          GROUP BY category");
        foreach ($rs as $r) {
            $categories[$r->category] = [
                'files' => (int) $r->files,
                'bytes' => (int) $r->bytes,
                'instances' => (int) $r->instances,
                'logicalbytes' => (int) $r->logicalbytes,
                'savingbytes' => (int) $r->savingbytes,
            ];
            $totals['physicalfiles'] += (int) $r->files;
            $totals['physicalbytes'] += (int) $r->bytes;
            $totals['logicalfiles'] += (int) $r->instances;
            $totals['logicalbytes'] += (int) $r->logicalbytes;
            $totals['duplicategroups'] += (int) $r->duplicates;
            $totals['savingbytes'] += (int) $r->savingbytes;
        }
        $rs->close();

        $imageformats = [];
        $rs = $DB->get_recordset_sql("
            SELECT mimetype, COUNT(1) AS files, SUM(filesize) AS bytes, SUM(usagecount) AS instances,
                   SUM(savingbytes) AS savingbytes
              FROM {$t}
             WHERE category = :cat
          GROUP BY mimetype", ['cat' => 'image']);
        foreach ($rs as $r) {
            $imageformats[$r->mimetype] = ['files' => (int) $r->files, 'bytes' => (int) $r->bytes,
                'instances' => (int) $r->instances, 'savingbytes' => (int) $r->savingbytes];
        }
        $rs->close();

        // Logical storage per component. This is the only aggregate over {files}, and it runs once per completed scan
        // (default: daily, in the background) rather than on every page view as in 1.x.
        [$scope, $params] = self::scope_sql('f');
        $components = [];
        $rs = $DB->get_recordset_sql("
            SELECT f.component, COUNT(1) AS instances, SUM(f.filesize) AS logicalbytes
              FROM {files} f
             WHERE {$scope}
          GROUP BY f.component", $params);
        foreach ($rs as $r) {
            $components[$r->component] = ['instances' => (int) $r->instances, 'logicalbytes' => (int) $r->logicalbytes];
        }
        $rs->close();
        uasort($components, static fn(array $a, array $b): int => $b['logicalbytes'] <=> $a['logicalbytes']);

        $run->highimpact = $DB->count_records_select(self::TABLE, 'impactscore >= :min', ['min' => 50]);
        foreach ($totals as $key => $value) {
            $run->$key = $value;
        }
        $run->breakdown = json_encode([
            'categories' => $categories,
            'imageformats' => $imageformats,
            'components' => array_slice($components, 0, 100, true),
        ]);
        $run->stage = self::STAGE_DONE;
        $run->lasthash = '';
        $run->timefinished = time();
        $DB->update_record(self::RUNTABLE, $run);

        // Keep a rolling history (useful for growth trends) without letting the table grow forever.
        $keep = $DB->get_fieldset_select(self::RUNTABLE, 'id', 'timefinished > 0', [], 'id DESC', 'id', 0, 60);
        if (count($keep) === 60) {
            $DB->delete_records_select(self::RUNTABLE, 'timefinished > 0 AND id < :minid', ['minid' => min($keep)]);
        }

        $this->trace(sprintf(
            'run %d complete: %d unique files, %s physical, %s estimated saving.',
            $run->id,
            $run->physicalfiles,
            display_size($run->physicalbytes),
            display_size($run->savingbytes)
        ));
    }

    /**
     * Normalise an aggregated {files} row into cache-row shape.
     *
     * @param stdClass $row
     * @return stdClass
     */
    private static function normalise(stdClass $row): stdClass {
        return (object) [
            'contenthash' => $row->contenthash,
            'mimetype' => \core_text::substr((string) ($row->mimetype ?? 'application/octet-stream'), 0, 100),
            'category' => scorer::category((string) ($row->mimetype ?? '')),
            'filesize' => (int) $row->filesize,
            'usagecount' => (int) $row->usagecount,
            'filename' => \core_text::substr((string) $row->filename, 0, 255),
            'component' => \core_text::substr((string) $row->component, 0, 100),
            'timecreated' => (int) $row->timecreated,
        ];
    }

    /**
     * Attach score fields to a cache row.
     *
     * @param stdClass $rec
     * @param int $now
     * @return stdClass
     */
    private static function with_scores(stdClass $rec, int $now): stdClass {
        $width = (int) ($rec->imagewidth ?? 0);
        $rec->impactscore = scorer::impact_score($rec->filesize, $rec->usagecount, $rec->mimetype, $width);
        $rec->savingbytes = scorer::saving_bytes($rec->mimetype, $rec->filesize, $width);
        $rec->analysed = $now;
        return $rec;
    }

    /**
     * Progress output for cron logs.
     *
     * @param string $message
     */
    private function trace(string $message): void {
        if ($this->verbose) {
            mtrace('  local_mediaoptimiser: ' . $message);
        }
    }
}
