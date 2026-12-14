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
 * Matches listed in the attempts report.
 *
 * @package    mod_playercards
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playercards\local;

/**
 * Decides which matches the attempts report lists for the current user.
 *
 * With separate groups, a student's matches are only shown to the teachers of their group, as core
 * modules do with their reports.
 */
class report_audience {
    /**
     * Returns the finished matches the current user may see, newest first.
     *
     * Follows the group selected in the activity's group menu. With separate groups, a user who
     * belongs to no group and cannot access all groups gets none, instead of falling back to
     * "all participants".
     *
     * @param \cm_info|\stdClass $cm Course module of the activity.
     * @param \context_module $context Context of the activity.
     * @param int $playercardsid Activity instance id.
     * @return \stdClass[] Attempt records keyed by id.
     */
    public static function get_attempts(\cm_info|\stdClass $cm, \context_module $context, int $playercardsid): array {
        global $DB;

        if (self::is_outside_every_group($cm, $context)) {
            return [];
        }

        $params = ['playercardsid' => $playercardsid];
        $groupjoin = '';
        $groupid = (int) groups_get_activity_group($cm, true);
        if ($groupid > 0) {
            $groupjoin = 'JOIN {groups_members} gm ON gm.userid = a.userid AND gm.groupid = :groupid';
            $params['groupid'] = $groupid;
        }

        $sql = "SELECT a.id, a.userid, a.aidifficulty, a.result, a.lpremaining, a.turnsplayed, a.score, a.timecreated
                  FROM {playercards_attempts} a
                  JOIN {user} u ON u.id = a.userid
                       $groupjoin
                 WHERE a.playercardsid = :playercardsid
              ORDER BY a.timecreated DESC, a.id DESC";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Tells whether the activity uses separate groups and the current user may see none of them.
     *
     * @param \cm_info|\stdClass $cm Course module of the activity.
     * @param \context_module $context Context of the activity.
     * @return bool
     */
    public static function is_outside_every_group(\cm_info|\stdClass $cm, \context_module $context): bool {
        $separate = (int) groups_get_activity_groupmode($cm) === SEPARATEGROUPS;
        return $separate && (int) groups_get_activity_group($cm, true) === 0
            && !has_capability('moodle/site:accessallgroups', $context);
    }
}
