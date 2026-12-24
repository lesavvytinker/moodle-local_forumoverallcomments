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
 * Save the overall comment from whole forum grading into the gradebook.
 *
 * @package    local_forumoverallcomments
 * @copyright  2026 Daniel Maloney
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_comment extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The forum\'s course module id'),
            'userid' => new external_value(PARAM_INT, 'The learner'),
            'text' => new external_value(PARAM_RAW, 'The comment as plain text (empty removes it)'),
        ]);
    }

    /**
     * Save the comment.
     *
     * @param int $cmid
     * @param int $userid
     * @param string $text
     * @return array
     */
    public static function execute(int $cmid, int $userid, string $text): array {
        ['cmid' => $cmid, 'userid' => $userid, 'text' => $text] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'userid' => $userid, 'text' => $text]
        );
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'forum');
        self::validate_context(\context_module::instance($cm->id));
        comment::save($cm, $userid, $text);
        return ['saved' => true];
    }

    /**
     * What comes back.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Saved'),
        ]);
    }
}
