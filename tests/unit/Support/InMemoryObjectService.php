<?php

/**
 * In-memory stand-in for OpenRegister's ObjectService, for membership tests.
 *
 * Extends {@see ObjectServiceDouble}, so every method keeps OpenRegister's
 * parameter NAMES: a named argument the real service lacks fails here too. The
 * bodies keep rows in memory and record every write and search, so a test can
 * assert what reached OpenRegister rather than what a mock was told to return.
 *
 * Filter semantics mirror `MagicSearchHandler::applyObjectFilters()` for the two
 * shapes planninq sends: a scalar is an equality test, a list is `IN`.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Support;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Rows by schema slug and uuid, with a record of every call.
 */
class InMemoryObjectService extends ObjectServiceDouble {

	/**
	 * Stored rows: schema slug => uuid => data.
	 *
	 * @var array<string, array<string, array<string,mixed>>>
	 */
	public array $rows = [];

	/**
	 * Every saveObject() call, in order.
	 *
	 * @var array<int, array<string,mixed>>
	 */
	public array $saves = [];

	/**
	 * Every find() call, in order.
	 *
	 * @var array<int, array<string,mixed>>
	 */
	public array $finds = [];

	/**
	 * Every deleteObject() call, in order.
	 *
	 * @var array<int, array<string,mixed>>
	 */
	public array $deletes = [];

	/**
	 * Runs at every deleteObject() call with the uuid, to observe state at delete time.
	 *
	 * @var (\Closure(string):void)|null
	 */
	public ?\Closure $onDelete = null;

	/**
	 * Every searchObjectsBySlug() call, in order.
	 *
	 * @var array<int, array<string,mixed>>
	 */
	public array $searches = [];

	/**
	 * Uuids whose saveObject() throws, to exercise per-row failure handling.
	 *
	 * @var array<int,string>
	 */
	public array $failingSaves = [];

	/**
	 * Runs before a save is stored, as OpenRegister's pre-save events do: gets
	 * the schema slug, the uuid and the object, returns the object to store.
	 *
	 * @var (\Closure(string,string,array<string,mixed>):array<string,mixed>)|null
	 */
	public ?\Closure $beforeSave = null;

	/**
	 * Schema slug => schema id, the id found entities carry as OpenRegister's do.
	 *
	 * @var array<string,int|string>
	 */
	public array $schemaIdsBySlug = [];

	/**
	 * Store a row.
	 *
	 * @param string $schema The schema slug.
	 * @param string $uuid The uuid.
	 * @param array<string,mixed> $data The object data.
	 *
	 * @return void
	 */
	public function seed(string $schema, string $uuid, array $data): void {
		$this->rows[$schema][$uuid] = $data;

	}//end seed()

	/**
	 * {@inheritDoc}
	 */
	public function find(
		int|string $id,
		?ObjectFindOptions $options = null,
		bool $_rbac = true,
		bool $_multitenancy = true
	): ?object {
		$_extend = $options?->extend ?? [];
		$files = $options?->files ?? false;
		$register = $options?->register;
		$schema = $options?->schema;
		$_render = $options?->render ?? true;
		$_audit = $options?->audit ?? true;
		$this->finds[] = [
			'id' => (string)$id,
			'register' => $register,
			'schema' => $schema,
			'_rbac' => $_rbac,
			'_multitenancy' => $_multitenancy,
		];

		$table = $this->tableAnswering(id: (string)$id, schema: (string)$schema);
		if ($table === null) {
			throw new \RuntimeException('Object not found: ' . $schema . '/' . $id);
		}

		return self::entity(uuid: (string)$id, data: $this->rows[$table][(string)$id], register: '1', schema: (string)($this->schemaIdsBySlug[$table] ?? ''));
	}//end find()

