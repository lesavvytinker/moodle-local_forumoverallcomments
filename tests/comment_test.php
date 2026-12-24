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

use core_external\external_api;
use local_forumoverallcomments\external\get_comment;
use local_forumoverallcomments\external\save_comment;

#[\PHPUnit\Framework\Attributes\CoversClass(comment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_comment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(save_comment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(event\comment_saved::class)]
/**
 * Tests for the overall comment in whole forum grading.
 *
 * @package    local_forumoverallcomments
 * @category   test
 * @copyright  2026 Daniel Maloney
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_forumoverallcomments\comment
 * @covers     \local_forumoverallcomments\external\get_comment
 * @covers     \local_forumoverallcomments\external\save_comment
 * @covers     \local_forumoverallcomments\event\comment_saved
 */
final class comment_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
    }

    /**
     * A course with a forum graded as a whole, a marker and two learners.
     *
     * @return \stdClass course, forum, cm, teacher, student, other
     */
    private function setup_forum(): \stdClass {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $result = (object) [
            'course' => $course,
            'teacher' => $gen->create_and_enrol($course, 'editingteacher'),
            'student' => $gen->create_and_enrol($course, 'student'),
            'other' => $gen->create_and_enrol($course, 'student'),
            'forum' => $gen->create_module('forum', ['course' => $course->id, 'grade_forum' => 10]),
        ];
        $result->cm = get_fast_modinfo($course)->get_cm($result->forum->cmid);
        return $result;
    }

    /**
     * Save a comment as the web service would.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param string $text
     */
    private function save(\cm_info $cm, int $userid, string $text): void {
        $result = save_comment::execute($cm->id, $userid, $text);
        external_api::clean_returnvalue(save_comment::execute_returns(), $result);
    }

    /**
     * Get a comment as the web service would.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return array
     */
    private function get(\cm_info $cm, int $userid): array {
        $result = get_comment::execute($cm->id, $userid);
        return external_api::clean_returnvalue(get_comment::execute_returns(), $result);
    }

    /**
     * Grade in the forum's grader (simple direct grading), as the grader's Save does.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param int $grade
     */
    private function grade_in_grader(\cm_info $cm, int $userid, int $grade): void {
        \core_grades\grades\grader\gradingpanel\point\external\store::execute(
            'mod_forum',
            \context_module::instance($cm->id)->id,
            'forum',
            $userid,
            false,
            'grade=' . $grade
        );
    }

    /**
     * The learner's whole forum grade row.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return \stdClass|false
     */
    private function grade_row(\cm_info $cm, int $userid) {
        global $DB;
        $item = comment::get_grade_item($cm);
        return $DB->get_record('grade_grades', ['itemid' => $item->id, 'userid' => $userid]);
    }

    /**
     * Only forums with whole forum grading, and only with the setting on.
     */
    public function test_available(): void {
        $data = $this->setup_forum();
        $this->assertTrue(comment::available($data->cm));
        $plain = $this->getDataGenerator()->create_module('forum', ['course' => $data->course->id]);
        $this->assertFalse(comment::available(get_fast_modinfo($data->course)->get_cm($plain->cmid)));
        set_config('enabled', 0, 'local_forumoverallcomments');
        $this->assertFalse(comment::available($data->cm));
    }

    /**
     * The comment goes to the gradebook, and saving a grade in the grader leaves it alone (and the other way round).
     */
    public function test_comment_and_grade_are_independent(): void {
        $data = $this->setup_forum();
        $this->setUser($data->teacher);

        // Before any grade.
        $this->save($data->cm, $data->student->id, "Good start.\r\nAdd references.");
        $row = $this->grade_row($data->cm, $data->student->id);
        $this->assertSame("Good start.\nAdd references.", $row->feedback);
        $this->assertEquals(FORMAT_PLAIN, $row->feedbackformat);
        $this->assertNull($row->finalgrade);

        // Grading keeps the comment.
        $this->grade_in_grader($data->cm, $data->student->id, 7);
        $row = $this->grade_row($data->cm, $data->student->id);
        $this->assertEquals(7, (float) $row->finalgrade);
        $this->assertSame("Good start.\nAdd references.", $row->feedback);

        // Changing the comment keeps the grade.
        $this->save($data->cm, $data->student->id, 'Well argued.');
        $row = $this->grade_row($data->cm, $data->student->id);
        $this->assertEquals(7, (float) $row->finalgrade);
        $this->assertSame('Well argued.', $row->feedback);

        $result = $this->get($data->cm, $data->student->id);
        $this->assertTrue($result['canedit']);
        $this->assertSame('Well argued.', $result['text']);

        // A blank comment removes it.
        $this->save($data->cm, $data->student->id, '   ');
        $this->assertNull($this->grade_row($data->cm, $data->student->id)->feedback);
    }

    /**
     * The learner sees their own comment once released, can't change it, and can't see anyone else's.
     */
    public function test_learner_view(): void {
        $data = $this->setup_forum();
        $this->setUser($data->teacher);
        $this->grade_in_grader($data->cm, $data->student->id, 8);
        $this->save($data->cm, $data->student->id, 'Well argued.');
        $this->save($data->cm, $data->other->id, 'For the other learner.');

        $this->setUser($data->student);
        $result = $this->get($data->cm, $data->student->id);
        $this->assertFalse($result['canedit']);
        $this->assertSame('', $result['text']);
        $this->assertStringContainsString('Well argued.', $result['html']);

        $result = $this->get($data->cm, $data->other->id);
        $this->assertSame('', $result['html']);
        $this->assertSame('', $result['text']);

        // Hidden in the gradebook: not shown yet.
        comment::get_grade_item($data->cm)->set_hidden(1);
        $this->assertSame('', $this->get($data->cm, $data->student->id)['html']);

        $this->expectException(\moodle_exception::class);
        $this->save($data->cm, $data->student->id, 'Changed by the learner');
    }

    /**
     * A grade overridden in the gradebook keeps its grade and takes the comment; a locked one refuses it.
     */
    public function test_overridden_and_locked(): void {
        $data = $this->setup_forum();
        $this->setUser($data->teacher);
        $this->grade_in_grader($data->cm, $data->student->id, 6);
        $item = comment::get_grade_item($data->cm);
        $item->update_final_grade($data->student->id, 9, 'test');

        $this->save($data->cm, $data->student->id, 'After the override.');
        $row = $this->grade_row($data->cm, $data->student->id);
        $this->assertNotEmpty($row->overridden);
        $this->assertEquals(9, (float) $row->finalgrade);
        $this->assertSame('After the override.', $row->feedback);

        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $data->student->id]);
        $grade->set_locked(1);
        $result = $this->get($data->cm, $data->student->id);
        $this->assertTrue($result['locked']);
        $this->assertFalse($result['canedit']);
        $this->expectException(\moodle_exception::class);
        $this->save($data->cm, $data->student->id, 'Too late');
    }

    /**
     * A comment written with formatting in the gradebook comes to the box as plain text.
     */
    public function test_formatted_feedback_as_plain_text(): void {
        $data = $this->setup_forum();
        $this->setUser($data->teacher);
        $this->grade_in_grader($data->cm, $data->student->id, 6);
        comment::get_grade_item($data->cm)->update_raw_grade(
            $data->student->id,
            false,
            'test',
            '<p>Strong <strong>analysis</strong>.</p>',
            FORMAT_HTML
        );
        $this->assertSame('Strong analysis.', $this->get($data->cm, $data->student->id)['text']);
    }

    /**
     * Saving logs who changed whose comment.
     */
    public function test_event(): void {
        $data = $this->setup_forum();
        $this->setUser($data->teacher);
        $sink = $this->redirectEvents();
        $this->save($data->cm, $data->student->id, 'Logged.');
        $events = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \local_forumoverallcomments\event\comment_saved
        ));
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals($data->student->id, $events[0]->relateduserid);
        $this->assertEquals($data->teacher->id, $events[0]->userid);
        $this->assertFalse($events[0]->other['removed']);
    }
}
