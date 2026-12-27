<?php

/**
 * Planninq WorkflowColumnSync
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Keeps the columns of every project on a shared workflow in step with it
 * (projects-templates-shared-workflow, design decision 3). A project on a
 * workflow still owns its `column` objects, `project` required as before;
 * each carries the `workflowKey` of the workflow column it was made from.
 *
 * For one project and its workflow:
 * - a workflow column the project has (by key) is renamed, reordered,
 *   retyped and recoloured to match;
 * - a workflow column the project lacks is adopted from a project column
 *   with the same title and no key, or else created;
 * - a project column whose key left the workflow, or a project's own column
 *   with no match, is removed, its tasks moved to the first column first.
 *
 * Writes are made as the system (`_rbac: false`): the admin who edits a
 * workflow is usually not on every project. A new column gets the project's
 * access lists, because a silent save does not run the listener that writes them.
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
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Builds and updates the columns of projects that follow a workflow.
 *
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
 */
class WorkflowColumnSync {

	/**
	 * The workflow schema.
	 */
	public const WORKFLOW_SCHEMA = 'workflow';


	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership Reads planninq objects and the project's access lists.
	 * @param OpenRegisterObjects               $objects    OpenRegister's ObjectService for the writes, when OpenRegister is installed.
	 * @param LoggerInterface                   $logger     Records what a sync moved or could not do.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.2
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private OpenRegisterObjects $objects,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Bring every project that follows a workflow in step with it.
	 *
	 * A project that cannot be updated is logged with the reason and the others still are.
	 *
	 * @param string $workflowId The workflow.
	 *
	 * @return array{projects: int, failed: int, moved: int} How many projects were updated, failed, and tasks moved.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	public function syncWorkflow(string $workflowId): array {
		$workflow = $this->membership->objectData(schema: self::WORKFLOW_SCHEMA, id: $workflowId);
		if ($workflow === null) {
			return ['projects' => 0, 'failed' => 0, 'moved' => 0];
		}

		$counts = $this->syncProjects(workflowId: $workflowId, workflow: $workflow);
		if ($counts['moved'] > 0) {
			$this->logger->info('Planninq: a workflow sync moved tasks out of removed columns', ['workflow' => $workflowId] + $counts);
		}

		return $counts;
	}//end syncWorkflow()

	/**
	 * Bring each project that follows the workflow in step with it, counting the outcome.
	 *
	 * @param string               $workflowId The workflow.
	 * @param array<string, mixed> $workflow   The workflow's data.
	 *
	 * @return array{projects: int, failed: int, moved: int} How many projects were updated, failed, and tasks moved.
	 */
	private function syncProjects(string $workflowId, array $workflow): array {
		$counts = ['projects' => 0, 'failed' => 0, 'moved' => 0];
		foreach ($this->projectsOn(workflowId: $workflowId) as $projectId) {
			try {
				$counts['moved'] += $this->syncProject(projectId: $projectId, workflow: $workflow);
				$counts['projects']++;
			} catch (Throwable $e) {
				$counts['failed']++;
				$this->logProjectFailure(workflowId: $workflowId, projectId: $projectId, error: $e);
			}
		}

		return $counts;
	}//end syncProjects()

	/**
	 * Log a project that could not be brought in step with its workflow.
	 *
	 * @param string    $workflowId The workflow.
	 * @param string    $projectId  The project.
	 * @param Throwable $error      What went wrong.
	 *
	 * @return void
	 */
	private function logProjectFailure(string $workflowId, string $projectId, Throwable $error): void {
		$this->logger->error(
			'Planninq: could not bring a project in step with its workflow',
			['workflow' => $workflowId, 'project' => $projectId, 'exception' => $error->getMessage()]
		);
	}//end logProjectFailure()

	/**
	 * Bring one project in step with the workflow it now follows.
	 *
	 * @param string $projectId  The project.
	 * @param string $workflowId The workflow.
	 *
	 * @return int How many tasks moved; 0 when the workflow does not exist.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-a-project-manager-moves-a-project-onto-a-workflow
	 */
	public function syncProjectOnto(string $projectId, string $workflowId): int {
		$workflow = $this->membership->objectData(schema: self::WORKFLOW_SCHEMA, id: $workflowId);
		if ($workflow === null) {
			return 0;
		}

		return $this->syncProject(projectId: $projectId, workflow: $workflow);
	}//end syncProjectOnto()

