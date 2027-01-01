<?php

/**
 * Planninq ProjectExportService
 *
 * Gathers everything one project holds, read as the requester: the project,
 * the objects of every project-scoped schema, the files on its tasks and
 * phases and the comments on its tasks. Each schema is first put to
 * OpenRegister's export gate with the profile `planninq-project-export`; a
 * refusal of the project or task schema stops the export, a refusal of any
 * other schema leaves that schema out and names it in the manifest.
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
 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Planninq\Exception\ProjectExportException;
use OCP\App\IAppManager;
use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\Files\File;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Reads one project's objects, files and comments for its export.
 *
 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-1.1
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It reads OpenRegister objects, files, schemas and Nextcloud comments.
 */
class ProjectExportService {

	/**
	 * The export profile name put to OpenRegister's export gate and audit trail.
	 */
	public const PROFILE = 'planninq-project-export';

	/**
	 * The register holding planninq's schemas.
	 */
	public const REGISTER = 'planninq';

	/**
	 * Schemas whose objects carry a `project` relation.
	 *
	 * @var array<int,string>
	 */
	public const PROJECT_SCHEMAS = [
		'task',
		'projectPhase',
		'column',
		'plannedTimeEntry',
		'projectLogEntry',
		'risk',
		'projectStatusReport',
		'financeLine',
		'projectRelease',
		'iteration',
		'boardFilter',
		'forgeLink',
	];

	/**
	 * Schemas whose objects name their projects in a `projects` list.
	 *
	 * @var array<int,string>
	 */
	public const LIST_SCHEMAS = ['boardView', 'taskReport'];

	/**
	 * The dependency schema: rows count when either task is in the project.
	 */
	public const DEPENDENCY_SCHEMA = 'dependency';

	/**
	 * Schemas whose refusal stops the whole export.
	 *
	 * @var array<int,string>
	 */
	public const REQUIRED_SCHEMAS = ['project', 'task'];

	/**
	 * The page size used when reading a schema.
	 */
	public const PAGE_SIZE = 500;

	/**
	 * The columns of `tasks.csv`.
	 *
	 * @var array<int,string>
	 */
	public const CSV_HEADER = ['key', 'title', 'status', 'column', 'assignee', 'start', 'due', 'labels'];

	/**
	 * Schema entities by slug, resolved once per export.
	 *
	 * @var array<string,object>|null
	 */
	private ?array $schemas = null;

	/**
	 * The gate's answer per schema slug in this export.
	 *
	 * @var array<string,bool>
	 */
	private array $answers = [];

	/**
	 * The planninq register's id, once resolved.
	 *
	 * @var integer|null
	 */
	private ?int $registerId = null;

	/**
	 * The project being exported, as OpenRegister returned it: the object the
	 * export gate evaluates row grants against.
	 *
	 * @var object|null
	 */
	private ?object $subject = null;

	/**
	 * Constructor
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's services by name, and the app, comments and user managers.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-1.1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One collaborator, from the container.
	 *
	 * @param class-string<T> $class The collaborator's class or interface.
	 *
	 * @return T
	 *
	 * @template T of object
	 */
	private function get(string $class): object {
		return $this->container->get($class);
	}//end get()

	/**
	 * Everything the export of one project holds, read as the current user.
	 *
	 * @param string $projectId The project uuid.
	 *
	 * @return array{
	 *     project: array<string,mixed>,
	 *     title: string,
	 *     key: string,
	 *     registerId: int|null,
	 *     schemas: array<string,list<array<string,mixed>>>,
	 *     csv: list<list<string>>,
	 *     comments: array<string,list<array<string,mixed>>>,
	 *     files: list<array{path:string,file:File}>,
	 *     skipped: list<array{item:string,reason:string}>
	 * }
	 *
	 * @throws ProjectExportException When OpenRegister is missing, the project does not resolve, or the project or task schema is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-1.1
	 */
	public function collect(string $projectId): array {
		$this->begin();
		$project = $this->readProject(projectId: $projectId);
		$title   = (string)($project['data']['title'] ?? '');
		foreach (self::REQUIRED_SCHEMAS as $required) {
			$this->assertAllowed(schema: $required, projectTitle: $title);
		}

		return [
			'project'    => $project['stored'],
			'title'      => $title,
			'key'        => (string)($project['data']['key'] ?? ''),
			'registerId' => $this->registerId,
			...$this->readContent(projectId: $projectId),
		];
	}//end collect()

