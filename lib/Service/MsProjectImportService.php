<?php

/**
 * Planninq Microsoft Project import service
 *
 * Previews and imports a plan saved from Microsoft Project into one project.
 * Both calls are stateless: the preview parses, maps and compares with what an
 * earlier import created, and writes nothing; the import takes the same file
 * again and writes phases, tasks, sub-tasks and links in that order. Objects
 * are matched on their Microsoft Project task UID (stored in `metadata`), so a
 * newer plan updates what an earlier import created and a failed import can be
 * run again without duplicates. Objects whose UID left the plan are listed,
 * never deleted.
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
 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Planninq\Exception\MsProjectImportException;
use Psr\Log\LoggerInterface;

/**
 * Previews and writes a Microsoft Project plan.
 *
 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.1
 */
class MsProjectImportService {

	/**
	 * The planninq register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * How many tasks the preview lists.
	 *
	 * @var int
	 */
	private const SAMPLE_SIZE = 50;

	/**
	 * Largest plan file accepted, in bytes; the parser's own cap, so callers need not know the parser.
	 *
	 * @var int
	 */
	public const MAX_BYTES = MsProjectPlanParser::MAX_BYTES;

	/**
	 * Constructor.
	 *
	 * @param MsProjectPlanParser  $parser       Reads the XML.
	 * @param MsProjectPlanMapper  $mapper       Maps the plan onto planninq's model.
	 * @param DependencyRepository $repository   Resolves OpenRegister's ObjectService.
	 * @param DependencyService    $dependencies Checks and writes the links.
	 * @param LoggerInterface      $logger       The logger.
	 * @param WorkItemKeyService|null $keys      Reserves the new tasks' keys in one counter write.
	 */
	public function __construct(
		private MsProjectPlanParser $parser,
		private MsProjectPlanMapper $mapper,
		private DependencyRepository $repository,
		private DependencyService $dependencies,
		private LoggerInterface $logger,
		private ?WorkItemKeyService $keys = null,
	) {
	}//end __construct()

	/**
	 * What importing this file into the project would do; writes nothing.
	 *
	 * @param string                         $projectId The project UUID.
	 * @param array{content:string,name:string} $file      The uploaded file: its content and name.
	 *
	 * @return array{counts:array<string,int>,losses:array<string,int>,sample:list<array<string,mixed>>,updates:int,missing:list<string>}
	 *
	 * @throws MsProjectImportException When the file is refused.
	 *
	 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.1
	 */
	public function preview(string $projectId, array $file): array {
		$mapped   = $this->mapper->map(plan: $this->parser->parse(content: $file['content'], fileName: $file['name']));
		$existing = $this->existing(objectService: $this->repository->objectService(), projectId: $projectId);
		$uids     = $this->uidsOf(mapped: $mapped);

		$sample = [];
		foreach (array_slice(array_merge($mapped['tasks'], $mapped['subtasks']), 0, self::SAMPLE_SIZE) as $task) {
			$sample[] = [
				'title'     => $task['data']['title'],
				'kind'      => $this->kind(task: $task),
				'startDate' => ($task['data']['startDate'] ?? null),
				'dueDate'   => ($task['data']['dueDate'] ?? null),
			];
		}

		return [
			'counts'  => $mapped['counts'],
			'losses'  => $mapped['losses'],
			'sample'  => $sample,
			'updates' => count(array_intersect_key($existing['projectPhase'] + $existing['task'], $uids)),
			'missing' => $this->missing(existing: $existing, uids: $uids),
		];
	}//end preview()

	/**
	 * Import this file into the project.
	 *
	 * @param string                         $projectId The project UUID.
	 * @param array{content:string,name:string} $file      The uploaded file: its content and name.
	 *
	 * @return array<string,mixed> Counts created and updated, the missing titles, refused links and losses; `error` when the import stopped part-way.
	 *
	 * @throws MsProjectImportException When the file is refused.
	 *
	 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.2
	 */
	public function import(string $projectId, array $file): array {
		$mapped        = $this->mapper->map(plan: $this->parser->parse(content: $file['content'], fileName: $file['name']));
		$objectService = $this->repository->objectService();
		$existing      = $this->existing(objectService: $objectService, projectId: $projectId);
		$result        = $this->emptyResult(mapped: $mapped, existing: $existing);

		try {
			$scope = ['objectService' => $objectService, 'mapped' => $mapped, 'project' => $projectId, 'existing' => $existing];
			$ids   = $this->writeReservingKeys(scope: $scope, result: $result);
			$this->linkAll(import: ['projectId' => $projectId, 'links' => $this->linksOf(mapped: $mapped, ids: $ids)], result: $result);
		} catch (\Throwable $e) {
			$this->logger->error('Planninq: Microsoft Project import stopped part-way', ['project' => $projectId, 'exception' => $e->getMessage()]);
			$result['error'] = $e->getMessage();
		}//end try

		return $result;
	}//end import()

