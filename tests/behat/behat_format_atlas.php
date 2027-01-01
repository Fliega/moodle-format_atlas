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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the browser tests of the format.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_format_atlas extends behat_base {
    /**
     * Pages of a course, named by its short name.
     *
     * Recognised page names are:
     * | Page type                                                            | Identifier        |
     * | Insights, Preflight, Rollover, Blueprint, Audit, Record, Recap, Feed | Course short name |
     * | Live (screen of the first section)                                   | Course short name |
     *
     * @param string $type Page type.
     * @param string $identifier Course short name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $page = core_text::strtolower($type);
        $courseid = $this->get_course_id($identifier);
        if ($page === 'live') {
            $sectionid = get_fast_modinfo($courseid)->get_section_info(1)->id;
            return new moodle_url('/course/format/atlas/live.php', ['id' => $courseid, 'section' => $sectionid]);
        }
        if (!in_array($page, ['insights', 'preflight', 'rollover', 'blueprint', 'audit', 'record', 'recap', 'feed'], true)) {
            throw new ExpectationException("Unknown page '{$type}'", $this->getSession());
        }
        return new moodle_url("/course/format/atlas/{$page}.php", ['id' => $courseid]);
    }

    /**
     * Marks all activities of a section as done by a person.
     *
     * @Given /^"(?P<user>[^"]*)" has finished section "(?P<number>\d+)" of atlas course "(?P<course>[^"]*)"$/
     * @param string $user User name.
     * @param int $number Number of the section.
     * @param string $course Course short name.
     */
    public function has_finished_section(string $user, int $number, string $course): void {
        global $DB;
        $record = get_course($this->get_course_id($course));
        $person = $DB->get_record('user', ['username' => $user], '*', MUST_EXIST);
        behat_util::get_data_generator()->get_plugin_generator('format_atlas')->finish_section($record, $number, $person);
    }

    /**
     * Ends the session of a person, as after a long break.
     *
     * @When the session of :username ends for the atlas format
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }

    /**
     * Presses a key in the course search and looks for errors of scripts: the browser reports them nowhere else.
     *
     * @When /^I press "(?P<key>Enter|ArrowDown|ArrowUp)" in the course search without a script error$/
     * @param string $key Name of the key in the browser.
     */
    public function i_press_in_the_course_search(string $key): void {
        $message = $this->evaluate_script("(function() {
            var found = '';
            var listen = function(event) {
                found = event.message;
            };
            window.addEventListener('error', listen);
            document.querySelector('.atlas-palette input')
                .dispatchEvent(new KeyboardEvent('keydown', {key: '{$key}', bubbles: true, cancelable: true}));
            window.removeEventListener('error', listen);
            return found;
        })()");
        if ($message !== '') {
            throw new ExpectationException("The key {$key} caused: {$message}", $this->getSession());
        }
    }

    /**
     * Checks that the list of learners in care is closed for the person who is logged in.
     *
     * The page is asked for in the background, because an error page ends a scenario.
     *
     * @Then /^the list of learners in my care is refused$/
     */
    public function the_list_of_learners_is_refused(): void {
        $url = json_encode((new moodle_url('/course/format/atlas/mentor.php'))->out(false));
        $page = (string) $this->evaluate_script("(() => {
            const request = new XMLHttpRequest();
            request.open('GET', {$url}, false);
            request.send();
            return request.responseText;
        })()");
        if (!str_contains($page, 'do not currently have permissions')) {
            throw new ExpectationException('The list of learners is open.', $this->getSession());
        }
    }
}
