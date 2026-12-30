<?php

/**
 * Planninq IterationCloseGuardListener
 *
 * An iteration is closed through planninq's close action, which appends a
 * versioned snapshot of its tasks at the server's time as one system write.
 * A person's own create or update of an iteration can therefore neither mark
 * it closed nor add, change or remove a snapshot: those values are put back
 * to what is stored (planned and no snapshots on a create). Reopening a
 * closed iteration stays an ordinary edit.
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
 * @spec openspec/changes/iterations/tasks.md#task-2.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Listener;

use OCA\Planninq\Service\OpenRegisterImportScope;
use OCA\Planninq\Service\OpenRegisterSystemScope;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Planninq\Kernel\Contracts\TaskScopeResolverInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;

/**
 * Keeps an iteration's closed state and snapshots to the close action.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/iterations/tasks.md#task-2.3
 */
class IterationCloseGuardListener implements IEventListener {
	use ReadsEventSubject;

	/**
	 * The status only the close action sets.
	 *
	 * @var string
	 */
	private const CLOSED = 'closed';


	/**
	 * Constructor.
	 *
	 * @param TaskScopeResolverInterface $scopeResolver Tells a planninq iteration from any other object.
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
	 * Put back a person's change to the closed state.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/iterations/tasks.md#task-2.3
	 */
	public function handle(Event $event): void {
		if ($this->byPerson() === false) {
			return;
		}

		if ($event instanceof ObjectCreatingEvent === true) {
			$this->keep(event: $event, stored: ['status' => 'planned', 'snapshots' => []]);
			return;
		}

		if ($event instanceof ObjectUpdatingEvent === true) {
			$this->keep(event: $event, stored: (array)$event->getOldObject()?->getObject());
		}
	}//end handle()

	/**
	 * Restore `snapshots`, and `status` when it moves into closed.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-save event.
	 * @param array<string,mixed>                     $stored The stored iteration, or the defaults of a new one.
	 *
	 * @return void
	 */
	private function keep(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $stored): void {
		$object = self::subjectOf(event: $event);
		if ($this->isIteration(object: $object) === false) {
			return;
		}

		$changes = $this->restoredFields(data: (array)$object->getObject(), stored: $stored);
		if ($changes !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $changes));
		}
	}//end keep()

	/**
	 * The fields the save changed that only the close step may change, with their stored values.
	 *
	 * @param array<string,mixed> $data   The data being saved.
	 * @param array<string,mixed> $stored The stored iteration, or the defaults of a new one.
	 *
	 * @return array<string,mixed>
	 */
	private function restoredFields(array $data, array $stored): array {
		$changes = [];
		if (array_key_exists('snapshots', $data) === true && ($data['snapshots'] ?? []) !== ($stored['snapshots'] ?? [])) {
			$changes['snapshots'] = ($stored['snapshots'] ?? []);
		}

		if (($data['status'] ?? null) === self::CLOSED && ($stored['status'] ?? null) !== self::CLOSED) {
			$changes['status'] = ($stored['status'] ?? 'planned');
		}

		return $changes;
	}//end restoredFields()

	/**
	 * Whether the saved object is a planninq iteration.
	 *
	 * @param object $object The object being saved.
	 *
	 * @return bool
	 */
	private function isIteration(object $object): bool {
		return $this->scopeResolver->planninqSchemaSlug(
			registerId: (string)($object->getRegister() ?? ''),
			schemaId: (string)($object->getSchema() ?? '')
		) === 'iteration';
	}//end isIteration()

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