	/**
	 * Write the mapped objects with the keys of the tasks the import creates reserved in one go.
	 *
	 * @param array<string,mixed> $scope  The `objectService`, the `mapped` plan, the `project` UUID and the `existing` objects by schema and uid.
	 * @param array<string,mixed> $result The report, counted into as the objects are written.
	 *
	 * @return array<string,string> The stored id of each object by Project UID.
	 *
	 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.2
	 */
	private function writeReservingKeys(array $scope, array &$result): array {
		$write = function () use ($scope, &$result): array {
			return $this->writeObjects(scope: $scope, result: $result);
		};
		if ($this->keys === null) {
			return $write();
		}

		return $this->keys->withKeysReserved(reservation: ['project' => $scope['project'], 'count' => self::newTaskCount(scope: $scope)], work: $write);
	}//end writeReservingKeys()

	/**
	 * How many tasks and subtasks of the plan no earlier import created.
	 *
	 * @param array<string,mixed> $scope The `mapped` plan and the `existing` objects by schema and uid.
	 *
	 * @return int
	 */
	private static function newTaskCount(array $scope): int {
		$count = 0;
		foreach (array_merge($scope['mapped']['tasks'], $scope['mapped']['subtasks']) as $object) {
			if (isset($scope['existing']['task'][$object['uid']]) === false) {
				$count++;
			}
		}

		return $count;
	}//end newTaskCount()

	/**
	 * Write the mapped objects in order, counting each as created or updated.
	 *
	 * @param array<string,mixed> $scope  The `objectService`, the `mapped` plan, the `project` UUID and the `existing` objects by schema and uid.
	 * @param array<string,mixed> $result The report, counted into as the objects are written.
	 *
	 * @return array<string,string> The stored id of each object by Project UID.
	 */
	private function writeObjects(array $scope, array &$result): array {
		$ids = [];
		foreach ($this->objectsInOrder(mapped: $scope['mapped']) as [$kind, $schema, $object]) {
			$data = $this->withReferences(data: ($object['data'] + ['project' => $scope['project']]), object: $object, ids: $ids);

			$match = ($scope['existing'][$schema][$object['uid']] ?? null);
			$ids[$object['uid']] = $this->write(objectService: $scope['objectService'], schema: $schema, data: $data, match: $match);
			$result[$this->outcomeOf(match: $match)][$kind]++;
		}

		return $ids;
	}//end writeObjects()

	/**
	 * Create the dependency links and count the created and the refused ones into the report.
	 *
	 * @param array<string,mixed> $import The `projectId` (project UUID) and the `links` to create.
	 * @param array<string,mixed> $result The report.
	 *
	 * @return void
	 */
	private function linkAll(array $import, array &$result): void {
		$linked = $this->dependencies->createImported(projectId: $import['projectId'], links: $import['links']);
		$result['created']['links'] = $linked['created'];
		$result['refusedLinks']     = $linked['refused'];
	}//end linkAll()

	/**
	 * The report of an import that has written nothing yet.
	 *
	 * @param array<string,mixed> $mapped   The mapped plan.
	 * @param array<string,mixed> $existing The project's objects by schema and uid.
	 *
	 * @return array<string,mixed>
	 */
	private function emptyResult(array $mapped, array $existing): array {
		return [
			'created'      => ['phases' => 0, 'tasks' => 0, 'subtasks' => 0, 'links' => 0],
			'updated'      => ['phases' => 0, 'tasks' => 0, 'subtasks' => 0],
			'missing'      => $this->missing(existing: $existing, uids: $this->uidsOf(mapped: $mapped)),
			'refusedLinks' => 0,
			'losses'       => $mapped['losses'],
		];
	}//end emptyResult()