	/**
	 * The project's schemas, task CSV, comments and files, with what was left out.
	 *
	 * @param string $projectId The project uuid.
	 *
	 * @return array<string,mixed> The schemas, csv, comments, files and skipped entries of the export.
	 */
	private function readContent(string $projectId): array {
		$skipped = [];
		[$rows, $schemas] = $this->projectSchemas(projectId: $projectId, skipped: $skipped);
		$taskIds = array_keys($rows['task']);
		$schemas = array_merge($schemas, $this->dependencySchema(taskIds: $taskIds, skipped: $skipped));
		$files   = $this->files(rows: $rows, skipped: $skipped);

		return [
			'schemas'  => $schemas,
			'csv'      => $this->tasksCsv(tasks: $rows['task'], columns: ($rows['column'] ?? [])),
			'comments' => $this->taskComments(taskIds: $taskIds),
			'files'    => $files,
			'skipped'  => $skipped,
		];
	}//end readContent()

	/**
	 * Refuse without OpenRegister, and forget what an earlier export of this request read.
	 *
	 * The required schemas are put to the export gate once the project is
	 * read, because the gate evaluates planninq's row grants ("managers
	 * contains me") against the project it names.
	 *
	 * @return void
	 *
	 * @throws ProjectExportException When OpenRegister is missing.
	 */
	private function begin(): void {
		if ($this->get(class: IAppManager::class)->isInstalled('openregister') === false) {
			throw new ProjectExportException(reason: ProjectExportException::UNAVAILABLE, message: 'OpenRegister is not installed.');
		}

		$this->schemas    = null;
		$this->registerId = null;
		$this->answers    = [];
		$this->subject    = null;
	}//end begin()

	/**
	 * The project's rows per schema the user may export, and their stored values.
	 *
	 * @param string                                     $projectId The project uuid.
	 * @param array<int, array{item: string, reason: string}> $skipped   Receives the schemas left out.
	 *
	 * @return array{0: array<string, array<string, object>>, 1: array<string, array<int, array<string, mixed>>>}
	 *     The rows and the stored values, per schema.
	 */
	private function projectSchemas(string $projectId, array &$skipped): array {
		$schemas = [];
		$rows    = [];
		foreach (array_merge(self::PROJECT_SCHEMAS, self::LIST_SCHEMAS) as $schema) {
			if ($this->allowed(schema: $schema) === false) {
				$skipped[] = ['item' => $schema . '.json', 'reason' => 'no export permission'];
				continue;
			}

			$rows[$schema]    = $this->projectRows(schema: $schema, projectId: $projectId);
			$schemas[$schema] = $this->storedValues(rows: $rows[$schema]);
		}

		return [$rows, $schemas];
	}//end projectSchemas()

	/**
	 * The task dependencies' stored values, or nothing when the user may not export them.
	 *
	 * @param array<int, string>                              $taskIds The project's tasks.
	 * @param array<int, array{item: string, reason: string}> $skipped Receives the schema when left out.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The dependency schema's values, or [].
	 */
	private function dependencySchema(array $taskIds, array &$skipped): array {
		if ($this->allowed(schema: self::DEPENDENCY_SCHEMA) === false) {
			$skipped[] = ['item' => self::DEPENDENCY_SCHEMA . '.json', 'reason' => 'no export permission'];
			return [];
		}

		return [self::DEPENDENCY_SCHEMA => $this->storedValues(rows: $this->dependencyRows(taskIds: $taskIds))];
	}//end dependencySchema()

	/**
	 * Throw when the gate refuses a schema the export cannot do without.
	 *
	 * @param string $schema       The schema slug.
	 * @param string $projectTitle The project's title, so the refusal can name it.
	 *
	 * @return void
	 *
	 * @throws ProjectExportException When refused.
	 */
	private function assertAllowed(string $schema, string $projectTitle): void {
		if ($this->allowed(schema: $schema) === false) {
			throw new ProjectExportException(
				reason: ProjectExportException::REFUSED,
				message: 'The export permission is missing on the ' . $schema . ' schema.',
				projectTitle: $projectTitle
			);
		}
	}//end assertAllowed()

