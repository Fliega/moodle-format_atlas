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
 * Course format library for the Atlas course format.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/format/lib.php');

use core\output\inplace_editable;
use format_atlas\local\archetype;
use format_atlas\local\comfort;
use format_atlas\local\course_map;
use format_atlas\local\features;
use format_atlas\local\governance\locks;
use format_atlas\local\graph;

/**
 * Atlas course format: one course shown through several views.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class format_atlas extends core_courseformat\base {
    /**
     * The format uses sections.
     *
     * @return bool
     */
    public function uses_sections() {
        return true;
    }

    /**
     * The format uses the course index.
     *
     * @return bool
     */
    public function uses_course_index() {
        return true;
    }

    /**
     * Activities are not indented on cards.
     *
     * @return bool
     */
    public function uses_indentation(): bool {
        return false;
    }

    /**
     * The format supports the reactive course editor.
     *
     * @return bool
     */
    public function supports_components() {
        return true;
    }

    /**
     * The format supports the AJAX course editor.
     *
     * @return stdClass
     */
    public function supports_ajax() {
        $support = new stdClass();
        $support->capable = true;
        return $support;
    }

    /**
     * Section 0 holds the announcements forum.
     *
     * @return bool
     */
    public function supports_news() {
        return true;
    }

    /**
     * Activities can be available but not shown on the course page.
     *
     * @param stdClass|cm_info $cm Course module.
     * @param stdClass|section_info $section Section.
     * @return bool
     */
    public function allow_stealth_module_visibility($cm, $section) {
        return !$section->section || $section->visible;
    }

    /**
     * Editors work on one page with collapsible sections.
     *
     * @return int
     */
    public function get_course_display(): int {
        return COURSE_DISPLAY_SINGLEPAGE;
    }

    /**
     * Title of the course outline.
     *
     * @return string
     */
    public function page_title(): string {
        return get_string('courseoutline', 'format_atlas');
    }

    /**
     * Display name of a section, escaped for HTML.
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_section_name($section) {
        $section = $this->get_section($section);
        if ((string) $section->name !== '') {
            return format_string($section->name, true, ['context' => context_course::instance($this->courseid)]);
        }
        return $this->get_default_section_name($section);
    }

    /**
     * Display name of a section as plain text, for templates and data that are escaped on output.
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_plain_section_name($section): string {
        $section = $this->get_section($section);
        if ((string) $section->name !== '') {
            $context = context_course::instance($this->courseid);
            return format_string($section->name, true, ['context' => $context, 'escape' => false]);
        }
        return $this->get_default_section_name($section);
    }

    /**
     * Default name of a section, following the archetype: "Module 3", "Quest 3" or "Unit 3".
     *
     * @param int|stdClass|section_info $section Section object or number.
     * @return string
     */
    public function get_default_section_name($section) {
        $section = $this->get_section($section);
        if ((int) $section->sectionnum === 0) {
            return get_string('section0name', 'format_atlas');
        }
        $archetype = archetype::clean($this->get_format_options()['archetype'] ?? '');
        return get_string('sectionname_' . $archetype, 'format_atlas', $section->sectionnum);
    }

    /**
     * Course settings of the format.
     *
     * @param bool $foreditform Whether the form needs labels and elements.
     * @return array
     */
    public function course_format_options($foreditform = false) {
        $config = get_config('format_atlas');
        $options = [
            'archetype' => ['default' => archetype::clean($config->archetype ?? ''), 'type' => PARAM_ALPHANUM],
            'covertheme' => ['default' => 'stem', 'type' => PARAM_ALPHANUM],
            'defaultlens' => ['default' => '', 'type' => PARAM_ALPHANUMEXT],
            'hiddensections' => ['default' => 1, 'type' => PARAM_INT],
            'weeklydates' => ['default' => 0, 'type' => PARAM_BOOL],
            'weeklybudget' => ['default' => (int) ($config->weeklybudget ?? 120), 'type' => PARAM_INT],
            'creditframework' => ['default' => '', 'type' => PARAM_ALPHA],
            'credittarget' => ['default' => '', 'type' => PARAM_RAW_TRIMMED],
            'creditdeadline' => ['default' => 0, 'type' => PARAM_INT],
        ];
        foreach (features::COURSE as $name) {
            $options[$name] = ['default' => features::default($name), 'type' => PARAM_BOOL];
        }
        return $foreditform ? $this->course_form_elements($options) : $options;
    }

    /**
     * Adds labels and form elements to the course settings.
     *
     * @param array $options Settings with type and default.
     * @return array
     */
    protected function course_form_elements(array $options): array {
        $yesno = [0 => new lang_string('no'), 1 => new lang_string('yes')];
        $lenses = ['' => get_string('defaultlens_auto', 'format_atlas')] + \format_atlas\local\lenses::menu();
        $choices = [
            'archetype' => archetype::menu(),
            'covertheme' => \format_atlas\local\covers::theme_menu(),
            'defaultlens' => $lenses,
            'hiddensections' => [
                0 => new lang_string('hiddensectionscollapsed'),
                1 => new lang_string('hiddensectionsinvisible'),
            ],
            'creditframework' => \format_atlas\local\credits::menu(),
        ];
        foreach ($options as $name => $option) {
            $element = ['element_type' => 'select', 'element_attributes' => [$choices[$name] ?? $yesno]];
            if ($name === 'weeklybudget' || $name === 'credittarget') {
                $element = ['element_type' => 'text', 'element_attributes' => [['size' => 6, 'maxlength' => 8]]];
            } else if ($name === 'creditdeadline') {
                $element = ['element_type' => 'date_selector', 'element_attributes' => [['optional' => true]]];
            }
            $options[$name] += $element + [
                'label' => new lang_string($name, 'format_atlas'),
                'help' => $name,
                'help_component' => 'format_atlas',
            ];
        }
        return $options;
    }

    /**
     * Checks the numbers in the course settings.
     *
     * @param array $data Submitted data.
     * @param array $files Files.
     * @param array $errors Errors found so far.
     * @return array
     */
    public function edit_form_validation($data, $files, $errors) {
        $errors = parent::edit_form_validation($data, $files, $errors);
        if (isset($data['weeklybudget']) && ($data['weeklybudget'] < 10 || $data['weeklybudget'] > 6000)) {
            $errors['weeklybudget'] = get_string('error_weeklybudget', 'format_atlas');
        }
        $target = $data['credittarget'] ?? '';
        if ($target !== '' && (unformat_float($target, true) === false || unformat_float($target) < 0)) {
            $errors['credittarget'] = get_string('err_numeric', 'form');
        }
        return $errors;
    }

    /**
     * Saves the course settings and keeps shared ones when a course switches to this format.
     *
     * @param stdClass|array $data Submitted data.
     * @param stdClass|null $oldcourse Course before the change, null for a new course.
     * @return bool Whether something changed.
     */
    public function update_course_format_options($data, $oldcourse = null) {
        $data = (array) $data;
        $old = (array) $oldcourse;
        foreach (array_keys($this->course_format_options()) as $key) {
            if ($oldcourse !== null && !array_key_exists($key, $data) && array_key_exists($key, $old)) {
                $data[$key] = $old[$key];
            }
        }
        $changed = $this->update_format_options($data);
        $courseid = (int) $this->get_courseid();
        if ($courseid) {
            course_map::purge($courseid);
            if ($oldcourse !== null && ($old['format'] ?? '') !== 'atlas') {
                \format_atlas\local\magic\legacy_importer::import($courseid, (string) ($old['format'] ?? ''));
            }
        }
        return $changed;
    }

    /**
     * Closes a section whose branch rules the person does not meet yet.
     *
     * @param section_info $section Section.
     * @param bool $available Whether the section is available so far.
     * @param string $availableinfo Text for people who cannot open it.
     */
    public function section_get_available_hook(section_info $section, &$available, &$availableinfo) {
        if (!$available || !(int) $section->section) {
            return;
        }
        $unmet = graph::unmet((int) $this->courseid, (int) $section->id, (int) $section->modinfo->get_user_id());
        if ($unmet) {
            $available = false;
            $availableinfo = graph::describe($this, $unmet);
        }
    }

    /**
     * Sections can be deleted, except those that a master course locks.
     *
     * @param int|stdClass|section_info $section Section.
     * @return bool
     */
    public function can_delete_section($section) {
        $section = $this->get_section($section);
        return !$section || locks::can_change_section((int) $this->courseid, (int) $section->id);
    }

    /**
     * Renames a section in place, except when a master course locks it.
     *
     * @param stdClass $section Section record.
     * @param string $itemtype Item type.
     * @param mixed $newvalue New name.
     * @return inplace_editable|null
     */
    public function inplace_editable_update_section_name($section, $itemtype, $newvalue) {
        locks::require_section_change((int) $this->courseid, (int) $section->id);
        return parent::inplace_editable_update_section_name($section, $itemtype, $newvalue);
    }

    /**
     * Form for the settings of a section. Sections locked by a master course cannot be edited here.
     *
     * @param mixed $action Form action.
     * @param array $customdata Custom data.
     * @return moodleform
     */
    public function editsection_form($action, $customdata = []) {
        if (isset($customdata['cs'])) {
            locks::require_section_change((int) $this->courseid, (int) $customdata['cs']->id);
        }
        return parent::editsection_form($action, $customdata);
    }

    /**
     * Actions on a section sent by old style requests.
     *
     * @param section_info|stdClass $section Section.
     * @param string $action Action.
     * @param int $sr Section to return to.
     * @return mixed
     */
    public function section_action($section, $action, $sr) {
        locks::require_section_change((int) $this->courseid, (int) $section->id);
        return parent::section_action($section, $action, $sr);
    }

    /**
     * The bar with the way back and the next step, shown below activities of the course.
     *
     * @return \format_atlas\output\step_bar|null
     */
    public function course_content_footer() {
        global $PAGE;
        return \format_atlas\output\step_bar::for_page($this, $PAGE);
    }

    /**
     * Format settings for web services and the Moodle App.
     *
     * @return array
     */
    public function get_config_for_external() {
        return $this->get_format_options();
    }

    /**
     * Copies a section with its teaching details and its cover.
     *
     * @param section_info $originalsection Section.
     * @return section_info
     */
    public function duplicate_section(section_info $originalsection): section_info {
        $copy = parent::duplicate_section($originalsection);
        \format_atlas\local\section_meta::copy((int) $this->courseid, (int) $originalsection->id, (int) $copy->id);
        return $copy;
    }

    /**
     * Removes what the format stored about a course.
     */
    public function delete_format_data() {
        parent::delete_format_data();
        \format_atlas\local\cleanup::course((int) $this->get_courseid());
    }
}