	/**
	 * The uuids of the projects that follow a workflow.
	 *
	 * @param string $workflowId The workflow.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	public function projectsOn(string $workflowId): array {
		if ($workflowId === '') {
			return [];
		}

		$ids = [];
		foreach ($this->membership->rows(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, filters: ['workflow' => $workflowId]) as $row) {
			if ((string)($row['data']['workflow'] ?? '') === $workflowId) {
				$ids[] = $row['id'];
			}
		}

		return $ids;
	}//end projectsOn()

	/**
	 * Bring one project's columns in step with a workflow.
	 *
	 * @param string              $projectId The project.
	 * @param array<string,mixed> $workflow  The workflow's data.
	 *
	 * @return int How many tasks moved out of a removed column.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-a-project-manager-moves-a-project-onto-a-workflow
	 */
	public function syncProject(string $projectId, array $workflow): int {
		$wanted = self::workflowColumns(workflow: $workflow);
		if ($wanted === []) {
			return 0;
		}

		$columns = $this->membership->rows(schema: 'column', filters: ['project' => $projectId]);
		[$byKey, $byTitle] = self::indexColumns(columns: $columns);

		$kept = [];
		foreach ($wanted as $order => $definition) {
			$column = ($byKey[$definition['key']] ?? $byTitle[mb_strtolower($definition['title'])] ?? null);
			$kept[] = $this->place(column: $column, definition: ['order' => $order, 'project' => $projectId] + $definition);
		}

		$first = $kept[0];
		$moved = 0;
		foreach ($columns as $column) {
			if (in_array($column['id'], $kept, true) === false) {
				$moved += $this->retire(columnId: $column['id'], into: ['project' => $projectId, 'column' => $first]);
			}
		}

		return $moved;
	}//end syncProject()

	/**
	 * How a project's tasks would move onto a workflow: per target column, how many tasks land there because their column has no match.
	 *
	 * @param string              $projectId The project.
	 * @param array<string,mixed> $workflow  The workflow's data.
	 *
	 * @return array{moving: int, target: string} The tasks whose column has no match, and the column they move to.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-a-project-manager-moves-a-project-onto-a-workflow
	 */
	public function preview(string $projectId, array $workflow): array {
		$wanted = self::workflowColumns(workflow: $workflow);
		if ($wanted === []) {
			return ['moving' => 0, 'target' => ''];
		}

		$keys   = array_column($wanted, 'key');
		$titles = array_map(static fn (array $c): string => mb_strtolower($c['title']), $wanted);
		$moving = 0;
		foreach ($this->membership->rows(schema: 'column', filters: ['project' => $projectId]) as $column) {
			$matches = in_array((string)($column['data']['workflowKey'] ?? ''), $keys, true)
				|| in_array(mb_strtolower(trim((string)($column['data']['title'] ?? ''))), $titles, true);
			if ($matches === false) {
				$moving += count($this->membership->rows(schema: 'task', filters: ['column' => $column['id']]));
			}
		}

		return ['moving' => $moving, 'target' => $wanted[0]['title']];
	}//end preview()

