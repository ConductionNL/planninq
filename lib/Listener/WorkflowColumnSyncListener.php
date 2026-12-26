<?php

/**
 * Planninq WorkflowColumnSyncListener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Keeps project columns in step with their shared workflow
 * (projects-templates-shared-workflow, task 2.2): when a workflow's columns
 * change, every project that follows it is updated; when a project's
 * `workflow` changes, that project's columns are built from the workflow.
 *
 * @category Listener
 * @package  OCA\Planninq\Listener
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

namespace OCA\Planninq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Planninq\Kernel\Contracts\TaskScopeResolverInterface;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\WorkflowColumnSync;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Runs the workflow column sync after a workflow or project is saved.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
 */
class WorkflowColumnSyncListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param WorkflowColumnSync         $sync          Updates the columns.
	 * @param TaskScopeResolverInterface $scopeResolver Tells which planninq schema an object is.
	 * @param LoggerInterface            $logger        The logger.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	public function __construct(
		private WorkflowColumnSync $sync,
		private TaskScopeResolverInterface $scopeResolver,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Sync on a saved workflow whose columns changed, or a project whose workflow changed.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @listener-placement inline correctness: a board must show the workflow's
	 * columns as soon as the workflow or the project is saved. The work is
	 * bounded by the projects on one workflow and runs only on a real change.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectDeletingEvent) {
			$this->refuseDeletingAWorkflowInUse(event: $event);
			return;
		}

		[$object, $old] = $this->objectsOf(event: $event);
		if ($object === null) {
			return;
		}

		try {
			$this->resync(object: $object, old: $old);
		} catch (\Throwable $e) {
			// The save already happened; the columns stay as they were until
			// the next change or `occ planninq:workflow:resync`.
			$this->logger->error('Planninq: could not sync workflow columns', ['exception' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * Re-sync the projects of a workflow whose columns changed, or a project
	 * that moved onto another workflow.
	 *
	 * @param object      $object The object saved.
	 * @param object|null $old    The object before the save; null on create.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private function resync(object $object, ?object $old): void {
		$schema  = $this->schemaOf(object: $object);
		$id      = (string)($object->getUuid() ?? '');
		$data    = (array)$object->getObject();
		$oldData = $this->dataOf(object: $old);

		if ($schema === WorkflowColumnSync::WORKFLOW_SCHEMA && self::columnsChanged(data: $data, oldData: $oldData) === true) {
			$this->sync->syncWorkflow(workflowId: $id);
			return;
		}

		$this->followNewWorkflow(project: ['schema' => $schema, 'id' => $id], workflow: self::newWorkflow(data: $data, oldData: $oldData));
	}//end resync()

	/**
	 * Put a project onto the workflow its save moved it to; nothing for another schema or no move.
	 *
	 * @param array{schema: string, id: string} $project  The saved object's schema slug and uuid.
	 * @param string                            $workflow The workflow it moved onto; '' when it did not move.
	 *
	 * @return void
	 */
	private function followNewWorkflow(array $project, string $workflow): void {
		if ($project['schema'] === ProjectMembershipServiceInterface::PROJECT_SCHEMA && $workflow !== '') {
			$this->sync->syncProjectOnto(projectId: $project['id'], workflowId: $workflow);
		}
	}//end followNewWorkflow()

	/**
	 * The planninq schema slug of an object, '' when it is none of planninq's.
	 *
	 * @param object $object The object.
	 *
	 * @return string
	 */
	private function schemaOf(object $object): string {
		return $this->scopeResolver->planninqSchemaSlug(
			registerId: (string)($object->getRegister() ?? ''),
			schemaId: (string)($object->getSchema() ?? '')
		);
	}//end schemaOf()

	/**
	 * The data of an object, or null when there is no object (a create has no old one).
	 *
	 * @param object|null $object The object.
	 *
	 * @return array<string, mixed>|null
	 */
	private function dataOf(?object $object): ?array {
		if ($object === null) {
			return null;
		}

		return (array)$object->getObject();
	}//end dataOf()

	/**
	 * Whether a save changed a workflow's columns; a new workflow always has.
	 *
	 * @param array<string, mixed>      $data    The object after the save.
	 * @param array<string, mixed>|null $oldData The object before; null on create.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private static function columnsChanged(array $data, ?array $oldData): bool {
		return $oldData === null || json_encode($oldData['columns'] ?? null) !== json_encode($data['columns'] ?? null);
	}//end columnsChanged()

	/**
	 * The workflow a project was moved onto by this save; '' when it has none or kept the one it had.
	 *
	 * @param array<string, mixed>      $data    The project after the save.
	 * @param array<string, mixed>|null $oldData The project before; null on create.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private static function newWorkflow(array $data, ?array $oldData): string {
		$workflow = (string)($data['workflow'] ?? '');
		if ($workflow === (string)($oldData['workflow'] ?? '')) {
			return '';
		}

		return $workflow;
	}//end newWorkflow()

	/**
	 * Refuse deleting a workflow that projects follow, naming how many: their boards would lose their columns.
	 *
	 * @param ObjectDeletingEvent $event The pre-delete event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/specs/shared-workflow/spec.md#requirement-an-admin-defines-workflows-that-projects-share
	 */
	private function refuseDeletingAWorkflowInUse(ObjectDeletingEvent $event): void {
		$object = $event->getObject();
		if ($this->schemaOf(object: $object) !== WorkflowColumnSync::WORKFLOW_SCHEMA) {
			return;
		}

		$projects = count($this->sync->projectsOn(workflowId: (string)($object->getUuid() ?? '')));
		if ($projects > 0) {
			self::refuse(event: $event, projects: $projects);
		}
	}//end refuseDeletingAWorkflowInUse()

	/**
	 * Stop a delete and name how many projects follow the workflow.
	 *
	 * @param ObjectDeletingEvent $event    The pre-delete event.
	 * @param int                 $projects The number of projects that follow the workflow.
	 *
	 * @return void
	 */
	private static function refuse(ObjectDeletingEvent $event, int $projects): void {
		$event->setErrors(
			[
				'workflow' => sprintf(
					'%d project(s) follow this workflow. Move them to another workflow or off it before deleting it.',
					$projects
				),
			]
		);
		$event->stopPropagation();
	}//end refuse()

	/**
	 * The saved object and, for an update, the stored one before it.
	 *
	 * @param Event $event The event.
	 *
	 * @return array{0: object|null, 1: object|null}
	 */
	private function objectsOf(Event $event): array {
		if ($event instanceof ObjectUpdatedEvent) {
			return [$event->getNewObject(), $event->getOldObject()];
		}

		if (is_a($event, ObjectCreatedEvent::class) === true && method_exists($event, 'getObject') === true) {
			return [$event->getObject(), null];
		}

		return [null, null];
	}//end objectsOf()
}//end class