	/**
	 * Whether OpenRegister's export gate lets the current user export a schema.
	 *
	 * The gate records its own refusal on the audit trail, so a refusal is
	 * not recorded here again; each schema is put to it once per export.
	 * The project is named, so the gate evaluates planninq's row grants
	 * (members, managers, viewers of the project) against it rather than
	 * refusing a grant it cannot decide without a row (coordinator decision
	 * 7 Dec 2026: no broad export grant on planninq's schemas).
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return bool
	 */
	private function allowed(string $schema): bool {
		if (array_key_exists($schema, $this->answers) === false) {
			$gate = $this->container->get('OCA\\OpenRegister\\Service\\Export\\ExportGate');
			$ask  = [
				'schema'     => ($this->schemaEntities()[$schema] ?? null),
				'profile'    => self::PROFILE,
				'registerId' => $this->registerId,
			];
			if ($this->subject !== null && self::gateNamesObjects(gate: $gate) === true) {
				$ask['object'] = $this->subject;
			}

			$this->answers[$schema] = $gate->refusalFor(...$ask) === null;
		}

		return $this->answers[$schema];
	}//end allowed()

	/**
	 * Whether this OpenRegister's export gate takes the object an export is about.
	 *
	 * An OpenRegister from before REQ-EXP-002 has no `object` parameter, and
	 * a named argument it does not declare would be a fatal error.
	 *
	 * @param object $gate The export gate.
	 *
	 * @return bool
	 */
	private static function gateNamesObjects(object $gate): bool {
		foreach ((new ReflectionMethod($gate, 'refusalFor'))->getParameters() as $parameter) {
			if ($parameter->getName() === 'object') {
				return true;
			}
		}

		return false;
	}//end gateNamesObjects()

	/**
	 * The planninq schemas by slug, read from the register once.
	 *
	 * @return array<string,object>
	 */
	private function schemaEntities(): array {
		if ($this->schemas !== null) {
			return $this->schemas;
		}

		$this->schemas = [];
		try {
			$register         = $this->container->get('OCA\\OpenRegister\\Db\\RegisterMapper')->find(self::REGISTER);
			$this->registerId = (int)$register->getId();
			$mapper           = $this->container->get('OCA\\OpenRegister\\Db\\SchemaMapper');
			foreach ((array)($register->getSchemas() ?? []) as $schemaId) {
				$schema = $mapper->find((int)$schemaId);
				$this->schemas[(string)$schema->getSlug()] = $schema;
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: could not read the planninq schemas for an export', ['exception' => $e->getMessage()]);
		}

		return $this->schemas;
	}//end schemaEntities()

	/**
	 * The project, read as the current user.
	 *
	 * @param string $projectId The project uuid.
	 *
	 * @return array{data:array<string,mixed>,stored:array<string,mixed>}
	 *
	 * @throws ProjectExportException When the project does not resolve.
	 */
	private function readProject(string $projectId): array {
		try {
			$entity = $this->objectService()->find(id: $projectId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'project'));
		} catch (\Throwable $e) {
			$entity = null;
		}

		if (is_object($entity) === false) {
			throw new ProjectExportException(reason: ProjectExportException::NOT_FOUND, message: 'Project not found: ' . $projectId);
		}

		$this->subject = $entity;

		return ['data' => (array)$entity->getObject(), 'stored' => $this->stored(entity: $entity)];
	}//end readProject()

	/**
	 * The objects of one schema that belong to the project, by uuid.
	 *
	 * @param string $schema    The schema slug.
	 * @param string $projectId The project uuid.
	 *
	 * @return array<string,object>
	 */
	private function projectRows(string $schema, string $projectId): array {
		if (in_array($schema, self::LIST_SCHEMAS, true) === false) {
			return $this->search(schema: $schema, filters: ['project' => $projectId]);
		}

		return array_filter(
			$this->search(schema: $schema, filters: []),
			static fn (object $entity): bool => in_array($projectId, (array)($entity->getObject()['projects'] ?? []), true)
		);
	}//end projectRows()

