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

/**
 * Hook callbacks.
 *
 * @package    local_forumoverallcomments
 * @copyright  2026 Daniel Maloney
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * A forum with whole forum grading: an overall comment box in the grader, and the comment in the learner's
     * View grades. The script only adds them; what each person may see or change is checked when it asks.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;
        try {
            if (during_initial_install() || $PAGE->pagetype !== 'mod-forum-view' || !$PAGE->cm) {
                return;
            }
            if (!comment::available($PAGE->cm)) {
                return;
            }
            $PAGE->requires->js_call_amd('local_forumoverallcomments/comment', 'init', [(int) $PAGE->cm->id]);
        } catch (\Throwable $e) {
            debugging('Forum overall comments: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
