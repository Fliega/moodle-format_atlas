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

namespace format_atlas\local\governance;

use format_atlas\local\credits;
use format_atlas\local\engine\bkt_mastery;
use format_atlas\local\learner;
use format_atlas\local\text;
use moodle_url;
use stdClass;

/**
 * Learner record: finished sections, credits, skills and best work, with a code by which others can check the file.
 *
 *
 * @package    format_atlas
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class record {
    /** @var string Table. */
    private const TABLE = 'format_atlas_portfolios';

    /** @var int Percent from which a result is listed as good work. */
    private const GOOD_WORK = 60;

    /** @var string[] Addresses of the skill frameworks. */
    private const FRAMEWORKS = [
        'esco' => 'https://esco.ec.europa.eu', 'sfia' => 'https://sfia-online.org', 'onet' => 'https://www.onetonline.org',
    ];

    /**
     * What a learner has reached.
     *
     * @param \format_atlas $format Course format.
     * @param learner $learner Learner.
     * @return array
     */
    public static function collect(\format_atlas $format, learner $learner): array {
        $course = $format->get_course();
        $sections = $skills = [];
        $credits = 0.0;
        foreach ($learner->map['sections'] as $id => $data) {
            $section = $learner->modinfo->get_section_info_by_id($id);
            $progress = $learner->section_progress($id);
            if (
                !$section || !$format->is_section_visible($section) || !$progress['total'] || $progress['done'] < $progress['total']
            ) {
                continue;
            }
            $mastery = $learner->mastery($id);
            $credits += $data['credits'];
            $sections[] = [
                'name' => $format->get_plain_section_name($section),
                'credits' => round($data['credits'], 2),
                'mastery' => $mastery === null ? null : (int) round(100 * $mastery),
                'outcomes' => array_values(array_filter(array_map('trim', explode("\n", $data['outcomes'])))),
            ];
            if ($mastery !== null && $mastery >= bkt_mastery::MASTERED) {
                foreach ($data['skills'] as $skill) {
                    $skills[$skill['framework'] . $skill['code'] . $skill['label']] = $skill
                        + ['frameworkurl' => self::FRAMEWORKS[$skill['framework']] ?? ''];
                }
            }
        }
        return [
            'course' => format_string($course->fullname, true, ['escape' => false]),
            'shortname' => format_string($course->shortname, true, ['escape' => false]),
            'framework' => $learner->map['framework'],
            'credits' => round($credits, 2),
            'sections' => $sections,
            'skills' => array_values($skills),
            'work' => self::best_work($learner),
        ];
    }

    /**
     * Activities with the best results, as far as the learner sees the grades.
     *
     * @param learner $learner Learner.
     * @return array
     */
    private static function best_work(learner $learner): array {
        $grades = $learner->grades();
        arsort($grades);
        $work = [];
        foreach (array_slice($grades, 0, 10, true) as $cmid => $percent) {
            $cm = $learner->modinfo->cms[$cmid] ?? null;
            if ($cm && $cm->uservisible && $percent >= self::GOOD_WORK) {
                $work[] = [
                    'name' => $cm->get_formatted_name(['escape' => false]), 'type' => $cm->modfullname,
                    'percent' => round($percent, 1),
                ];
            }
        }
        return array_slice($work, 0, 5);
    }

    /**
     * Issues the record as a file.
     *
     * @param \format_atlas $format Course format.
     * @param stdClass $user Learner.
     * @return array The document with its code and fingerprint.
     */
    public static function issue(\format_atlas $format, stdClass $user): array {
        global $CFG, $DB, $SITE;
        $courseid = (int) $format->get_courseid();
        $document = [
            'type' => 'ComprehensiveLearnerRecord',
            'issuer' => ['name' => format_string($SITE->fullname, true, ['escape' => false]), 'url' => $CFG->wwwroot],
            'learner' => fullname($user),
            'issued' => gmdate('Y-m-d\TH:i:s\Z'),
        ] + self::collect($format, learner::for_user($courseid, (int) $user->id));
        $fingerprint = self::fingerprint($document);
        $code = random_string(24);
        $DB->insert_record(self::TABLE, (object) [
            'courseid' => $courseid, 'userid' => $user->id, 'code' => $code, 'payload_hash' => $fingerprint,
            'payload_json' => self::encode($document), 'timecreated' => time(),
        ]);
        audit_log::add($courseid, (int) $user->id, 'record', 0, ['fingerprint' => substr($fingerprint, 0, 16)]);
        return $document + [
            'code' => $code,
            'fingerprint' => $fingerprint,
            'verify' => (new moodle_url('/course/format/atlas/verify.php', ['code' => $code]))->out(false),
        ];
    }

    /**
     * Fingerprint of a document without its code.
     *
     * @param array $document Document.
     * @return string
     */
    public static function fingerprint(array $document): string {
        unset($document['code'], $document['fingerprint'], $document['verify']);
        return hash('sha256', self::encode($document));
    }

    /**
     * A document as text, always in the same notation.
     *
     * @param array $document Document.
     * @return string
     */
    private static function encode(array $document): string {
        return json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * An issued record as it was at that time.
     *
     * @param string $code Code.
     * @return array|null Null when the code is unknown or the stored record was changed.
     */
    public static function find(string $code): ?array {
        global $DB;
        $row = strlen($code) === 24 ? $DB->get_record(self::TABLE, ['code' => $code]) : false;
        // Some databases compare without regard to upper and lower case.
        if (!$row || !hash_equals($row->code, $code) || !hash_equals($row->payload_hash, hash('sha256', $row->payload_json))) {
            return null;
        }
        return json_decode($row->payload_json, true) + ['fingerprint' => $row->payload_hash];
    }

    /**
     * Records that a person has issued.
     *
     * @param int $courseid Course id.
     * @param int $userid Person.
     * @return array
     */
    public static function issued(int $courseid, int $userid): array {
        global $DB;
        $rows = $DB->get_records(
            self::TABLE,
            ['courseid' => $courseid, 'userid' => $userid],
            'id DESC',
            'id, code, timecreated',
            0,
            50
        );
        return array_values(array_map(fn(stdClass $row): array => [
            'id' => (int) $row->id,
            'code' => $row->code,
            'date' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
            'url' => (new moodle_url('/course/format/atlas/verify.php', ['code' => $row->code]))->out(false),
        ], $rows));
    }

    /**
     * Withdraws a record. Its code is not valid any more.
     *
     * @param int $courseid Course id.
     * @param int $userid Owner.
     * @param int $id Record.
     */
    public static function withdraw(int $courseid, int $userid, int $id): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id, 'courseid' => $courseid, 'userid' => $userid]);
    }

    /**
     * Data for the templates.
     *
     * @param array $document Document.
     * @return array
     */
    public static function export(array $document): array {
        $credits = fn(float $value): string => $value > 0 ? credits::format($value, $document['framework']) : '';
        return [
            'course' => $document['course'],
            'sections' => array_map(fn(array $one): array => [
                'name' => $one['name'],
                'credits' => $credits((float) $one['credits']),
                'mastery' => $one['mastery'] === null ? '' : $one['mastery'] . ' %',
            ], $document['sections']),
            'skills' => $document['skills'],
            'work' => array_map(
                fn(array $one): array => ['percent' => text::percent((float) $one['percent'])] + $one,
                $document['work']
            ),
            'creditstext' => $credits((float) $document['credits']),
            'hassections' => (bool) $document['sections'],
            'hasskills' => (bool) $document['skills'],
            'haswork' => (bool) $document['work'],
        ];
    }

    /**
     * The record as a PDF.
     *
     * @param array $document Issued document.
     * @return string Content of the file.
     */
    public static function pdf(array $document): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf();
        $pdf->SetTitle(get_string('page_record', 'format_atlas'));
        $pdf->SetAuthor($document['issuer']['name']);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(20, 20, 20);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->setRTL(right_to_left());
        // The PDF library knows this attribute only, not the padding of styles.
        $html = str_replace('<table>', '<table cellpadding="6">', self::pdf_html($document));
        $pdf->SetFont(self::pdf_font($html), '', 10);
        $spaces = ['h1' => [0, 1], 'h2' => [2, 1], 'h3' => [5, 1], 'p' => [1, 2], 'ul' => [0, 0], 'div' => [0, 0]];
        $pdf->setHtmlVSpace(array_map(fn(array $space): array => [
            ['h' => $space[0], 'n' => 1], ['h' => $space[1], 'n' => 1],
        ], $spaces));
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true);
        $pdf->write2DBarcode($document['verify'], 'QRCODE,M', '', $pdf->GetY() + 2, 28, 28);
        return $pdf->Output('', 'S');
    }

    /**
     * Font of the PDF that has the letters of the text. A font chosen by the site comes first.
     *
     * @param string $text Text of the record.
     * @return string
     */
    private static function pdf_font(string $text): string {
        global $CFG;
        if (!empty($CFG->pdfexportfont)) {
            return $CFG->pdfexportfont;
        }
        $fonts = [
            'hysmyeongjostdmedium' => '\p{Hangul}',
            'kozminproregular' => '\p{Hiragana}\p{Katakana}\p{Han}',
            'freeserif' => '\p{Arabic}\p{Hebrew}\p{Devanagari}\p{Bengali}\p{Tamil}\p{Thai}',
        ];
        foreach ($fonts as $font => $letters) {
            if (preg_match("/[{$letters}]/u", $text)) {
                return $font;
            }
        }
        return 'freesans';
    }

    /**
     * Text of the PDF.
     *
     * @param array $document Issued document.
     * @return string HTML.
     */
    private static function pdf_html(array $document): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('format_atlas/record_pdf', self::export($document) + [
            'learner' => $document['learner'],
            'issuer' => $document['issuer'],
            'verify' => $document['verify'],
            'fingerprint' => $document['fingerprint'],
            'date' => userdate(strtotime($document['issued']), get_string('strftimedate', 'core_langconfig')),
        ]);
    }
}
