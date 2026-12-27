<?php

/**
 * Planninq ProjectReviewListener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A project request is reviewed by moving it from `requested` to `active`
 * (approve) or `rejected` (reject). In that save this listener records who
 * reviewed it and when, whatever the client sent. After an approval it
 * creates the project's default board columns, as a project created directly
 * gets them; it does so as the system, because the reviewer is not the
 * project's owner and the column guard keeps columns to the owner.
 *
 * The review (`reviewedBy`, `reviewedAt`, `reviewNote`) and the case handover
 * record (`caseHandovers`) are audit fields: on every other project update
 * by a signed-in caller the stored values are kept, whatever was sent. Only
 * the reviewing save may carry a note, and only CaseHandoverService, which
 * writes as the system, adds a handover.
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
 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
 */

declare(strict_types=1);

namespace OCA\Planninq\Listener;

use OCA\Planninq\Service\OpenRegisterSystemScope;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Planninq\Kernel\Contracts\TaskScopeResolverInterface;
use OCA\Planninq\Service\BoardColumnService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Records reviews of project requests and gives approved ones their board.
 *
 * @template-implements IEventListener<Event>
 */
class ProjectReviewListener implements IEventListener {

	/**
	 * The review fields, written only in the reviewing save.
	 *
	 * @var array<int,string>
	 */
	private const REVIEW_FIELDS = ['reviewedBy', 'reviewedAt', 'reviewNote'];

	/**
	 * The audit fields only the system writes.
	 *
	 * @var array<int,string>
	 */
	private const SYSTEM_FIELDS = ['caseHandovers'];

	/**
	 * Constructor.
	 *
	 * @param TaskScopeResolverInterface $scopeResolver Tells a planninq schema from any other object.
	 * @param BoardColumnService         $columns       Creates the default columns.
	 * @param IUserSession               $userSession   The reviewer.
	 * @param ITimeFactory               $timeFactory   The review time.
	 * @param LoggerInterface            $logger        The logger.
	 * @param OpenRegisterSystemScope $systemScope OpenRegister's system-operation scope, through its contract.
	 */
	public function __construct(
		private TaskScopeResolverInterface $scopeResolver,
		private BoardColumnService $columns,
		private IUserSession $userSession,
		private ITimeFactory $timeFactory,
		private LoggerInterface $logger,
		private readonly OpenRegisterSystemScope $systemScope = new OpenRegisterSystemScope(),
	) {
	}//end __construct()

	/**
	 * Stamp a review before the save; create the board after an approval.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatingEvent === false && $event instanceof ObjectUpdatedEvent === false) {
			return;
		}

		$change = $this->reviewChange(event: $event);
		if ($change === null) {
			return;
		}

		if ($event instanceof ObjectUpdatingEvent === true) {
			$this->beforeSave(event: $event, reviewing: $change['reviewing']);
			return;
		}

		$this->afterReview(change: $change);
	}//end handle()

	/**
	 * Give a project its board once a review has made it active.
	 *
	 * @param array{to: mixed, reviewing: bool, projectId: string} $change The status change the save made.
	 *
	 * @return void
	 */
	private function afterReview(array $change): void {
		if ($change['reviewing'] === true && $change['to'] === 'active') {
			$this->createBoard(projectId: $change['projectId']);
		}
	}//end afterReview()

	/**
	 * The status change a save makes to a project, or null when the object is no project or is new.
	 *
	 * @param ObjectUpdatingEvent|ObjectUpdatedEvent $event The event.
	 *
	 * @return array{to: mixed, reviewing: bool, projectId: string}|null The new status, whether it reviews a request, and the project UUID.
	 */
	private function reviewChange(ObjectUpdatingEvent|ObjectUpdatedEvent $event): ?array {
		$new = $event->getNewObject();
		$old = $event->getOldObject();
		if ($old === null || $this->isProject(object: $new) === false) {
			return null;
		}

		$to = ((array)$new->getObject())['status'] ?? null;
		return [
			'to'        => $to,
			'reviewing' => $this->isReview(from: (((array)$old->getObject())['status'] ?? null), to: $to),
			'projectId' => (string)($new->getUuid() ?? ''),
		];
	}//end reviewChange()

