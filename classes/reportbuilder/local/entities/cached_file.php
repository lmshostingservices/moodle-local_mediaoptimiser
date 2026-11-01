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

namespace local_mediaoptimiser\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\filesize;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use html_writer;
use lang_string;
use local_mediaoptimiser\local\scorer;
use moodle_url;
use stdClass;

/**
 * Report builder entity for analysed file content.
 *
 * Every column reads the plugin's own indexed cache table; nothing here aggregates {files}.
 *
 * @package    local_mediaoptimiser
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cached_file extends base {
    /**
     * Tables used by this entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['local_mediaoptimiser_cache'];
    }

    /**
     * Entity title.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entity_file', 'local_mediaoptimiser');
    }

    /**
     * Initialise columns and filters.
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->get_all_columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->get_all_filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Category options.
     *
     * @return lang_string[]
     */
    public static function category_options(): array {
        $options = [];
        foreach (scorer::CATEGORIES as $category) {
            $options[$category] = new lang_string('category_' . $category, 'local_mediaoptimiser');
        }
        return $options;
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $a = $this->get_table_alias('local_mediaoptimiser_cache');
        $c = 'local_mediaoptimiser';
        $columns = [];

        $columns[] = (new column('filename', new lang_string('filename', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$a}.filename, {$a}.contenthash, {$a}.mimetype")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $filename, stdClass $row): string {
                global $OUTPUT;
                if ($filename === null) {
                    return '';
                }
                $icon = $OUTPUT->pix_icon(file_mimetype_icon($row->mimetype), '', 'moodle', ['class' => 'icon']);
                $url = new moodle_url('/local/mediaoptimiser/locations.php', ['hash' => $row->contenthash]);
                return html_writer::link($url, $icon . s($filename), [
                    'class' => 'local-mo-filename',
                    'title' => get_string('showlocations', 'local_mediaoptimiser'),
                ]);
            });

        $columns[] = (new column('mimetype', new lang_string('mimetype', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$a}.mimetype")
            ->set_is_sortable(true);

        $columns[] = (new column('category', new lang_string('category', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$a}.category")
            ->set_is_sortable(true)
            ->add_callback(static function (?string $value): string {
                $options = self::category_options();
                return isset($options[$value]) ? (string) $options[$value] : (string) $value;
            });

        $columns[] = (new column('filesize', new lang_string('filesize', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$a}.filesize")
            ->set_is_sortable(true)
            ->add_callback(static fn(?int $value): string => $value === null ? '' : display_size($value));

        $columns[] = (new column('usagecount', new lang_string('usagecount', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$a}.usagecount")
            ->set_is_sortable(true);

        $columns[] = (new column('component', new lang_string('component', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$a}.component")
            ->set_is_sortable(true);

        $columns[] = (new column('dimensions', new lang_string('dimensions', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_fields("{$a}.imagewidth, {$a}.imageheight")
            ->set_is_sortable(true, ["{$a}.imagewidth"])
            ->add_callback(static function ($width, stdClass $row): string {
                if (empty($row->imagewidth) || empty($row->imageheight)) {
                    return '';
                }
                return get_string(
                    'dimensions_value',
                    'local_mediaoptimiser',
                    ['width' => $row->imagewidth, 'height' => $row->imageheight]
                );
            });

        $columns[] = (new column('impactscore', new lang_string('impactscore', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$a}.impactscore")
            ->set_is_sortable(true)
            ->add_callback(static function (?int $score): string {
                if ($score === null) {
                    return '';
                }
                return html_writer::span($score, 'local-mo-score local-mo-score-' . scorer::severity($score));
            });

        $columns[] = (new column('savingbytes', new lang_string('estsaving', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$a}.savingbytes")
            ->set_is_sortable(true)
            ->add_callback(static fn(?int $value): string => $value ? display_size($value) : '-');

        $columns[] = (new column('recommendations', new lang_string('recommendations', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_fields("{$a}.mimetype, {$a}.filesize, {$a}.imagewidth, {$a}.imageheight, {$a}.usagecount")
            ->set_is_sortable(false)
            ->add_callback(static function ($value, stdClass $row): string {
                if (!isset($row->filesize)) {
                    return '';
                }
                $recs = scorer::recommendations(
                    (string) $row->mimetype,
                    (int) $row->filesize,
                    (int) $row->imagewidth,
                    (int) $row->imageheight,
                    (int) $row->usagecount
                );
                if (!$recs) {
                    return html_writer::span(get_string('rec_none', 'local_mediaoptimiser'), 'text-muted small');
                }
                return html_writer::alist(array_map('s', $recs), ['class' => 'local-mo-recs']);
            });

        $columns[] = (new column('timecreated', new lang_string('firstuploaded', $c), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$a}.timecreated")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate'], get_string('strftimedate', 'core_langconfig'));

        return $columns;
    }

    /**
     * Filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $a = $this->get_table_alias('local_mediaoptimiser_cache');
        $c = 'local_mediaoptimiser';
        $filters = [];

        $filters[] = (new filter(
            text::class,
            'filename',
            new lang_string('filename', $c),
            $this->get_entity_name(),
            "{$a}.filename"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            select::class,
            'category',
            new lang_string('category', $c),
            $this->get_entity_name(),
            "{$a}.category"
        ))->add_joins($this->get_joins())->set_options(self::category_options());
        $filters[] = (new filter(
            text::class,
            'mimetype',
            new lang_string('mimetype', $c),
            $this->get_entity_name(),
            "{$a}.mimetype"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            filesize::class,
            'filesize',
            new lang_string('filesize', $c),
            $this->get_entity_name(),
            "{$a}.filesize"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            number::class,
            'usagecount',
            new lang_string('usagecount', $c),
            $this->get_entity_name(),
            "{$a}.usagecount"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            number::class,
            'impactscore',
            new lang_string('impactscore', $c),
            $this->get_entity_name(),
            "{$a}.impactscore"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            text::class,
            'component',
            new lang_string('component', $c),
            $this->get_entity_name(),
            "{$a}.component"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            number::class,
            'imagewidth',
            new lang_string('imagewidth', $c),
            $this->get_entity_name(),
            "{$a}.imagewidth"
        ))->add_joins($this->get_joins());
        $filters[] = (new filter(
            date::class,
            'timecreated',
            new lang_string('firstuploaded', $c),
            $this->get_entity_name(),
            "{$a}.timecreated"
        ))->add_joins($this->get_joins());

        return $filters;
    }
}