	/**
	 * The mapped objects in write order: phases, then tasks, then subtasks, each with its kind and schema.
	 *
	 * @param array<string,mixed> $mapped The mapped plan.
	 *
	 * @return array<int,array{0:'phases'|'tasks'|'subtasks',1:string,2:array<string,mixed>}>
	 */
	private function objectsInOrder(array $mapped): array {
		$objects = [];
		foreach (['phases' => 'projectPhase', 'tasks' => 'task', 'subtasks' => 'task'] as $kind => $schema) {
			foreach ($mapped[$kind] as $object) {
				$objects[] = [$kind, $schema, $object];
			}
		}

		return $objects;
	}//end objectsInOrder()

	/**
	 * Which result counter a written object adds to: updated when it matched a stored one, created otherwise.
	 *
	 * @param array{id:string,data:array<string,mixed>}|null $match The stored object it matched, or null.
	 *
	 * @return 'created'|'updated'
	 */
	private function outcomeOf(?array $match): string {
		if ($match === null) {
			return 'created';
		}

		return 'updated';
	}//end outcomeOf()

	/**
	 * The plan's links as dependency edges between the written objects.
	 *
	 * @param array<string,mixed> $mapped The mapped plan.
	 * @param array<string,string> $ids   The written object id per plan uid.
	 *
	 * @return array<int,array{blocker:string,blocked:string,type:string}>
	 */
	private function linksOf(array $mapped, array $ids): array {
		$links = [];
		foreach ($mapped['links'] as $link) {
			$links[] = ['blocker' => $ids[$link['blockerUid']], 'blocked' => $ids[$link['blockedUid']], 'type' => $link['type']];
		}

		return $links;
	}//end linksOf()

	/**
	 * Set the phase and parent references from the UIDs already written.
	 *
	 * @param array<string,mixed>  $data   The payload.
	 * @param array<string,mixed>  $object The mapped object.
	 * @param array<string,string> $ids    Written UUIDs by Project UID.
	 *
	 * @return array<string,mixed>
	 */
	private function withReferences(array $data, array $object, array $ids): array {
		$phase = ($object['phaseUid'] ?? null);
		if ($phase !== null && isset($ids[$phase]) === true) {
			$data['phase'] = $ids[$phase];
		}

		$parent = ($object['parentUid'] ?? null);
		if ($parent !== null && isset($ids[$parent]) === true) {
			$data['parent'] = $ids[$parent];
		}

		return $data;
	}//end withReferences()