/**
 * Preferences that people may set for themselves through web services.
 *
 * @return array
 */
function format_atlas_user_preferences(): array {
    $own = [core_user::class, 'is_current_user'];
    return [
        comfort::PREFERENCE => [
            'type' => PARAM_RAW,
            'null' => NULL_NOT_ALLOWED,
            'default' => '',
            'cleancallback' => [comfort::class, 'clean'],
            'permissioncallback' => $own,
        ],
        'format_atlas_promode' => [
            'type' => PARAM_BOOL,
            'null' => NULL_NOT_ALLOWED,
            'default' => 0,
            'permissioncallback' => $own,
        ],
    ];
}

/**
 * In-place editing of section names.
 *
 * @param string $itemtype Item type.
 * @param int $itemid Section id.
 * @param mixed $newvalue New value.
 * @return inplace_editable|null
 */
function format_atlas_inplace_editable($itemtype, $itemid, $newvalue) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/course/lib.php');
    if ($itemtype !== 'sectionname' && $itemtype !== 'sectionnamenl') {
        return null;
    }
    $section = $DB->get_record_sql(
        'SELECT s.* FROM {course_sections} s JOIN {course} c ON s.course = c.id WHERE s.id = ? AND c.format = ?',
        [$itemid, 'atlas'],
        MUST_EXIST
    );
    return core_courseformat\base::instance($section->course)->inplace_editable_update_section_name($section, $itemtype, $newvalue);
}

