# Media Optimiser for Moodle (local_mediaoptimiser)

Find the files that cost your Moodle site the most storage and bandwidth, and fix them first.

- Dashboard with storage used, estimated saving, high-impact files and storage by type.
- File browser built on Report builder, with presets, filters and downloads.
- "Where this file is used" for every file.
- Reports by type, image format and component, plus analysis history.

## Performance

Pages read precomputed data only. The background analysis is incremental (only new or changed files are processed),
runs in short time-limited slices, resumes where it stopped, and never runs twice at once.

## Requirements

Moodle 4.4 to 5.3.

## Install

Site administration > Plugins > Install plugins, upload the ZIP, then run the upgrade. Open
Site administration > Plugins > Local plugins > Media Optimiser > Dashboard and select Run analysis now.

## Licence

GNU GPL v3 or later.