	/**
	 * The dependencies whose blocker or blocked task is one of the project's tasks.
	 *
	 * @param array<int,string> $taskIds The project's task uuids.
	 *
	 * @return array<string,object>
	 */
	private function dependencyRows(array $taskIds): array {
		if ($taskIds === []) {
			return [];
		}

		return array_filter(
			$this->search(schema: self::DEPENDENCY_SCHEMA, filters: []),
			static function (object $entity) use ($taskIds): bool {
				$data = (array)$entity->getObject();
				return in_array((string)($data['blocker'] ?? ''), $taskIds, true) === true
					|| in_array((string)($data['blocked'] ?? ''), $taskIds, true) === true;
			}
		);
	}//end dependencyRows()

	/**
	 * Every object of a schema matching the filters, read page by page as the current user.
	 *
	 * @param string              $schema  The schema slug.
	 * @param array<string,mixed> $filters OpenRegister search filters.
	 *
	 * @return array<string,object> Entities by uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	private function search(string $schema, array $filters): array {
		$found  = [];
		$offset = 0;
		do {
			$page = $this->objectService()->searchObjectsBySlug(
				target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
				filters: array_merge($filters, ['_limit' => self::PAGE_SIZE, '_offset' => $offset])
			);
			if (is_array($page) === true && array_key_exists('results', $page) === true) {
				$page = (array)$page['results'];
			}

			$page = array_values(array_filter((array)$page, 'is_object'));
			foreach ($page as $entity) {
				$found[(string)$entity->getUuid()] = $entity;
			}

			$offset   += self::PAGE_SIZE;
			$pageCount = count($page);
		} while ($pageCount === self::PAGE_SIZE);

		return $found;
	}//end search()

	/**
	 * The stored values of each entity, in uuid order as read.
	 *
	 * @param array<string,object> $rows Entities by uuid.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function storedValues(array $rows): array {
		return array_values(array_map(fn (object $entity): array => $this->stored(entity: $entity), $rows));
	}//end storedValues()

	/**
	 * One entity's stored values with its `@self` metadata, as OpenRegister serialises it.
	 *
	 * @param object $entity The entity.
	 *
	 * @return array<string,mixed>
	 */
	private function stored(object $entity): array {
		if ($entity instanceof \JsonSerializable) {
			$value = $entity->jsonSerialize();
			if (is_array($value) === true) {
				return $value;
			}
		}

		return (array)$entity->getObject();
	}//end stored()

	/**
	 * The rows of `tasks.csv`, header first, with rendered values.
	 *
	 * @param array<string,object> $tasks   The project's tasks by uuid.
	 * @param array<string,object> $columns The project's columns by uuid.
	 *
	 * @return list<list<string>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-1.2
	 */
	private function tasksCsv(array $tasks, array $columns): array {
		$csv = [self::CSV_HEADER];
		foreach ($tasks as $task) {
			$csv[] = $this->taskRow(task: $task, columns: $columns);
		}

		return $csv;
	}//end tasksCsv()

	/**
	 * One task as a CSV row, with its column's title and its assignee's display name.
	 *
	 * @param object                $task    The task object.
	 * @param array<string, object> $columns The project's columns by uuid.
	 *
	 * @return list<string>
	 */
	private function taskRow(object $task, array $columns): array {
		$data = (array)$task->getObject();

		return [
			(string)($data['key'] ?? ''),
			(string)($data['title'] ?? ''),
			(string)($data['status'] ?? ''),
			self::columnTitle(columns: $columns, id: (string)($data['column'] ?? '')),
			$this->displayName(uid: (string)($data['assignedTo'] ?? '')),
			(string)($data['startDate'] ?? ''),
			(string)($data['dueDate'] ?? ''),
			implode(', ', array_map('strval', array_filter((array)($data['labels'] ?? []), 'is_scalar'))),
		];
	}//end taskRow()

