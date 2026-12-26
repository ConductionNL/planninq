<?php

/**
 * Planninq ProjectActivityListener
 *
 * Publishes project events to the Nextcloud activity stream: a project
 * created, archived, restored or deleted, and a person added to or removed
 * from it. The audience is the project's people (owner, managers and
 * members, and a person just removed, who should learn of it); the person who
 * made the change gets no entry. The entries carry the Planninq app id, so
 * they show under the Planninq filter beside the task events.
 *
 * Bound to the `project` schema of the planninq register only (Application),
 * and re-checked here, as TaskActivityListener does for tasks.
 *
 * @category Listener
 * @package  OCA\Planninq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/project-events-in-activity/specs/task-collaboration/spec.md#requirement-project-events-are-published-to-nextcloud-activity
 */

declare(strict_types=1);

namespace OCA\Planninq\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Planninq\AppInfo\Application;
use OCP\Activity\IEvent;
use OCP\Activity\IManager as IActivityManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Project created, archived, restored, deleted and membership changes, to Activity.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/project-events-in-activity/specs/task-collaboration/spec.md#requirement-project-events-are-published-to-nextcloud-activity
 */
class ProjectActivityListener implements IEventListener {
	/**
	 * The activity type of project events; the Planninq filter lists it.
	 *
	 * @var string
	 */
	public const ACTIVITY_TYPE = 'planninq_project';

	/**
	 * The status of an archived project.
	 *
	 * @var string
	 */
	private const ARCHIVED = 'archived';

