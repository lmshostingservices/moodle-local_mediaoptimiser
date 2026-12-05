# Changelog

All notable changes to Media Optimiser are documented here.

## 2.0.1 - 2026-12-05

- Moodle's code checker now passes with no errors or warnings: language strings sorted into the order Moodle expects (no text changed) and test coverage attributes placed where PHPUnit and the checker read them. No change to what admins see.
- Nothing to do after upgrading.

## [v2.0.0] - 2026-11-01

Complete performance overhaul. Every page now reads precomputed, indexed data, and the background scan is incremental,
time-bounded and resumable.

### Changed
- Dashboard, file browser and reports no longer aggregate the whole `{files}` table on every page view (the dashboard ran
  six full-table aggregations per load). They read a stored run summary and the plugin's indexed cache table.
- The scanner walks `{files}` in content-hash order with keyset pagination, compares each chunk with the cache in one
  batched read, bulk-inserts new content and updates only rows that changed. Unchanged sites cause almost no writes.
- Scans run in time-limited slices (default 5 minutes) and resume where they stopped. A lock stops overlapping runs.
- The scheduled task wakes hourly at a randomised minute and does nothing until the scan interval (default 1 day) has passed.
- "Run analysis now" queues a deduplicated chain of ad hoc slices instead of one unbounded task.
- Image dimensions are read from the first 256 KB of each new image through the file API. Works with object storage
  (tool_objectfs) and no longer fills the shared application cache. Each image is measured once, ever.
- Estimated savings are calculated per file (WebP, AVIF and SVG count as already optimised) instead of a flat percentage
  of every image.
- File browser rebuilt on Report builder: sortable, filterable, paginated and downloadable (CSV, Excel, ODS, PDF), with
  presets for highest impact, largest, shared, oldest, images, videos, audio, PDFs and backups.
- Pages use the plugin's own capabilities instead of `moodle/site:config`.
- All UI text moved to language strings; Mustache templates and a scoped stylesheet replace inline HTML and CSS.
- Minimum Moodle 4.4; supported 4.4 to 5.3.

### Added
- "Where this file is used" page listing every location of a piece of content, with links.
- Report builder custom report source, so administrators can build and schedule their own reports.
- Reports: storage by type, image formats, storage by component, and analysis history.
- Settings for scan interval, time limit per slice and image probing.
- PHPUnit tests for the scorer and the scanner.

### Fixed
- "Highest impact" sort in the file browser failed with an ambiguous column error on every database.
- Raw `LIMIT` clauses broke the plugin on SQL Server.
- `lib.php` was loaded on every page of the site for two empty navigation callbacks; it has been removed.
- "Exclude system files" never excluded theme files (it matched a component called `theme`, which does not exist).
- Stale cache rows for deleted files were never removed.
- The "queued" notice after Run analysis now was lost because the session was closed before the redirect.
- `match` expressions made the plugin fail to load on PHP 7.4 while claiming Moodle 4.0 support.

## [v1.0.5] - 2026-07-15

### Fixed
- Removed empty-string defaults from NOT NULL char fields in install.xml.

## [v1.0.0] - 2026-06-28

### Added
- Initial release.