/**
 * Adds the pages of the format to the course navigation.
 *
 * @param navigation_node $navigation Course administration node.
 * @param stdClass $course Course.
 * @param context $context Course context.
 */
function format_atlas_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if ($course->format !== 'atlas') {
        return;
    }
    foreach (\format_atlas\local\pages::for_course($course, $context) as $key => $page) {
        $navigation->add(
            $page['label'],
            $page['url'],
            navigation_node::TYPE_SETTING,
            null,
            'format_atlas_' . $key,
            new pix_icon($page['icon'], '')
        );
    }
}

/**
 * Adds the page with the progress of supervised people to the profile.
 *
 * @param core_user\output\myprofile\tree $tree Profile tree.
 * @param stdClass $user Person shown.
 * @param bool $iscurrentuser Whether it is the own profile.
 * @param stdClass|null $course Course.
 */
function format_atlas_myprofile_navigation(core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course): void {
    $url = null;
    if ($iscurrentuser && \format_atlas\local\governance\mentor::supervises_anyone((int) $user->id)) {
        $url = new moodle_url('/course/format/atlas/mentor.php');
    } else if (!$iscurrentuser && \format_atlas\local\governance\mentor::can_view((int) $user->id)) {
        $url = new moodle_url('/course/format/atlas/mentor.php', ['userid' => $user->id]);
    }
    if ($url) {
        $title = get_string('mentorportal', 'format_atlas');
        $tree->add_node(new core_user\output\myprofile\node('reports', 'format_atlas_mentor', $title, null, $url));
    }
}

/**
 * Serves uploaded cover pictures.
 *
 * @param stdClass $course Course.
 * @param stdClass|null $cm Course module.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Path.
 * @param bool $forcedownload Whether to download.
 * @param array $options Options.
 * @return bool False when the file does not exist.
 */
function format_atlas_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel != CONTEXT_COURSE || $filearea !== \format_atlas\local\covers::FILEAREA || count($args) < 2) {
        return false;
    }
    require_course_login($course);
    $sectionid = (int) array_shift($args);
    $section = get_fast_modinfo($course)->get_section_info_by_id($sectionid);
    if (!$section || !core_courseformat\base::instance($course)->is_section_visible($section)) {
        return false;
    }
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'format_atlas', $filearea, $sectionid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, DAYSECS, 0, $forcedownload, $options);
}
