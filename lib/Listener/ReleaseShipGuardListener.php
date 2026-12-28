<?php

/**
 * Planninq ReleaseShipGuardListener
 *
 * A release is shipped through planninq's ship action, which moves its
 * unfinished tasks and stamps `releasedAt` with the server's time as one
 * system write. A person's own create or update of a release can therefore
 * neither mark it released nor set or back-date `releasedAt`: those values are
 * put back to what is stored (planned and empty on a create).
 *
 * No session (occ, cron, a repair step), OpenRegister system operations and
 * historic imports (a flow write with `lifecycle: import`) by an account in
 * the sync group pass; the import scope alone does not.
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
 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Planninq\Service\OpenRegisterImportScope;
use OCA\Planninq\Service\OpenRegisterSystemScope;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Planninq\Kernel\Contracts\TaskScopeResolverInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;

/**
 * Keeps a release's shipped state to the ship action.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
 */
class ReleaseShipGuardListener implements IEventListener {
	use ReadsEventSubject;

	/**
	 * The status only the ship action sets.
	 *
	 * @var string
	 */
	private const RELEASED = 'released';


	/**
	 * Constructor.
	 *
	 * @param TaskScopeResolverInterface $scopeResolver Tells a planninq release from any other object.
	 * @param IUserSession               $userSession   Tells a person's write from occ, cron and repair steps.
	 * @param OpenRegisterSystemScope $systemScope OpenRegister's system-operation scope, through its contract.
	 * @param OpenRegisterImportScope $importScope OpenRegister's historic-import scope; a sync account's import keeps the states it sends.
	 */
	public function __construct(
		private TaskScopeResolverInterface $scopeResolver,
		private IUserSession $userSession,
		private readonly OpenRegisterSystemScope $systemScope = new OpenRegisterSystemScope(),
		private readonly OpenRegisterImportScope $importScope = new OpenRegisterImportScope(),
	) {
	}//end __construct()

	/**
	 * Put back a person's change to the shipped state.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
	 */
	public function handle(Event $event): void {
		if ($this->importScope->isTrustedFor(user: $this->userSession->getUser()) === true) {
			$this->stampImportedRelease(event: $event);
			return;
		}

		if ($this->byPerson() === false) {
			return;
		}

		if ($event instanceof ObjectCreatingEvent === true) {
			$this->keep(event: $event, stored: ['status' => 'planned', 'releasedAt' => null]);
			return;
		}

		if ($event instanceof ObjectUpdatingEvent === true) {
			$this->keep(event: $event, stored: (array)$event->getOldObject()?->getObject());
		}
	}//end handle()

	/**
	 * A release imported as released without a time gets the server's time.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.2
	 */
	private function stampImportedRelease(Event $event): void {
		if ($event instanceof ObjectCreatingEvent === false && $event instanceof ObjectUpdatingEvent === false) {
			return;
		}

		$object = self::subjectOf(event: $event);
		if ($this->isRelease(object: $object) === false) {
			return;
		}

		$data = (array)$object->getObject();
		if (($data['status'] ?? null) === self::RELEASED && ($data['releasedAt'] ?? null) === null) {
			$event->setModifiedData(array_merge($event->getModifiedData(), ['releasedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM)]));
		}
	}//end stampImportedRelease()

	/**
	 * Restore `releasedAt`, and `status` when it moves into released.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-save event.
	 * @param array<string,mixed>                     $stored The stored release, or the defaults of a new one.
	 *
	 * @return void
	 */
	private function keep(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $stored): void {
		$object = self::subjectOf(event: $event);
		if ($this->isRelease(object: $object) === false) {
			return;
		}

		$changes = $this->restoredFields(data: (array)$object->getObject(), stored: $stored);
		if ($changes !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $changes));
		}
	}//end keep()

	/**
	 * The fields the save changed that only the ship step may change, with their stored values.
	 *
	 * @param array<string,mixed> $data   The data being saved.
	 * @param array<string,mixed> $stored The stored release, or the defaults of a new one.
	 *
	 * @return array<string,mixed>
	 */
	private function restoredFields(array $data, array $stored): array {
		$changes = [];
		if (($data['releasedAt'] ?? null) !== ($stored['releasedAt'] ?? null)) {
			$changes['releasedAt'] = ($stored['releasedAt'] ?? null);
		}

		if (($data['status'] ?? null) === self::RELEASED && ($stored['status'] ?? null) !== self::RELEASED) {
			$changes['status'] = ($stored['status'] ?? 'planned');
		}

		return $changes;
	}//end restoredFields()

	/**
	 * Whether the saved object is a planninq project release.
	 *
	 * @param object $object The object being saved.
	 *
	 * @return bool
	 */
	private function isRelease(object $object): bool {
		return $this->scopeResolver->planninqSchemaSlug(
			registerId: (string)($object->getRegister() ?? ''),
			schemaId: (string)($object->getSchema() ?? '')
		) === 'projectRelease';
	}//end isRelease()

	/**
	 * Whether a signed-in person writes, not occ, cron or a system operation.
	 *
	 * @return bool
	 */
	private function byPerson(): bool {
		$scope = $this->systemScope;

		return ($this->userSession->getUser() !== null
			&& ($scope->available() === false || $scope->isActive() === false)
			&& $this->importScope->isTrustedFor(user: $this->userSession->getUser()) === false);
	}//end byPerson()
}//end class
