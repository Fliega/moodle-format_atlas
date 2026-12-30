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

namespace format_atlas\output;

use cm_info;
use context_course;
use core_availability\info;
use format_atlas;
use format_atlas\local\covers;
use format_atlas\local\credits;
use format_atlas\local\learner;
use format_atlas\local\text;
use renderer_base;
use section_info;

/**
 * Data of sections and activities that all views share.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cards {
    /** @var float Length of the progress ring. */
    private const RING = 97.4;

    /** @var array Course settings. */
    private readonly array $options;

    /** @var context_course Course context. */
    private readonly context_course $context;

    /** @var int The next activity of the learner. */
    private readonly int $nextcmid;

    /**
     * Prepares the data.
     *
     * @param format_atlas $format Course format.
     * @param learner $learner Learner whose progress is shown.
     * @param renderer_base $output Renderer.
     */
    public function __construct(
        /** @var format_atlas Course format. */
        private readonly format_atlas $format,
        /** @var learner Learner whose progress is shown. */
        private readonly learner $learner,
        /** @var renderer_base Renderer. */
        private readonly renderer_base $output
    ) {
        $this->options = $format->get_format_options();
        $this->context = context_course::instance($format->get_courseid());
        $this->nextcmid = (int) ($learner->next_activity()->id ?? 0);
    }

    /**
     * Cards of all sections that the learner can see.
     *
     * @param int $limit Activities per card, 0 for all.
     * @return array
     */
    public function all(int $limit): array {
        $cards = [];
        foreach (array_keys($this->learner->map['sections']) as $sectionid) {
            $section = $this->learner->modinfo->get_section_info_by_id($sectionid);
            if ($section && $this->format->is_section_visible($section)) {
                $cards[] = $this->section($section, $limit);
            }
        }
        return $cards;
    }

    /**
     * Card of a section.
     *
     * @param section_info $section Section.
     * @param int $limit Activities on the card, 0 for all.
     * @return array
     */
    public function section(section_info $section, int $limit): array {
        $id = (int) $section->id;
        $data = $this->learner->map['sections'][$id];
        $progress = $this->learner->section_progress($id);
        $state = $this->learner->section_state($id);
        $exempt = $this->learner->is_exempt($id);
        $percent = $exempt ? max($progress['percent'], $progress['done'] === $progress['total'] ? 100 : 0) : $progress['percent'];
        $locked = $state === 'locked';
        $cms = $locked && !$section->available ? [] : $this->activities($id);
        $shown = $limit ? array_slice($cms, 0, $limit) : $cms;
        $mastery = $this->learner->mastery($id);
        $lockinfo = $section->availableinfo ? info::format_info($section->availableinfo, $this->format->get_course()) : '';
        return [
            'id' => $id,
            'num' => $data['num'],
            'name' => $this->format->get_plain_section_name($section),
            'url' => (new \moodle_url('/course/section.php', ['id' => $id]))->out(false),
            'canopen' => (bool) $section->uservisible,
            'cover' => covers::url($data, (string) $this->options['covertheme'], $this->output, $this->context)->out(false),
            'state' => $state,
            'is' . $state => true,
            'statelabel' => $this->learner->state_label($id),
            'ishiddensection' => !$section->visible,
            'lockinfo' => $lockinfo,
            'percent' => $percent,
            'ringoffset' => sprintf('%.1F', self::RING * (1 - $percent / 100)),
            'ringlength' => self::RING,
            'tracked' => $progress['total'] > 0,
            'done' => $progress['done'],
            'total' => $progress['total'],
            'minutes' => text::minutes($data['minutes']),
            'hasminutes' => $data['minutes'] > 0,
            'minutesleft' => text::minutes($progress['minutesleft']),
            'load' => $data['load'],
            'pace' => $data['pace'],
            'pacelabel' => get_string('pace_' . $data['pace'], 'format_atlas'),
            'credits' => credits::format($data['credits'], $data['framework']),
            'hascredits' => $data['credits'] > 0,
            'cardcredits' => $data['credits'] >= 0.1,
            'ispaced' => $data['pace'] !== 'balanced',
            'share' => text::percent($data['share']),
            'hasshare' => $data['share'] > 0,
            'role' => $data['role'] ? get_string('role_' . $data['role'], 'format_atlas') : '',
            'outcomes' => $data['outcomes'],
            'labs' => $data['labs'],
            'signoff' => $data['signoff'],
            'fromblueprint' => $data['locked'],
            'hasmastery' => $mastery !== null,
            'mastery' => (int) round(100 * (float) $mastery),
            'starttime' => $this->start_time($data['num']),
            'cms' => $shown,
            'hascms' => (bool) $shown,
            'more' => count($cms) - count($shown),
        ];
    }

    /**
     * Activities of a section that the learner can see and open, or see with the reason why they are closed.
     *
     * @param int $sectionid Section id.
     * @return array
     */
    public function activities(int $sectionid): array {
        $result = [];
        foreach ($this->learner->cms($sectionid) as $cm) {
            if ($cm->url || $cm->modname !== 'label') {
                $result[] = $this->activity($cm);
            }
        }
        return $result;
    }

    /**
     * One activity.
     *
     * @param cm_info $cm Course module.
     * @return array
     */
    public function activity(cm_info $cm): array {
        $id = (int) $cm->id;
        $info = $this->learner->map['cms'][$id];
        $due = $this->learner->due($cm);
        return [
            'id' => $id,
            'name' => $cm->get_formatted_name(['escape' => false]),
            'url' => $cm->uservisible && $cm->url ? $cm->url->out(false) : '',
            'type' => $cm->get_module_type_name()->out(),
            'icon' => $cm->get_icon_url()->out(false),
            'purpose' => plugin_supports('mod', $cm->modname, FEATURE_MOD_PURPOSE, MOD_PURPOSE_OTHER),
            'done' => $this->learner->is_done($id),
            'donetime' => $this->learner->done_time($id),
            'tracked' => $info['tracked'],
            'isnext' => $id === $this->nextcmid,
            'mandatory' => $info['mandatory'],
            'minutes' => text::minutes($info['minutes']),
            'hasminutes' => $info['minutes'] > 0,
            'share' => text::percent($info['share']),
            'hasshare' => $info['share'] > 0,
            'duetime' => $due,
            'hasdue' => $due > 0,
            'due' => $due ? userdate($due, get_string('strftimedateshort', 'langconfig')) : '',
            'islocked' => !$cm->uservisible,
        ];
    }

    /**
     * Start of the week a section stands for, if the course counts in weeks.
     *
     * @param int $number Number of the section.
     * @return int 0 when sections have no dates.
     */
    private function start_time(int $number): int {
        $start = (int) $this->format->get_course()->startdate;
        if (empty($this->options['weeklydates']) || !$start) {
            return 0;
        }
        $date = usergetdate($start);
        return make_timestamp($date['year'], $date['mon'], $date['mday'] + 7 * ($number - 1), $date['hours'], $date['minutes']);
    }
}
