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

namespace local_forumoverallcomments\event;

/**
 * An overall comment in whole forum grading was saved (or removed).
 *
 * @package    local_forumoverallcomments
 * @copyright  2026 Daniel Maloney
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @property-read array $other {
 *      - int forumid: the forum
 *      - bool removed: the comment was removed
 * }
 */
class comment_saved extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'grade_items';
    }

    #[\Override]
    public static function get_name() {
        return get_string('eventcommentsaved', 'local_forumoverallcomments');
    }

    #[\Override]
    public function get_description() {
        $action = !empty($this->other['removed']) ? 'removed' : 'saved';
        return "The user with id '{$this->userid}' {$action} the overall comment for the user with id "
            . "'{$this->relateduserid}' in the forum with course module id '{$this->contextinstanceid}'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/forum/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'grade_items', 'restore' => \core\event\base::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['forumid' => ['db' => 'forum', 'restore' => 'forum']];
    }
}