	/**
	 * Constructor.
	 *
	 * @param IActivityManager  $activityManager Publishes the entries
	 * @param IUserSession      $userSession     Who made the change
	 * @param TaskScopeResolver $scopeResolver   Tells a planninq project from any other object
	 * @param LoggerInterface   $logger          Logs a skipped event
	 *
	 * @return void
	 */
	public function __construct(
		private IActivityManager $activityManager,
		private IUserSession $userSession,
		private TaskScopeResolver $scopeResolver,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Publish the activity entries one project write stands for.
	 *
	 * A failure is logged and swallowed: the activity stream must never fail
	 * the write that caused it.
	 *
	 * @param Event $event The OpenRegister object event
	 *
	 * @return void
	 *
	 * @spec openspec/changes/project-events-in-activity/specs/task-collaboration/spec.md#requirement-project-events-are-published-to-nextcloud-activity
	 */
	public function handle(Event $event): void {
		try {
			$project = $this->projectChange(event: $event);
			if ($project !== null) {
				$this->publishChange(project: $project);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: project activity listener skipped an event', ['exception' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * The project an event changed, with its data before an update and whether it was deleted; null for any other object.
	 *
	 * @param Event $event The OpenRegister object event
	 *
	 * @return array{object: object, data: array<string, mixed>, old: array<string, mixed>|null, deleted: bool}|null
	 */
	private function projectChange(Event $event): ?array {
		[$object, $old, $deleted] = $this->changeOf(event: $event);
		if ($object === null || $this->scopeResolver->isObjectOfSchema(entity: $object, schema: TaskScopeResolver::PROJECT_SCHEMA_SLUG) === false) {
			return null;
		}

		$data = $object->getObject();
		if (is_array($data) === true) {
			return ['object' => $object, 'data' => $data, 'old' => $old, 'deleted' => $deleted];
		}

		return null;
	}//end projectChange()

	/**
	 * Publish every entry of a project change to its audience, the actor left out.
	 *
	 * @param array{object: object, data: array<string, mixed>, old: array<string, mixed>|null, deleted: bool} $project The project change
	 *
	 * @return void
	 */
	private function publishChange(array $project): void {
		$actor = $this->currentActor();
		$base  = [
			'actor'    => $actor,
			'title'    => $this->text(value: ($project['data']['title'] ?? '')),
			'objectId' => (string) ($project['object']->getUuid() ?? ''),
		];
		$change = ['data' => $project['data'], 'old' => $project['old'], 'deleted' => $project['deleted']];
		foreach ($this->entriesFor(change: $change) as [$subject, $extra, $audience]) {
			foreach ($this->without(people: $audience, actor: $actor) as $affectedUser) {
				$this->publish(affectedUser: $affectedUser, entry: [$subject, $base + $extra]);
			}
		}
	}//end publishChange()

	/**
	 * The entries a change stands for: subject, extra parameters and audience.
	 *
	 * The change holds the project now (or when deleted), the project before an
	 * update (null on create or delete), and whether it was deleted.
	 *
	 * @param array{data: array<string, mixed>, old: array<string, mixed>|null, deleted: bool} $change The change
	 *
	 * @return list<array{0: string, 1: array<string, string>, 2: list<string>}>
	 *
	 * @spec openspec/changes/project-events-in-activity/specs/task-collaboration/spec.md#requirement-project-events-are-published-to-nextcloud-activity
	 */
	public function entriesFor(array $change): array {
		$data   = $change['data'];
		$old    = $change['old'];
		$people = $this->peopleOf(data: $data);
		if ($change['deleted'] === true) {
			return [['project_deleted', [], $people]];
		}

		if ($old === null) {
			return [['project_created', [], $people]];
		}

		return array_merge(
			$this->archiveEntries(versions: ['data' => $data, 'old' => $old], people: $people),
			$this->memberEntries(versions: ['data' => $data, 'old' => $old], people: $people)
		);
	}//end entriesFor()

	/**
	 * The archived and restored entries of an update.
	 *
	 * @param array{data: array<string, mixed>, old: array<string, mixed>} $versions The project now and before
	 * @param list<string>                                                  $people   The audience
	 *
	 * @return list<array{0: string, 1: array<string, string>, 2: list<string>}>
	 */
	private function archiveEntries(array $versions, array $people): array {
		$wasArchived = $this->text(value: ($versions['old']['status'] ?? '')) === self::ARCHIVED;
		$isArchived = $this->text(value: ($versions['data']['status'] ?? '')) === self::ARCHIVED;
		if ($isArchived === true && $wasArchived === false) {
			return [['project_archived', [], $people]];
		}

		if ($isArchived === false && $wasArchived === true) {
			return [['project_restored', [], $people]];
		}

		return [];
	}//end archiveEntries()

	/**
	 * The member added and removed entries of an update.
	 *
	 * @param array{data: array<string, mixed>, old: array<string, mixed>} $versions The project now and before
	 * @param list<string>                                                  $people   The audience
	 *
	 * @return list<array{0: string, 1: array<string, string>, 2: list<string>}>
	 */
	private function memberEntries(array $versions, array $people): array {
		$entries = [];
		$before = $this->members(data: $versions['old']);
		$after = $this->members(data: $versions['data']);
		foreach (array_values(array_diff($after, $before)) as $added) {
			$entries[] = ['project_member_added', ['member' => $added], $people];
		}

		foreach (array_values(array_diff($before, $after)) as $removed) {
			$entries[] = ['project_member_removed', ['member' => $removed], array_merge($people, [$removed])];
		}

		return $entries;
	}//end memberEntries()

	/**
	 * Who belongs to the project: its owner, managers and members.
	 *
	 * @param array<string, mixed> $data The project
	 *
	 * @return list<string>
	 */
	private function peopleOf(array $data): array {
		$people = array_merge([$this->text(value: ($data['owner'] ?? ''))], $this->list(value: ($data['managers'] ?? [])), $this->members(data: $data));

		return array_values(array_unique(array_filter($people, static fn (string $uid): bool => $uid !== '')));
	}//end peopleOf()

	/**
	 * The project's members as user ids.
	 *
	 * @param array<string, mixed> $data The project
	 *
	 * @return list<string>
	 */
	private function members(array $data): array {
		return $this->list(value: ($data['members'] ?? []));
	}//end members()

	/**
	 * A list of user ids, without blanks or repeats.
	 *
	 * @param mixed $value The stored value
	 *
	 * @return list<string>
	 */
	private function list(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$out = [];
		foreach ($value as $item) {
			$uid = $this->text(value: $item);
			if ($uid !== '') {
				$out[$uid] = $uid;
			}
		}

		return array_values($out);
	}//end list()

	/**
	 * The audience without the person who made the change.
	 *
	 * @param list<string> $people The audience
	 * @param string       $actor  Who made the change
	 *
	 * @return list<string>
	 */
	private function without(array $people, string $actor): array {
		return array_values(array_unique(array_filter($people, static fn (string $uid): bool => $uid !== '' && $uid !== $actor)));
	}//end without()

	/**
	 * Publish one entry to one user.
	 *
	 * @param string                                   $affectedUser Whose stream it goes to
	 * @param array{0: string, 1: array<string, string>} $entry        The subject and its parameters
	 *
	 * @return void
	 */
	private function publish(string $affectedUser, array $entry): void {
		try {
			$this->activityManager->publish($this->activityEvent(affectedUser: $affectedUser, entry: $entry));
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: failed to publish project activity', ['exception' => $e->getMessage()]);
		}
	}//end publish()

	/**
	 * The activity event of one entry for one user.
	 *
	 * @param string                                   $affectedUser Whose stream it goes to
	 * @param array{0: string, 1: array<string, string>} $entry        The subject and its parameters
	 *
	 * @return IEvent
	 */
	private function activityEvent(string $affectedUser, array $entry): IEvent {
		[$subject, $params] = $entry;

		return $this->activityManager->generateEvent()
			->setApp(Application::APP_ID)
			->setType(self::ACTIVITY_TYPE)
			->setAuthor($params['actor'])
			->setTimestamp(time())
			->setSubject(subject: $subject, parameters: $params)
			->setObject(objectType: self::ACTIVITY_TYPE, objectId: 0, objectName: $params['title'])
			->setAffectedUser($affectedUser);
	}//end activityEvent()

	/**
	 * The object, its data before an update, and whether it was deleted.
	 *
	 * @param Event $event The event
	 *
	 * @return array{0: object|null, 1: array<string, mixed>|null, 2: bool}
	 */
	private function changeOf(Event $event): array {
		if ($event instanceof ObjectCreatedEvent === true) {
			return [$event->getObject(), null, false];
		}

		if ($event instanceof ObjectUpdatedEvent === true) {
			return [$event->getNewObject(), self::dataBefore(event: $event), false];
		}

		if ($event instanceof ObjectDeletedEvent === true) {
			return [$event->getObject(), null, true];
		}

		return [null, null, false];
	}//end changeOf()

	/**
	 * The object's data before an update, empty when the event carries none.
	 *
	 * @param ObjectUpdatedEvent $event The update event
	 *
	 * @return array<string, mixed>
	 */
	private static function dataBefore(ObjectUpdatedEvent $event): array {
		$old = $event->getOldObject()?->getObject();

		if (is_array($old) === false) {
			return [];
		}

		return $old;
	}//end dataBefore()

	/**
	 * The signed-in user, or '' for a system write.
	 *
	 * @return string
	 */
	private function currentActor(): string {
		return (string) ($this->userSession->getUser()?->getUID() ?? '');
	}//end currentActor()

	/**
	 * A scalar as text; anything else is ''.
	 *
	 * @param mixed $value The value
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_scalar($value) === true) {
			return trim((string) $value);
		}

		return '';
	}//end text()
}//end class
