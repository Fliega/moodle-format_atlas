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
 * Site settings of the Atlas course format.
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $name = fn(string $key): string => 'format_atlas/' . $key;
    $text = fn(string $key): lang_string => new lang_string($key, 'format_atlas');

    $settings->add(new admin_setting_configselect(
        $name('archetype'),
        $text('archetype'),
        $text('archetype_help'),
        'university',
        \format_atlas\local\archetype::menu()
    ));
    $settings->add(
        new admin_setting_configtext($name('weeklybudget'), $text('weeklybudget'), $text('weeklybudget_help'), 120, PARAM_INT)
    );
    $settings->add(
        new admin_setting_configtext($name('wordsperminute'), $text('wordsperminute'), $text('wordsperminute_desc'), 200, PARAM_INT)
    );
    $settings->add(new admin_setting_configtext(
        $name('minutesperquestion'),
        $text('minutesperquestion'),
        $text('minutesperquestion_desc'),
        2,
        PARAM_INT
    ));

    $settings->add(new admin_setting_heading($name('featuresheading'), $text('featuresheading'), $text('featuresheading_desc')));
    foreach (\format_atlas\local\features::SITE as $feature => $default) {
        $settings->add(new admin_setting_configcheckbox($name($feature), $text($feature), $text($feature . '_help'), $default));
    }

    $settings->add(new admin_setting_heading($name('webhookheading'), $text('webhookheading'), $text('webhookheading_desc')));
    $settings->add(new admin_setting_configtextarea($name('webhooks'), $text('webhooks'), $text('webhooks_desc'), '', PARAM_RAW));
    $settings->add(new admin_setting_configpasswordunmask(
        $name('webhooksecret'),
        $text('webhooksecret'),
        $text('webhooksecret_desc'),
        ''
    ));
    $settings->add(new admin_setting_configcheckbox(
        $name('webhookpersonal'),
        $text('webhookpersonal'),
        $text('webhookpersonal_desc'),
        0
    ));
}
