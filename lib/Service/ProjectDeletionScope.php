<?php

/**
 * Planninq ProjectDeletionScope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Marks the projects whose delete is running in this request. Deleting a
 * project removes each of its objects one by one, and every removal fires
 * OpenRegister's write events. Listeners that keep a child in step with its
 * project (member stamps, dependency edges) have nothing to keep when the
 * whole project goes, so they ask this scope and skip that work.
 *
 * The marker lives for the request only (a static set, cleared in a finally
 * block), so a crash in the middle of a delete leaves nothing behind.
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
 * @spec openspec/specs/projects/spec.md#requirement-project-deletion-mvp
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * The projects being deleted in this request.
 */
final class ProjectDeletionScope {

	/**
	 * Project uuids whose delete is running, as keys.
	 *
	 * @var array<string,true>
	 */
	private static array $deleting = [];

	/**
	 * Run a project's delete with the project marked as being deleted.
	 *
	 * @param string   $projectId The project uuid.
	 * @param callable $work      The delete.
	 *
	 * @return mixed What the delete returns.
	 *
	 * @spec openspec/specs/projects/spec.md#requirement-project-deletion-mvp
	 */
	public function run(string $projectId, callable $work): mixed {
		$alreadyMarked = isset(self::$deleting[$projectId]);
		self::$deleting[$projectId] = true;
		try {
			return $work();
		} finally {
			if ($alreadyMarked === false) {
				unset(self::$deleting[$projectId]);
			}
		}
	}//end run()

	/**
	 * Whether the project's delete is running in this request.
	 *
	 * @param string $projectId The project uuid; empty is never being deleted.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/projects/spec.md#requirement-project-deletion-mvp
	 */
	public function isDeleting(string $projectId): bool {
		return $projectId !== '' && isset(self::$deleting[$projectId]);
	}//end isDeleting()
}//end class