	/**
	 * The title of a column by its uuid; '' when the task has no known column.
	 *
	 * @param array<string, object> $columns The project's columns by uuid.
	 * @param string                $id      The column's uuid.
	 *
	 * @return string
	 */
	private static function columnTitle(array $columns, string $id): string {
		if (isset($columns[$id]) === false) {
			return '';
		}

		return (string)($columns[$id]->getObject()['title'] ?? '');
	}//end columnTitle()

	/**
	 * A user's display name, or the uid when the account is gone.
	 *
	 * @param string $uid The user id.
	 *
	 * @return string
	 */
	private function displayName(string $uid): string {
		if ($uid === '') {
			return '';
		}

		return ($this->get(class: IUserManager::class)->getDisplayName($uid) ?? $uid);
	}//end displayName()

	/**
	 * The comments on each task, by task uuid.
	 *
	 * @param array<int,string> $taskIds The task uuids.
	 *
	 * @return array<string,list<array<string,mixed>>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-1.2
	 */
	private function taskComments(array $taskIds): array {
		$comments = [];
		foreach ($taskIds as $taskId) {
			$rows = array_map(
				fn (IComment $comment): array => [
					'id'          => $comment->getId(),
					'actorId'     => $comment->getActorId(),
					'displayName' => $this->displayName(uid: $comment->getActorId()),
					'time'        => $comment->getCreationDateTime()->format(\DateTimeInterface::ATOM),
					'message'     => $comment->getMessage(),
				],
				$this->get(class: ICommentsManager::class)->getForObject('openregister', $taskId)
			);
			if ($rows !== []) {
				$comments[$taskId] = array_values($rows);
			}
		}

		return $comments;
	}//end taskComments()

	/**
	 * The files on the project's tasks and phases, with their path in the zip.
	 *
	 * A file the requester cannot read is left out and named in `$skipped`.
	 *
	 * @param array<string,array<string,object>>         $rows    Entities by schema and uuid.
	 * @param list<array{item:string,reason:string}> $skipped The skipped items, appended to.
	 *
	 * @return list<array{path:string,file:File}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-1.2
	 */
	private function files(array $rows, array &$skipped): array {
		$sources = [];
		foreach (($rows['task'] ?? []) as $task) {
			$sources[] = ['entity' => $task, 'folder' => 'attachments/' . $this->segment(name: (string)($task->getObject()['key'] ?? $task->getUuid()))];
		}

		foreach (($rows['projectPhase'] ?? []) as $phase) {
			$title     = (string)($phase->getObject()['title'] ?? $phase->getUuid());
			$sources[] = ['entity' => $phase, 'folder' => 'phase-documents/' . $this->segment(name: $title)];
		}

		$files = [];
		foreach ($sources as $source) {
			foreach ($this->filesOf(entity: $source['entity']) as $file) {
				$path = $source['folder'] . '/' . $this->segment(name: $file->getName());
				if ($file->isReadable() === false) {
					$skipped[] = ['item' => $path, 'reason' => 'no read access'];
					continue;
				}

				$files[] = ['path' => $path, 'file' => $file];
			}
		}

		return $files;
	}//end files()

	/**
	 * The files on one object; none when its folder cannot be read.
	 *
	 * @param object $entity The object.
	 *
	 * @return list<File>
	 */
	private function filesOf(object $entity): array {
		try {
			$nodes = $this->container->get('OCA\\OpenRegister\\Service\\FileService')->getFiles($entity);
		} catch (\Throwable $e) {
			$this->logger->info('Planninq: the files of an object were not exported', ['object' => $entity->getUuid(), 'exception' => $e->getMessage()]);
			return [];
		}

		return array_values(array_filter((array)$nodes, static fn ($node): bool => $node instanceof File));
	}//end filesOf()

	/**
	 * A name that is safe as one path segment in the zip.
	 *
	 * @param string $name The name.
	 *
	 * @return string
	 */
	private function segment(string $name): string {
		$name = trim(str_replace(['/', '\\', "\0"], '-', $name));
		if ($name === '' || $name === '.' || $name === '..') {
			return '_';
		}

		return $name;
	}//end segment()

	/**
	 * OpenRegister's ObjectService.
	 *
	 * @return object
	 */
	private function objectService(): object {
		return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
	}//end objectService()
}//end class