	/**
	 * A workflow's columns as clean definitions, in order.
	 *
	 * @param array<string,mixed> $workflow The workflow's data.
	 *
	 * @return array<int, array{key: string, title: string, type: string, wipLimit: int|null, color: string|null}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	public static function workflowColumns(array $workflow): array {
		$columns = [];
		$seen    = [];
		foreach ((array)($workflow['columns'] ?? []) as $column) {
			$definition = self::definition(column: (array)$column);
			if ($definition === null || isset($seen[$definition['key']]) === true) {
				continue;
			}

			$seen[$definition['key']] = true;
			$columns[] = $definition;
		}

		return $columns;
	}//end workflowColumns()

	/**
	 * One workflow column, normalised; null when it has no key or title.
	 *
	 * @param array<string, mixed> $column The column as the workflow stores it.
	 *
	 * @return array{key: string, title: string, type: string, wipLimit: int|null, color: string|null}|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private static function definition(array $column): ?array {
		$key   = trim((string)($column['key'] ?? ''));
		$title = trim((string)($column['title'] ?? ''));
		if ($key === '' || $title === '') {
			return null;
		}

		return ['key' => $key, 'title' => $title] + self::looks(column: $column);
	}//end definition()

	/**
	 * A workflow column's type (done or active), WIP limit (an int, else null) and colour (a non-empty string, else null).
	 *
	 * @param array<string, mixed> $column The column as the workflow stores it.
	 *
	 * @return array{type: string, wipLimit: int|null, color: string|null}
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private static function looks(array $column): array {
		$looks = ['type' => 'active', 'wipLimit' => null, 'color' => null];
		if (($column['type'] ?? null) === 'done') {
			$looks['type'] = 'done';
		}

		if (is_int($column['wipLimit'] ?? null) === true) {
			$looks['wipLimit'] = $column['wipLimit'];
		}

		if (is_string($column['color'] ?? null) === true && $column['color'] !== '') {
			$looks['color'] = $column['color'];
		}

		return $looks;
	}//end looks()

	/**
	 * Index a project's columns by workflow key, and those without one by
	 * lower-cased title.
	 *
	 * @param list<array<string, mixed>> $columns The project's columns (id and data).
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>} By key, by title.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private static function indexColumns(array $columns): array {
		$byKey   = [];
		$byTitle = [];
		foreach ($columns as $column) {
			$key = (string)($column['data']['workflowKey'] ?? '');
			if ($key !== '') {
				$byKey[$key] = $column;
				continue;
			}

			$byTitle[mb_strtolower(trim((string)($column['data']['title'] ?? '')))] = $column;
		}

		return [$byKey, $byTitle];
	}//end indexColumns()

	/**
	 * Make one project column match a workflow column, creating it when the project has none.
	 *
	 * @param array<string, mixed>|null $column     The project's column (id and data), or null.
	 * @param array<string, mixed>      $definition The workflow column (key, title, type, wipLimit, color), its position (order) and the project.
	 *
	 * @return string The column's uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private function place(?array $column, array $definition): string {
		$wanted = [
			'title'       => $definition['title'],
			'type'        => $definition['type'],
			'wipLimit'    => $definition['wipLimit'],
			'color'       => $definition['color'],
			'order'       => $definition['order'],
			'workflowKey' => $definition['key'],
		];

		if ($column === null) {
			$projectId = $definition['project'];
			$project   = ($this->membership->objectData(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId) ?? []);
			$data      = $wanted + ['project' => $projectId] + $this->membership->childLists(project: $project);
			return $this->save(data: $data, uuid: null);
		}

		$this->update(column: $column, wanted: $wanted);

		return $column['id'];
	}//end place()

	/**
	 * Save an existing column with the wanted fields, only when one differs.
	 *
	 * @param array<string, mixed> $column The project's column (id and data).
	 * @param array<string, mixed> $wanted The fields it should have.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private function update(array $column, array $wanted): void {
		$data    = $column['data'];
		$changed = false;
		foreach ($wanted as $field => $value) {
			if (($data[$field] ?? null) !== $value) {
				$data[$field] = $value;
				$changed      = true;
			}
		}

		if ($changed === true) {
			$this->save(data: $data, uuid: $column['id']);
		}
	}//end update()

	/**
	 * Remove a column the workflow no longer has, after moving its tasks to the first column.
	 *
	 * @param string                               $columnId The column to remove.
	 * @param array{project: string, column: string} $into     The project, and its first column, where the tasks go.
	 *
	 * @return int How many tasks moved.
	 */
	private function retire(string $columnId, array $into): int {
		$moved = 0;
		foreach ($this->membership->rows(schema: 'task', filters: ['column' => $columnId]) as $task) {
			if ((string)($task['data']['project'] ?? $into['project']) !== $into['project']) {
				continue;
			}

			$this->moveTask(task: $task, columnId: $into['column']);
			$moved++;
		}

		$this->objectService()->deleteObject(
			new ObjectDeletion(
				uuid: $columnId,
				target: new ObjectFindTarget(register: ProjectMembershipService::REGISTER, schema: 'column')
			),
			_rbac: false,
			_multitenancy: false
		);

		return $moved;
	}//end retire()

	/**
	 * Put one task in another column, silently and without validation, as a
	 * column sync is not the user's edit.
	 *
	 * @param array<string, mixed> $task     The task (id and data).
	 * @param string               $columnId The column it moves to.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private function moveTask(array $task, string $columnId): void {
		$data           = $task['data'];
		$data['column'] = $columnId;
		$this->objectService()->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: ProjectMembershipService::REGISTER, schema: 'task'),
				uuid: $task['id'],
				policy: new SavePolicy(silent: true, validation: false)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end moveTask()

	/**
	 * Save a column as the system, answering its uuid.
	 *
	 * @param array<string,mixed> $data The column.
	 * @param string|null         $uuid The column to update, or null to create.
	 *
	 * @return string
	 */
	private function save(array $data, ?string $uuid): string {
		$saved = $this->objectService()->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: ProjectMembershipService::REGISTER, schema: 'column'),
				uuid: $uuid,
				policy: new SavePolicy(silent: true, validation: false)
			),
			_rbac: false,
			_multitenancy: false
		);

		$id = '';
		if (is_object($saved) === true && is_callable([$saved, 'getUuid']) === true) {
			$id = (string)($saved->getUuid() ?? '');
		}

		if ($id === '' && $uuid !== null) {
			$id = $uuid;
		}

		return $id;
	}//end save()

	/**
	 * OpenRegister's ObjectService.
	 *
	 * @return object
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.2
	 */
	private function objectService(): object {
		$objectService = $this->objects->objectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not installed.');
		}

		return $objectService;
	}//end objectService()
}//end class
