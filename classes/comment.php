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

namespace local_forumoverallcomments;

use cm_info;
use moodle_exception;
use stdClass;

/**
 * An overall comment in whole forum grading, which Moodle doesn't have.
 *
 * The marker writes it in the forum's grader; it is kept as the gradebook feedback of the forum's whole-forum grade item
 * (item 1), so the learner sees it in their grades and the forum's View grades, and anything that reads gradebook
 * feedback (reports, evidence tools) sees it too. The forum never writes gradebook feedback itself, so saving a grade
 * in the grader leaves the comment alone.
 *
 * @package    local_forumoverallcomments
 * @copyright  2026 Daniel Maloney
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class comment {
    /** @var int The forum's whole-forum grade item (ratings are item 0). */
    public const ITEMNUMBER = 1;

    /** @var string Recorded as the source in the grade history. */
    private const SOURCE = 'local_forumoverallcomments';

    /**
     * Is the overall comment switched on for the site (on unless an admin turned it off)?
     *
     * @return bool
     */
    public static function enabled(): bool {
        $value = get_config('local_forumoverallcomments', 'enabled');
        return $value === false || !empty($value);
    }

    /**
     * Does this forum use whole forum grading, with the comment switched on?
     *
     * @param cm_info $cm
     * @return bool
     */
    public static function available(cm_info $cm): bool {
        global $DB;
        if ($cm->modname !== 'forum' || !self::enabled()) {
            return false;
        }
        return (int) $DB->get_field('forum', 'grade_forum', ['id' => $cm->instance]) !== 0;
    }

    /**
     * The forum's whole-forum grade item.
     *
     * @param cm_info $cm
     * @return \grade_item|null
     */
    public static function get_grade_item(cm_info $cm): ?\grade_item {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'forum', 'iteminstance' => $cm->instance,
            'courseid' => $cm->course, 'itemnumber' => self::ITEMNUMBER]);
        return $item ?: null;
    }

    /**
     * Can the current user write the comment for this learner (as they could grade them in the forum's grader:
     * mod/forum:grade, and their groups)?
     *
     * @param cm_info $cm
     * @param int $userid The learner
     * @return bool
     */
    public static function can_edit(cm_info $cm, int $userid): bool {
        global $USER;
        if (!self::available($cm)) {
            return false;
        }
        $gradeitem = \core_grades\component_gradeitem::instance('mod_forum', \context_module::instance($cm->id), 'forum');
        $learner = \core_user::get_user($userid);
        return $learner && $gradeitem->is_grading_enabled() && $gradeitem->user_can_grade($learner, $USER);
    }

    /**
     * The comment for the marker: as plain text for the box, and whether it can be changed.
     *
     * A comment written with formatting in the gradebook comes back as plain text; saving it from the grader keeps
     * the words and drops the formatting.
     *
     * @param cm_info $cm
     * @param int $userid The learner
     * @return stdClass text, locked (the gradebook won't take changes)
     */
    public static function for_marker(cm_info $cm, int $userid): stdClass {
        $result = (object) ['text' => '', 'locked' => false];
        $item = self::get_grade_item($cm);
        if (!$item) {
            return $result;
        }
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]);
        $result->locked = $item->is_locked() || ($grade && $grade->is_locked());
        if ($grade && trim((string) $grade->feedback) !== '') {
            $result->text = self::to_plain((string) $grade->feedback, (int) ($grade->feedbackformat ?? FORMAT_MOODLE));
        }
        return $result;
    }

    /**
     * The comment as the learner sees it, as HTML: only once the grade is visible to them in the gradebook (unless the
     * viewer can see hidden grades).
     *
     * @param cm_info $cm
     * @param int $userid The learner
     * @return string '' when there's none, or it's hidden from the viewer
     */
    public static function for_learner(cm_info $cm, int $userid): string {
        $item = self::get_grade_item($cm);
        if (!$item) {
            return '';
        }
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]);
        if (!$grade || trim(strip_tags((string) $grade->feedback)) === '') {
            return '';
        }
        $grade->grade_item = $item;
        $context = \context_module::instance($cm->id);
        if (($item->is_hidden() || $grade->is_hidden()) && !has_capability('moodle/grade:viewhidden', $context)) {
            return '';
        }
        return format_text($grade->feedback, $grade->feedbackformat ?? FORMAT_MOODLE, ['context' => $context]);
    }

    /**
     * Save the comment as the learner's gradebook feedback for the whole forum grade.
     *
     * A grade changed by hand in the gradebook keeps its feedback there unless it is set as an override, so it is.
     *
     * @param cm_info $cm
     * @param int $userid The learner
     * @param string $text Plain text ('' removes the comment)
     * @throws moodle_exception When the marker can't grade the learner or the gradebook won't take changes
     */
    public static function save(cm_info $cm, int $userid, string $text): void {
        global $USER;
        if (!self::can_edit($cm, $userid)) {
            throw new moodle_exception('nopermissions', 'error', '', get_string('comment', 'local_forumoverallcomments'));
        }
        $item = self::get_grade_item($cm);
        if (!$item) {
            throw new moodle_exception('noitem', 'local_forumoverallcomments');
        }
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]);
        if ($item->is_locked() || ($grade && $grade->is_locked())) {
            throw new moodle_exception('locked', 'local_forumoverallcomments');
        }
        $text = trim(str_replace("\r\n", "\n", $text));
        $feedback = $text === '' ? null : $text;
        if ($grade && $grade->is_overridden()) {
            $ok = $item->update_final_grade($userid, false, self::SOURCE, $feedback, FORMAT_PLAIN, $USER->id);
        } else {
            // No new grade (false): only the feedback changes. Keep the submitted date the forum gave it.
            $ok = $item->update_raw_grade(
                $userid,
                false,
                self::SOURCE,
                $feedback,
                FORMAT_PLAIN,
                $USER->id,
                null,
                $grade ? $grade->timecreated : null,
                $grade ?: null
            );
        }
        if (!$ok) {
            throw new moodle_exception('notsaved', 'local_forumoverallcomments');
        }
        event\comment_saved::create([
            'context' => \context_module::instance($cm->id),
            'objectid' => (int) $item->id,
            'relateduserid' => $userid,
            'other' => ['forumid' => (int) $cm->instance, 'removed' => $feedback === null],
        ])->trigger();
    }

    /**
     * Gradebook feedback as plain text for the box: the words as written (html_to_text() would put bold words in
     * capitals), line breaks and paragraphs kept, list items on their own lines.
     *
     * @param string $feedback
     * @param int $format
     * @return string
     */
    public static function to_plain(string $feedback, int $format): string {
        if ($format === FORMAT_PLAIN || $feedback === strip_tags($feedback)) {
            return $feedback;
        }
        $text = preg_replace('~\s*<br\s*/?>\s*~i', "\n", $feedback);
        $text = preg_replace('~\s*<li[^>]*>\s*~i', "\n- ", $text);
        $text = preg_replace('~\s*</(p|div|h[1-6]|ul|ol|blockquote|tr|table)>\s*~i', "\n\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~[ \t]+\n~', "\n", $text);
        return trim(preg_replace('~\n{3,}~', "\n\n", $text));
    }
}