	/**
	 * Create an object, or update the one an earlier import made.
	 *
	 * An update changes only what the plan owns; status, column, assignee and
	 * everything else a member set in planninq stays. An object that already
	 * carries everything the plan says is left as it is: importing the same
	 * plan again writes nothing.
	 *
	 * @param object                                         $objectService OpenRegister's ObjectService.
	 * @param string                                         $schema        The schema slug.
	 * @param array<string,mixed>                            $data          The mapped payload.
	 * @param array{id:string,data:array<string,mixed>}|null $match         The earlier object.
	 *
	 * @return string The object's UUID.
	 */
	private function write(object $objectService, string $schema, array $data, ?array $match): string {
		$uuid = null;
		if ($match !== null) {
			$uuid = $match['id'];
			$data = self::updateOf(data: $data, match: $match);
			if ($data === null) {
				return $uuid;
			}
		}

		$saved = $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: $schema), uuid: $uuid)
		);

		return $this->idOf(row: $saved, fallback: (string)$uuid);
	}//end write()

	/**
	 * The stored object with what the plan owns written over it, or null when it already holds all of that.
	 *
	 * The plan's status is left out: a member moves a task on in planninq.
	 *
	 * @param array<string,mixed>                       $data  The mapped payload.
	 * @param array{id:string,data:array<string,mixed>} $match The earlier object.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function updateOf(array $data, array $match): ?array {
		$stored = $match['data'];
		unset($data['status'], $stored['@self'], $stored['id']);
		$merged = array_merge($stored, $data);
		if (self::sameData(left: $merged, right: $stored) === true) {
			return null;
		}

		return $merged;
	}//end updateOf()

	/**
	 * Whether two object payloads hold the same values, whatever the key order.
	 *
	 * @param array<string,mixed> $left  One payload.
	 * @param array<string,mixed> $right The other.
	 *
	 * @return bool
	 */
	private static function sameData(array $left, array $right): bool {
		$sorted = static function (array $data) use (&$sorted): array {
			ksort($data);
			foreach ($data as $field => $value) {
				if (is_array($value) === true && array_is_list($value) === false) {
					$data[$field] = $sorted($value);
				}
			}

			return $data;
		};

		return $sorted($left) === $sorted($right);
	}//end sameData()

	/**
	 * The project's phases and tasks an earlier import created, by Project UID.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $projectId     The project UUID.
	 *
	 * @return array{projectPhase:array<string,array{id:string,data:array<string,mixed>}>,task:array<string,array{id:string,data:array<string,mixed>}>}
	 */
	private function existing(object $objectService, string $projectId): array {
		$existing = ['projectPhase' => [], 'task' => []];
		foreach (array_keys($existing) as $schema) {
			$rows = $objectService->searchObjectsBySlug(
				target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
				filters: ['project' => $projectId]
			);
			foreach ($this->listOf(rows: $rows) as $row) {
				$data = $this->dataOf(row: $row);
				$uid  = (string)($data['metadata']['msProjectUid'] ?? '');
				if ($uid !== '') {
					$existing[$schema][$uid] = ['id' => $this->idOf(row: $row, fallback: ''), 'data' => $data];
				}
			}
		}

		return $existing;
	}//end existing()

	/**
	 * The rows of a search answer, whether it is a plain list or wrapped in `results`.
	 *
	 * @param mixed $rows The search answer.
	 *
	 * @return array<int|string,mixed>
	 */
	private function listOf(mixed $rows): array {
		if (is_array($rows) === true && array_key_exists('results', $rows) === true) {
			return (array)$rows['results'];
		}

		return (array)$rows;
	}//end listOf()

	/**
	 * The titles of imported objects whose UID is not in the new plan.
	 *
	 * @param array<string,array<string,array{id:string,data:array<string,mixed>}>> $existing The earlier objects.
	 * @param array<string,bool>                                                   $uids     The new plan's UIDs.
	 *
	 * @return list<string>
	 */
	private function missing(array $existing, array $uids): array {
		$titles = [];
		foreach ($existing as $objects) {
			foreach (array_diff_key($objects, $uids) as $object) {
				$titles[] = (string)($object['data']['title'] ?? '');
			}
		}

		return $titles;
	}//end missing()

	/**
	 * Every Project UID the mapped plan writes.
	 *
	 * @param array<string,mixed> $mapped The mapping.
	 *
	 * @return array<string,bool>
	 */
	private function uidsOf(array $mapped): array {
		$uids = [];
		foreach (['phases', 'tasks', 'subtasks'] as $kind) {
			foreach ($mapped[$kind] as $object) {
				$uids[(string)$object['uid']] = true;
			}
		}

		return $uids;
	}//end uidsOf()

	/**
	 * How the preview names a mapped task.
	 *
	 * @param array<string,mixed> $task The mapped task.
	 *
	 * @return string task, subtask or milestone
	 */
	private function kind(array $task): string {
		if (($task['data']['issueType'] ?? '') === 'milestone') {
			return 'milestone';
		}

		if ($task['parentUid'] !== null) {
			return 'subtask';
		}

		return 'task';
	}//end kind()

	/**
	 * The UUID of an entity or array row.
	 *
	 * @param mixed  $row      The row.
	 * @param string $fallback The value when none is found.
	 *
	 * @return string
	 */
	private function idOf(mixed $row, string $fallback): string {
		// Use is_callable, not method_exists: an OpenRegister entity serves getUuid() through __call().
		if (is_object($row) === true && is_callable([$row, 'getUuid']) === true) {
			return (string)($row->getUuid() ?? $fallback);
		}

		if (is_array($row) === true) {
			return (string)($row['@self']['id'] ?? ($row['id'] ?? $fallback));
		}

		return $fallback;
	}//end idOf()

	/**
	 * The data of an entity or array row.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string,mixed>
	 */
	private function dataOf(mixed $row): array {
		if (is_object($row) === true && is_callable([$row, 'getObject']) === true) {
			return (array)$row->getObject();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end dataOf()
}//end class
