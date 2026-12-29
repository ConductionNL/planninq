<?php

/**
 * Planninq ObjectFieldMerge
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writes a few fields onto many stored planninq objects of one schema in one
 * OpenRegister bulk write. OpenRegister's bulk save merges: a row changes only
 * the fields it carries and keeps the rest. The write is the system's: no
 * lifecycle events, no audit rows and no validation, with RBAC and
 * multitenancy off, so it is for bookkeeping fields planninq keeps in step
 * itself (access lists, the task counter), never for a user's edit.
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
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;

/**
 * Merges bookkeeping fields into stored objects in one bulk write.
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
 */
final class ObjectFieldMerge {

	/**
	 * The register every planninq object lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * Merge fields into stored objects of one schema.
	 *
	 * A row whose uuid names no stored object would be created by the bulk
	 * save, so only uuids just read from the store belong here. The caller
	 * checks that the service has saveObjects().
	 *
	 * @param object                             $objectService OpenRegister's ObjectService.
	 * @param string                             $schema        The schema slug.
	 * @param array<string,array<string,mixed>>  $fields        The fields to write, by object uuid.
	 *
	 * @return array{written:int,refused:int} The objects written and refused.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	public function merge(object $objectService, string $schema, array $fields): array {
		if ($fields === []) {
			return ['written' => 0, 'refused' => 0];
		}

		$rows = [];
		foreach ($fields as $uuid => $values) {
			$rows[] = ['id' => (string)$uuid] + $values;
		}

		$result = $objectService->saveObjects(
			objects: $rows,
			options: new BulkSaveOptions(
				defaults: new BulkBatchDefaults(register: self::REGISTER, schema: $schema),
				validation: false,
				events: false,
				audit: false
			),
			_rbac: false,
			_multitenancy: false
		);

		$statistics = (array)($result['statistics'] ?? []);
		$written    = ((int)($statistics['updated'] ?? 0) + (int)($statistics['unchanged'] ?? 0));

		return ['written' => $written, 'refused' => max(0, (count($rows) - $written))];
	}//end merge()
}//end class
