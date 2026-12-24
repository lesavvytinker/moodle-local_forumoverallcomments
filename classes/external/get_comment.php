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

namespace local_forumoverallcomments\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_forumoverallcomments\comment;

/**
 * The overall comment in whole forum grading: for the marker's box, or the learner's View grades.
 *
 * @package    local_forumoverallcomments
 * @copyright  2026 Daniel Maloney
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_comment extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The forum\'s course module id'),
            'userid' => new external_value(PARAM_INT, 'The learner'),
        ]);
    }

    /**
     * Get the comment. A marker who can grade the learner gets the text to edit; the learner (or anyone who can see
     * their grades) gets it as HTML once it's released.
     *
     * @param int $cmid
     * @param int $userid
     * @return array
     */
    public static function execute(int $cmid, int $userid): array {
        global $USER;
        ['cmid' => $cmid, 'userid' => $userid] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'userid' => $userid]
        );
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'forum');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        $result = ['available' => false, 'canedit' => false, 'locked' => false, 'text' => '', 'html' => ''];
        if (!comment::available($cm)) {
            return $result;
        }
        $result['available'] = true;
        if (comment::can_edit($cm, $userid)) {
            $comment = comment::for_marker($cm, $userid);
            $result['canedit'] = !$comment->locked;
            $result['locked'] = $comment->locked;
            $result['text'] = $comment->text;
        }
        if (
            (int) $USER->id === $userid
                || has_capability('moodle/grade:viewall', \context_course::instance($course->id))
        ) {
            $result['html'] = comment::for_learner($cm, $userid);
        }
        return $result;
    }

    /**
     * What comes back.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'available' => new external_value(PARAM_BOOL, 'The forum uses whole forum grading with the comment on'),
            'canedit' => new external_value(PARAM_BOOL, 'The current user can write the comment'),
            'locked' => new external_value(PARAM_BOOL, 'The grade is locked in the gradebook'),
            'text' => new external_value(PARAM_RAW, 'The comment as plain text, for the marker'),
            'html' => new external_value(PARAM_RAW, 'The comment as shown to the learner (once released)'),
        ]);
    }
}
