<?php

/**
 * Planninq ProjectRoles
 *
 * The roles of the project schema, read from a project's user and group
 * lists the way its OpenRegister rules read them: who may change the
 * project's work (owner, owning group, managers, manager groups, members,
 * member groups). Server code that guards a write outside OpenRegister's
 * own rules asks this class instead of reading `members` alone.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * Who may write a project's work, by user and by group.
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.4
 */
class ProjectRoles {

	/**
	 * The user lists whose people write the project's work.
	 *
	 * @var array<int,string>
	 */
	public const WRITER_USERS = ['managers', 'members'];

	/**
	 * The group lists whose members write the project's work.
	 *
	 * @var array<int,string>
	 */
	public const WRITER_GROUPS = ['ownerGroups', 'managerGroups', 'memberGroups'];

	/**
	 * Whether a person may change the project's tasks, columns, phases and links.
	 *
	 * @param array<string,mixed> $project  The project's data.
	 * @param string              $uid      The user id.
	 * @param array<int,string>   $groupIds The user's group ids.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.4
	 */
	public function mayWrite(array $project, string $uid, array $groupIds): bool {
		if ($uid === '') {
			return false;
		}

		return ($project['owner'] ?? null) === $uid
			|| $this->onAnyList(project: $project, fields: self::WRITER_USERS, uid: $uid) === true
			|| $this->inAnyGroup(project: $project, fields: self::WRITER_GROUPS, groupIds: $groupIds) === true;
	}//end mayWrite()

	/**
	 * Whether a person owns or manages the project: its owner, on its
	 * `managers` list, or in one of its owning or managing groups.
	 *
	 * @param array<string,mixed> $project  The project's data.
	 * @param string              $uid      The user id.
	 * @param array<int,string>   $groupIds The user's group ids.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-2.1
	 */
	public function mayManage(array $project, string $uid, array $groupIds): bool {
		if ($uid === '') {
			return false;
		}

		return ($project['owner'] ?? null) === $uid
			|| $this->onAnyList(project: $project, fields: ['managers'], uid: $uid) === true
			|| $this->inAnyGroup(project: $project, fields: ['ownerGroups', 'managerGroups'], groupIds: $groupIds) === true;
	}//end mayManage()

	/**
	 * The user lists a person can be on.
	 *
	 * @var array<int,string>
	 */
	public const USER_LISTS = ['managers', 'members', 'viewers'];

	/**
	 * Whether a person is on the project at all: its owner or on a user list.
	 *
	 * @param array<string,mixed> $project The project's data.
	 * @param string              $uid     The user id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.2
	 */
	public function holdsUser(array $project, string $uid): bool {
		if ($uid === '') {
			return false;
		}

		if (($project['owner'] ?? null) === $uid) {
			return true;
		}

		foreach (self::USER_LISTS as $field) {
			if (in_array($uid, $this->listOf(project: $project, field: $field), true) === true) {
				return true;
			}
		}

		return false;
	}//end holdsUser()

	/**
	 * The project without one person: off every user list, and when they owned
	 * it, ownership passes to the first remaining manager in alphabetical
	 * order, else to the first remaining member. With nobody left in person
	 * but an owning group, `owner` becomes empty and the group carries on.
	 * Only the lists that held the person, and `owner` when it moves, are
	 * returned changed.
	 *
	 * @param array<string,mixed> $project The project's data.
	 * @param string              $uid     The user id.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.2
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
	 */
	public function withoutUser(array $project, string $uid): array {
		foreach (self::USER_LISTS as $field) {
			$list = $this->listOf(project: $project, field: $field);
			if (in_array($uid, $list, true) === true) {
				$project[$field] = array_values(array_filter($list, static fn (string $entry): bool => $entry !== $uid));
			}
		}

		if (($project['owner'] ?? null) === $uid) {
			$project['owner'] = $this->successor(project: $project);
		}

		return $project;
	}//end withoutUser()

	/**
	 * Whether the person is on any of the named user lists.
	 *
	 * @param array<string,mixed> $project The project's data.
	 * @param array<int,string>   $fields  The list fields to look in.
	 * @param string              $uid     The user id.
	 *
	 * @return bool
	 */
	private function onAnyList(array $project, array $fields, string $uid): bool {
		foreach ($fields as $field) {
			if (in_array($uid, $this->listOf(project: $project, field: $field), true) === true) {
				return true;
			}
		}

		return false;
	}//end onAnyList()

	/**
	 * Whether any of the person's groups is on any of the named group lists.
	 *
	 * @param array<string,mixed> $project  The project's data.
	 * @param array<int,string>   $fields   The group list fields to look in.
	 * @param array<int,string>   $groupIds The user's group ids.
	 *
	 * @return bool
	 */
	private function inAnyGroup(array $project, array $fields, array $groupIds): bool {
		foreach ($fields as $field) {
			if (array_intersect($this->listOf(project: $project, field: $field), $groupIds) !== []) {
				return true;
			}
		}

		return false;
	}//end inAnyGroup()

	/**
	 * Who owns the project once its owner leaves: the first manager or member by name, or nobody when only a group is left.
	 *
	 * With no person to hand over to but an owning group, the owner is empty and
	 * the group carries on (task 5.1). Otherwise the owner field is left as it was.
	 *
	 * @param array<string,mixed> $project The project's data, the leaving owner already off the lists.
	 *
	 * @return string The new owner, or the current one when nothing changes.
	 */
	private function successor(array $project): string {
		foreach (['managers', 'members'] as $field) {
			$candidates = $this->listOf(project: $project, field: $field);
			sort($candidates);
			if ($candidates !== []) {
				return $candidates[0];
			}
		}

		if ($this->listOf(project: $project, field: 'ownerGroups') !== []) {
			return '';
		}

		return (string)($project['owner'] ?? '');
	}//end successor()

	/**
	 * Whether the project is still looked after: a group owns it, or anyone
	 * who writes the project's work is left in person.
	 *
	 * @param array<string,mixed> $project The project's data.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.2
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
	 */
	public function hasWriters(array $project): bool {
		// An owning group keeps the project managed without any one person (task 5.1).
		if ($this->listOf(project: $project, field: 'ownerGroups') !== []) {
			return true;
		}

		foreach (self::WRITER_USERS as $field) {
			if ($this->listOf(project: $project, field: $field) !== []) {
				return true;
			}
		}

		return false;
	}//end hasWriters()

	/**
	 * The group lists a group can be on.
	 *
	 * @var array<int,string>
	 */
	public const GROUP_LISTS = ['ownerGroups', 'managerGroups', 'memberGroups', 'viewerGroups'];

	/**
	 * The project without one group: off every group list it was on.
	 *
	 * @param array<string,mixed> $project The project's data.
	 * @param string              $gid     The group id.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.3
	 */
	public function withoutGroup(array $project, string $gid): array {
		foreach (self::GROUP_LISTS as $field) {
			$list = $this->listOf(project: $project, field: $field);
			if (in_array($gid, $list, true) === true) {
				$project[$field] = array_values(array_filter($list, static fn (string $entry): bool => $entry !== $gid));
			}
		}

		return $project;
	}//end withoutGroup()

	/**
	 * One list of a project as strings, or an empty list.
	 *
	 * @param array<string,mixed> $project The project's data.
	 * @param string              $field   The property.
	 *
	 * @return array<int,string>
	 */
	private function listOf(array $project, string $field): array {
		$value = ($project[$field] ?? []);
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_string'));
	}//end listOf()
}//end class
