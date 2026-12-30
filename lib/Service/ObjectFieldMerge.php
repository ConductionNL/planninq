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
 * audit rows, no validation and no update events (only the pre-save guard of
 * a schema with a lifecycle), with RBAC and multitenancy off, so it is for
 * bookkeeping fields planninq keeps in step itself (access lists, the state
 * of a copy), never for a user's edit.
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
	 * Constructor.
	 *
	 * @param object $objectService OpenRegister's ObjectService; the caller checks that it has saveObjects().
	 */
	public function __construct(
		private readonly object $objectService,
	) {
	}//end __construct()

	/**
	 * Merge fields into stored objects of one schema.
	 *
	 * A row whose uuid names no stored object would be created by the bulk
	 * save, so only uuids just read from the store belong here.
	 *
	 * @param string                            $schema The schema slug.
	 * @param array<string,array<string,mixed>> $fields The fields to write, by object uuid.
	 *
	 * @return array{written:int,refused:int} The objects written and refused.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	public function merge(string $schema, array $fields): array {
		if ($fields === []) {
			return ['written' => 0, 'refused' => 0];
		}

		$rows   = self::rows(fields: $fields);
		$result = $this->objectService->saveObjects(objects: $rows, options: self::options(schema: $schema), _rbac: false, _multitenancy: false);

		$statistics = (array)($result['statistics'] ?? []);
		$written    = ((int)($statistics['updated'] ?? 0) + (int)($statistics['unchanged'] ?? 0));

		return ['written' => $written, 'refused' => max(0, (count($fields) - $written))];
	}//end merge()

	/**
	 * The options of the bookkeeping write: the schema in planninq's register, no validation, events or audit rows.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return BulkSaveOptions
	 */
	private static function options(string $schema): BulkSaveOptions {
		return new BulkSaveOptions(
			defaults: new BulkBatchDefaults(register: self::REGISTER, schema: $schema),
			validation: false,
			events: false,
			audit: false
		);
	}//end options()

	/**
	 * The bulk rows: each object's id with the fields to write.
	 *
	 * @param array<string,array<string,mixed>> $fields The fields to write, by object uuid.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows(array $fields): array {
		$rows = [];
		foreach ($fields as $uuid => $values) {
			$rows[] = ['id' => (string)$uuid] + $values;
		}

		return $rows;
	}//end rows()
}//end class
