<?php

/**
 * Planninq ProjectPrincipalCleanupListener
 *
 * When Nextcloud deletes an account or a group, takes it off every project
 * that lists it, so no project keeps a role for someone who no longer
 * exists. A deleted owner hands the project to the first manager, else the
 * first member (the rule leaveProject uses). The write runs as the system,
 * because no user session exists at that moment, and is not silent: the
 * project update reaches ProjectMembershipSyncListener, which copies the
 * changed lists onto the project's work.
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
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Listener;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\ProjectMembershipService;
use OCA\Planninq\Service\ProjectRoles;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Removes a deleted account or group from every project.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.3
 */
class ProjectPrincipalCleanupListener implements IEventListener {

	/**
	 * OpenRegister's ObjectService, fetched on the first project that changes.
	 *
	 * @var object|null
	 */
	private ?object $objectService = null;

	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership The project reader.
	 * @param ProjectRoles                      $roles      The project schema's roles.
	 * @param ContainerInterface                $container  Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface                   $logger     The logger.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.3
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private ProjectRoles $roles,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Take the deleted account or group off every project that lists it.
	 *
	 * @param Event $event UserDeletedEvent or GroupDeletedEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.3
	 */
	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$uid = $event->getUser()->getUID();
			$this->cleanUp(
				change: fn (array $project): array => $this->roles->withoutUser(project: $project, uid: $uid),
				principal: 'user ' . $uid
			);
			return;
		}

		if ($event instanceof GroupDeletedEvent) {
			$gid = $event->getGroup()->getGID();
			$this->cleanUp(
				change: fn (array $project): array => $this->roles->withoutGroup(project: $project, gid: $gid),
				principal: 'group ' . $gid
			);
		}
	}//end handle()

	/**
	 * Apply a change to every project it alters, and save those.
	 *
	 * @param callable $change    Maps a project's data to its new data.
	 * @param string   $principal Who was deleted, for the log.
	 *
	 * @return void
	 */
	private function cleanUp(callable $change, string $principal): void {
		if ($this->membership->isAvailable() === false) {
			return;
		}

		foreach ($this->membership->rows(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, filters: []) as $row) {
			$updated = $change($row['data']);
			if ($updated === $row['data']) {
				continue;
			}

			$this->saveProject(project: ['id' => $row['id'], 'data' => $updated], principal: $principal);
		}
	}//end cleanUp()

	/**
	 * Save one changed project; a failure is logged and the rest go on.
	 *
	 * @param array{id: string, data: array<string,mixed>} $project   The project's uuid and new data.
	 * @param string                                       $principal Who was deleted, for the log.
	 *
	 * @return void
	 */
	private function saveProject(array $project, string $principal): void {
		$this->objectService = ($this->objectService ?? $this->container->get('OCA\\OpenRegister\\Service\\ObjectService'));
		try {
			$this->writeProject(project: $project);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Planninq: could not take a deleted account or group off a project',
				['principal' => $principal, 'project' => $project['id'], 'exception' => $e->getMessage()]
			);
		}
	}//end saveProject()

	/**
	 * Write one project through OpenRegister without the caller's own rights.
	 *
	 * The object service is resolved by saveProject before it calls this.
	 *
	 * @param array{id: string, data: array<string,mixed>} $project The project's uuid and new data.
	 *
	 * @return void
	 */
	private function writeProject(array $project): void {
		$target = new ObjectFindTarget(
			register: ProjectMembershipService::REGISTER,
			schema: ProjectMembershipService::PROJECT_SCHEMA
		);

		$this->objectService->saveObject(
			object: $project['data'],
			options: new ObjectSaveOptions(target: $target, uuid: $project['id']),
			_rbac: false,
			_multitenancy: false
		);
	}//end writeProject()
}//end class