	/**
	 * Before the save: keep the audit fields and stamp a review.
	 *
	 * @param ObjectUpdatingEvent $event     The event.
	 * @param bool                $reviewing Whether this save reviews a request.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
	 */
	private function beforeSave(ObjectUpdatingEvent $event, bool $reviewing): void {
		$this->keepAuditFields(event: $event, reviewing: $reviewing);
		if ($reviewing === true) {
			$this->stampReview(event: $event);
		}
	}//end beforeSave()

	/**
	 * Whether a status change reviews a project request: approves or rejects it.
	 *
	 * @param mixed $from The stored status.
	 * @param mixed $to   The new status.
	 *
	 * @return bool
	 */
	private function isReview(mixed $from, mixed $to): bool {
		return ($from === 'requested' && in_array($to, ['active', 'rejected'], true) === true);
	}//end isReview()

	/**
	 * Whether the object is a planninq project.
	 *
	 * @param object $object The object.
	 *
	 * @return bool
	 */
	private function isProject(object $object): bool {
		return $this->scopeResolver->planninqSchemaSlug(
			registerId: (string)($object->getRegister() ?? ''),
			schemaId: (string)($object->getSchema() ?? '')
		) === 'project';
	}//end isProject()

	/**
	 * Put back the stored audit fields a signed-in caller may not change.
	 *
	 * @param ObjectUpdatingEvent $event     The event.
	 * @param bool                $reviewing Whether this save reviews a request.
	 *
	 * @return void
	 */
	private function keepAuditFields(ObjectUpdatingEvent $event, bool $reviewing): void {
		if ($this->isSystemWrite() === true) {
			return;
		}

		$changes = $this->restoredFields(event: $event, reviewing: $reviewing);
		if ($changes !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $changes));
		}
	}//end keepAuditFields()

	/**
	 * Whether the write comes from no signed-in caller, or from the app acting as the system.
	 *
	 * @return bool
	 */
	private function isSystemWrite(): bool {
		$scope = $this->systemScope;

		return $this->userSession->getUser() === null || ($scope->available() === true && $scope->isActive() === true);
	}//end isSystemWrite()

	/**
	 * The stored value of each audit field the caller sent a different value for.
	 *
	 * @param ObjectUpdatingEvent $event     The event.
	 * @param bool                $reviewing Whether this save reviews a request.
	 *
	 * @return array<string,mixed>
	 */
	private function restoredFields(ObjectUpdatingEvent $event, bool $reviewing): array {
		$fields = self::SYSTEM_FIELDS;
		if ($reviewing === false) {
			$fields = array_merge($fields, self::REVIEW_FIELDS);
		}

		$stored  = (array)$event->getOldObject()?->getObject();
		$sent    = (array)$event->getNewObject()->getObject();
		$changes = [];
		foreach ($fields as $field) {
			if (($sent[$field] ?? null) !== ($stored[$field] ?? null)) {
				$changes[$field] = ($stored[$field] ?? null);
			}
		}

		return $changes;
	}//end restoredFields()

	/**
	 * Record the reviewer and the time in the reviewing save.
	 *
	 * @param ObjectUpdatingEvent $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
	 */
	private function stampReview(ObjectUpdatingEvent $event): void {
		$event->setModifiedData(
			array_merge(
				$event->getModifiedData(),
				[
					'reviewedBy' => ($this->userSession->getUser()?->getUID() ?? null),
					'reviewedAt' => $this->timeFactory->getDateTime()->format(\DateTimeInterface::ATOM),
				]
			)
		);
	}//end stampReview()

	/**
	 * Create the default columns of an approved project, as the system.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
	 */
	private function createBoard(string $projectId): void {
		$scope = $this->systemScope;
		if ($projectId === '' || $scope->available() === false) {
			$this->logger->warning('Planninq: approved project got no board columns', ['project' => $projectId]);
			return;
		}

		$columns = $this->columns;
		$scope->run(static fn () => $columns->createDefaultColumns(projectId: $projectId));
	}//end createBoard()
}//end class
