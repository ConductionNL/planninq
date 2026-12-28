<?php

/**
 * Planninq SystemObjectReader
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads one planninq object as the system: RBAC and multitenancy off, no
 * rendering and no audit row. The object only counts when it belongs to the
 * schema asked for, so an identifier of another schema never resolves. Shared
 * by the membership service and the code-link service, which both read
 * objects without depending on what the acting user may see.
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
 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Planninq\Listener\TaskScopeResolver;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Finds one planninq object of a schema as the system.
 *
 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
 */
final class SystemObjectReader {

	/**
	 * The planninq register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's ObjectService and the schema resolver.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One planninq object of this schema, or null when it does not resolve.
	 *
	 * Any failure (OpenRegister missing, the object gone, a read error) answers
	 * null and is logged at debug level.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The identifier.
	 *
	 * @return object|null The entity.
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function find(string $schema, string $id): ?object {
		if ($id === '') {
			return null;
		}

		return $this->lookup(schema: $schema, id: $id);
	}//end find()

	/**
	 * The object as the system reads it, or null when it is absent, of another schema or unreadable.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The identifier.
	 *
	 * @return object|null
	 */
	private function lookup(string $schema, string $id): ?object {
		try {
			$objects = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$entity  = $objects->find(id: $id, options: self::readOptions(schema: $schema), _rbac: false, _multitenancy: false);
			if ($entity === null || $this->scopeResolver()->isObjectOfSchema(entity: $entity, schema: $schema) === false) {
				return null;
			}

			return $entity;
		} catch (\Throwable $e) {
			$this->logUnreadable(context: ['schema' => $schema, 'object' => $id], error: $e);
			return null;
		}
	}//end lookup()

	/**
	 * Log, at debug level, an object the system could not read.
	 *
	 * @param array<string,string> $context The schema and the identifier.
	 * @param \Throwable           $error   What went wrong.
	 *
	 * @return void
	 */
	private function logUnreadable(array $context, \Throwable $error): void {
		$this->logger->debug(
			'Planninq: could not read a planninq object as the system',
			($context + ['exception' => $error->getMessage()])
		);
	}//end logUnreadable()

	/**
	 * The read options for one planninq schema: no rendering, no audit.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectFindOptions
	 */
	private static function readOptions(string $schema): ObjectFindOptions {
		return new ObjectFindOptions(register: self::REGISTER, schema: $schema, render: false, audit: false);
	}//end readOptions()

	/**
	 * One planninq object of this schema as its own uuid and its data, or null.
	 *
	 * The id is the object's own uuid, whatever identifier found it.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The identifier.
	 *
	 * @return array{id:string,data:array<string,mixed>}|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function row(string $schema, string $id): ?array {
		$entity = $this->find(schema: $schema, id: $id);
		if ($entity === null) {
			return null;
		}

		$rows = new ObjectRows();
		$uuid = $rows->rowId(row: $entity);
		if ($uuid === '') {
			return null;
		}

		return ['id' => $uuid, 'data' => $rows->data(row: $entity)];
	}//end row()

	/**
	 * The resolver telling which schema a found object belongs to.
	 *
	 * @return TaskScopeResolver
	 */
	private function scopeResolver(): TaskScopeResolver {
		return $this->container->get(TaskScopeResolver::class);
	}//end scopeResolver()
}//end class
