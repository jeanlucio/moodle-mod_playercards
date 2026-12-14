<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Tests for the matches listed in the attempts report.
 *
 * @package    mod_playercards
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playercards\local;

/**
 * Checks that the attempts report lists only the matches of the groups the viewer may see.
 *
 * @package    mod_playercards
 * @covers     \mod_playercards\local\report_audience
 */
final class report_audience_test extends \advanced_testcase {
    /** @var \stdClass Course with two groups. */
    private \stdClass $course;

    /** @var \stdClass Student in group A. */
    private \stdClass $studenta;

    /** @var \stdClass Student in group B. */
    private \stdClass $studentb;

    /** @var \stdClass Group A. */
    private \stdClass $groupa;

    /**
     * Builds a course with two groups and one student in each.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->studenta = $generator->create_and_enrol($this->course, 'student');
        $this->studentb = $generator->create_and_enrol($this->course, 'student');
        $this->groupa = $generator->create_group(['courseid' => $this->course->id]);
        $groupb = $generator->create_group(['courseid' => $this->course->id]);
        $generator->create_group_member(['groupid' => $this->groupa->id, 'userid' => $this->studenta->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $this->studentb->id]);
    }

    /**
     * Creates an activity in the given group mode, with one finished match per student.
     *
     * @param int $groupmode NOGROUPS, SEPARATEGROUPS or VISIBLEGROUPS.
     * @return \cm_info
     */
    private function create_activity(int $groupmode): \cm_info {
        global $DB;
        $instance = $this->getDataGenerator()->create_module('playercards', [
            'course' => $this->course->id,
            'groupmode' => $groupmode,
        ]);
        foreach ([$this->studenta, $this->studentb] as $student) {
            $DB->insert_record('playercards_attempts', (object) [
                'playercardsid' => $instance->id,
                'userid' => $student->id,
                'deckid' => 0,
                'aidifficulty' => 'easy',
                'result' => 'win',
                'lpremaining' => 10,
                'turnsplayed' => 5,
                'score' => 1,
                'timecreated' => time(),
            ]);
        }
        return get_fast_modinfo($this->course)->get_cm($instance->cmid);
    }

    /**
     * Returns the ids of the students whose matches the current user sees.
     *
     * @param \cm_info $cm Course module of the activity.
     * @return int[] Sorted student ids.
     */
    private function listed_students(\cm_info $cm): array {
        $attempts = report_audience::get_attempts($cm, \context_module::instance($cm->id), (int) $cm->instance);
        $userids = array_values(array_unique(array_map(static fn(\stdClass $a): int => (int) $a->userid, $attempts)));
        sort($userids);
        return $userids;
    }

    /**
     * Without groups, the teacher sees the matches of every student.
     */
    public function test_without_groups_every_match_is_listed(): void {
        $cm = $this->create_activity(NOGROUPS);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));

        $expected = [(int) $this->studenta->id, (int) $this->studentb->id];
        sort($expected);
        $this->assertSame($expected, $this->listed_students($cm));
    }

    /**
     * With separate groups, a teacher of group A sees only the matches of group A.
     */
    public function test_separate_groups_limit_a_teacher_to_their_group(): void {
        $cm = $this->create_activity(SEPARATEGROUPS);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groupa->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);

        $this->assertFalse(report_audience::is_outside_every_group($cm, \context_module::instance($cm->id)));
        $this->assertSame([(int) $this->studenta->id], $this->listed_students($cm));
    }

    /**
     * With separate groups, a teacher in no group and without access to all groups sees no match.
     */
    public function test_separate_groups_show_nothing_to_a_teacher_outside_every_group(): void {
        $cm = $this->create_activity(SEPARATEGROUPS);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));

        $this->assertTrue(report_audience::is_outside_every_group($cm, \context_module::instance($cm->id)));
        $this->assertSame([], $this->listed_students($cm));
    }

    /**
     * With separate groups, a teacher who may access all groups sees every match.
     */
    public function test_separate_groups_show_everything_to_a_teacher_with_access_to_all_groups(): void {
        $cm = $this->create_activity(SEPARATEGROUPS);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));

        $expected = [(int) $this->studenta->id, (int) $this->studentb->id];
        sort($expected);
        $this->assertFalse(report_audience::is_outside_every_group($cm, \context_module::instance($cm->id)));
        $this->assertSame($expected, $this->listed_students($cm));
    }

    /**
     * The activity declares group support, so the course's group mode reaches it.
     */
    public function test_activity_supports_groups(): void {
        $this->assertTrue(playercards_supports(FEATURE_GROUPS));
    }
}