	/**
	 * The table a find answers from: as OpenRegister, a missed uuid is retried in the other tables of the register.
	 *
	 * @param string $id     The identifier.
	 * @param string $schema The schema slug asked for.
	 *
	 * @return string|null The schema slug holding the row, or null on a miss.
	 */
	private function tableAnswering(string $id, string $schema): ?string {
		if (isset($this->rows[$schema][$id]) === true) {
			return $schema;
		}

		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) !== 1) {
			return null;
		}

		foreach ($this->rows as $table => $rows) {
			if (isset($rows[$id]) === true) {
				return $table;
			}
		}

		return null;
	}//end tableAnswering()

	/**
	 * {@inheritDoc}
	 */
	public function searchObjectsBySlug(
		RegisterSchemaSlugs $target,
		array $filters = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array|int {
		$registerSlug = $target->register;
		$schemaSlug   = $target->schema;
		$this->searches[] = [
			'register' => $registerSlug,
			'schema' => $schemaSlug,
			'filters' => $filters,
			'_rbac' => $_rbac,
			'_multitenancy' => $_multitenancy,
		];

		$found = [];
		foreach (($this->rows[$schemaSlug] ?? []) as $uuid => $data) {
			if ($this->matches(data: $data, filters: $filters) === true) {
				$found[] = self::entity(uuid: (string)$uuid, data: $data);
			}
		}

		return $found;
	}//end searchObjectsBySlug()

	/**
	 * {@inheritDoc}
	 */
	public function saveObject(
		array|object $object,
		ObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): ?object {
		$extend = $options->extend ?? [];
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		$silent = $options->policy->silent ?? false;
		$_validation = $options->policy->validation ?? true;
		$this->saves[] = [
			'object' => $object,
			'register' => $register,
			'schema' => $schema,
			'uuid' => $uuid,
			'_rbac' => $_rbac,
			'_multitenancy' => $_multitenancy,
			'silent' => $silent,
			'_validation' => $_validation,
			'system' => (class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext') === true && (new \OCA\OpenRegister\Service\SystemOperationContext())->isActive() === true),
		];

		if (in_array((string)$uuid, $this->failingSaves, true) === true) {
			throw new \RuntimeException('save refused for ' . $uuid);
		}

		// A create (no uuid) gets one, as OpenRegister gives it.
		if ($uuid === null || $uuid === '') {
			$uuid = sprintf('00000000-0000-4000-8000-%012d', count($this->saves));
		}

		if ($this->beforeSave !== null) {
			$object = ($this->beforeSave)((string)$schema, (string)$uuid, (array)$object);
		}

		$this->rows[(string)$schema][(string)$uuid] = (array)$object;

		return self::entity(uuid: (string)$uuid, data: (array)$object);
	}//end saveObject()

	/**
	 * Delete an object, with OpenRegister's parameter names.
	 *
	 * @param mixed $uuid          The uuid.
	 * @param mixed $register      The register.
	 * @param mixed $schema        The schema slug.
	 * @param bool  $_rbac         Whether RBAC applies.
	 * @param bool  $_multitenancy Whether multitenancy applies.
	 *
	 * @return bool
	 */
	public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool {
		$uuid = $deletion->uuid;
		$register = $deletion->target->register;
		$schema = $deletion->target->schema;
		$this->deletes[] = ['uuid' => (string)$uuid, 'schema' => $schema, '_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
		if ($this->onDelete !== null) {
			($this->onDelete)((string)$uuid);
		}

		// As OpenRegister: a named schema scopes the delete to that table.
		$tables = array_keys($this->rows);
		if ($schema !== null) {
			$tables = [(string)$schema];
		}

		foreach ($tables as $slug) {
			unset($this->rows[$slug][(string)$uuid]);
		}

		return true;
	}//end deleteObject()

	/**
	 * Build an ObjectEntity whose magic accessors are real methods.
	 *
	 * ObjectEntity's getUuid/getRegister/getSchema are `__call` accessors, which
	 * PHPUnit cannot configure; a subclass declaring them is what the other
	 * listener tests in this suite use too.
	 *
	 * @param string $uuid The uuid.
	 * @param array<string,mixed> $data The object data.
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 *
	 * @return ObjectEntity The entity.
	 */
	public static function entity(string $uuid, array $data, string $register = '', string $schema = ''): ObjectEntity {
		return new class($uuid, $data, $register, $schema) extends ObjectEntity {
			// phpcs:disable
			public function __construct(
				private string $u,
				private array $d,
				private string $reg,
				private string $sch,
			) {
			}
			public function getObject(): array {
				return $this->d;
			}
			public function getUuid(): ?string {
				return $this->u;
			}
			public function getRegister(): ?string {
				return $this->reg;
			}
			public function getSchema(): ?string {
				return $this->sch;
			}
			// phpcs:enable
		};
	}//end entity()

	/**
	 * Whether a row satisfies every filter.
	 *
	 * @param array<string,mixed> $data The row.
	 * @param array<string,mixed> $filters The filters.
	 *
	 * @return bool
	 */
	private function matches(array $data, array $filters): bool {
		foreach ($filters as $key => $expected) {
			$actual = ($data[$key] ?? null);
			if (is_array($expected) === true) {
				if (in_array($actual, $expected, true) === false) {
					return false;
				}

				continue;
			}

			if ($actual !== $expected) {
				return false;
			}
		}

		return true;
	}//end matches()
}//end class
