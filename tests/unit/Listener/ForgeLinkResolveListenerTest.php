<?php

/**
 * ForgeLinkResolveListener: a forge link finds its task by key, gets its
 * project from the task, and is refused for an unknown key or a repeat.
 *
 * Real ProjectMembershipService and TaskScopeResolver over the in-memory
 * ObjectService; every accepted payload is validated against the real
 * forgeLink fragment of lib/Settings/planninq_register.json.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-09-30-integration-code-forge-links/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Listener;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';
require_once __DIR__ . '/../Support/MembershipFixture.php';
require_once __DIR__ . '/../Support/RegisterSchemaValidation.php';

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\Planninq\Listener\ForgeLinkResolveListener;
use OCA\Planninq\Listener\ProjectMemberAccessListener;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use OCA\Planninq\Tests\Unit\Support\RegisterSchemaValidation;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * @spec openspec/changes/archive/2026-09-30-integration-code-forge-links/tasks.md#task-1.2
 */
class ForgeLinkResolveListenerTest extends TestCase {
	use MembershipFixture;
	use RegisterSchemaValidation;

	private const LINK = [
		'taskKey'    => 'vc-12',
		'kind'       => 'mergeRequest',
		'url'        => 'https://github.com/acme/portal/pull/42',
		'title'      => 'VC-12 fix printer driver',
		'repository' => 'acme/portal',
		'externalId' => 'github:acme/portal#42',
		'state'      => 'open',
		'author'     => 'octocat',
		'occurredAt' => '2026-09-30T10:00:00+00:00',
		'source'     => 'integriq',
	];

	protected function setUp(): void {
		parent::setUp();

		$this->objects = new InMemoryObjectService();
		$this->objects->seed('project', '00000000-0000-4000-8000-0000000000a1', ['title' => 'A', 'key' => 'VC', 'members' => ['alice'], 'owner' => 'carol']);
		$this->objects->seed('project', '00000000-0000-4000-8000-0000000000b1', ['title' => 'B', 'key' => 'OPS', 'members' => ['dave'], 'owner' => 'dave']);
		$this->objects->seed('task', '00000000-0000-4000-8000-000000000012', ['title' => 'Printer driver', 'key' => 'VC-12', 'project' => '00000000-0000-4000-8000-0000000000a1']);
		$this->objects->seed('task', '00000000-0000-4000-8000-0000000000c1', ['title' => 'Backups', 'key' => 'OPS-1', 'project' => '00000000-0000-4000-8000-0000000000b1']);
	}//end setUp()

	private function listener(string $actor = ''): ForgeLinkResolveListener {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($actor);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($actor === '' ? null : $user);

		return new ForgeLinkResolveListener(
			forgeLinks: $this->forgeLinkService(),
			scopeResolver: $this->scopeResolver(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			userSession: $session
		);
	}//end listener()

	private function link(array $data): ObjectEntity {
		return InMemoryObjectService::entity(uuid: 'fl-1', data: $data, register: '1', schema: $this->schemaId(slug: 'forgeLink'));
	}//end link()

	public function testKeyResolvesTaskAndProject(): void {
		$event = new ObjectCreatingEvent($this->link(data: self::LINK));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame(['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'taskKey' => 'VC-12', 'source' => 'integriq'], $event->getModifiedData());
		self::assertSame([], $this->registerSchemaErrors(slug: 'forgeLink', payload: array_merge(self::LINK, $event->getModifiedData())));
	}//end testKeyResolvesTaskAndProject()

	public function testUnknownKeyIsRejected(): void {
		$event = new ObjectCreatingEvent($this->link(data: ['taskKey' => 'ZZ-9'] + self::LINK));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(ForgeLinkResolveListener::ERROR_NO_TASK, ($event->getErrors()['code'] ?? null));
		self::assertSame([], $event->getModifiedData());
	}//end testUnknownKeyIsRejected()

	public function testDuplicateExternalIdIsRejected(): void {
		$this->objects->seed('forgeLink', 'fl-0', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'manual']);

		$event = new ObjectCreatingEvent($this->link(data: ['source' => 'manual'] + self::LINK));
		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(ForgeLinkResolveListener::ERROR_DUPLICATE, ($event->getErrors()['code'] ?? null));

		// The same forge id on another task is a link of its own.
		$other = new ObjectCreatingEvent($this->link(data: ['taskKey' => 'OPS-1', 'source' => 'manual'] + self::LINK));
		$this->listener()->handle($other);
		self::assertFalse($other->isPropagationStopped());
	}//end testDuplicateExternalIdIsRejected()

	public function testARefusedDuplicateChangesNothing(): void {
		$this->objects->seed('forgeLink', 'fl-0', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'manual']);

		$event = new ObjectCreatingEvent($this->link(data: ['source' => 'manual', 'externalId' => '  github:acme/portal#42 '] + self::LINK));
		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(ForgeLinkResolveListener::ERROR_DUPLICATE, ($event->getErrors()['code'] ?? null));
		self::assertSame([], $event->getModifiedData());
		self::assertArrayHasKey('fl-0', $this->objects->rows['forgeLink']);
	}//end testARefusedDuplicateChangesNothing()

	public function testOtherEventsAndOtherObjectsAreLeftAlone(): void {
		$deleting = new ObjectDeletingEvent($this->link(data: ['taskKey' => 'ZZ-9'] + self::LINK));
		$this->listener()->handle($deleting);
		self::assertFalse($deleting->isPropagationStopped());

		$task  = InMemoryObjectService::entity(uuid: 't-9', data: ['title' => 'Not a link', 'taskKey' => 'ZZ-9'], register: '1', schema: $this->schemaId(slug: 'task'));
		$event = new ObjectCreatingEvent($task);
		$this->listener()->handle($event);
		self::assertFalse($event->isPropagationStopped());
		self::assertSame([], $event->getModifiedData());
	}//end testOtherEventsAndOtherObjectsAreLeftAlone()

	public function testManualLinkGetsProjectFromTask(): void {
		$manual = ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000b1', 'kind' => 'link', 'url' => 'https://example.org/notes'];
		$event  = new ObjectCreatingEvent($this->link(data: $manual));

		$this->listener()->handle($event);

		self::assertSame(['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'taskKey' => 'VC-12', 'source' => 'manual'], $event->getModifiedData());
		self::assertSame([], $this->registerSchemaErrors(slug: 'forgeLink', payload: array_merge($manual, $event->getModifiedData())));
	}//end testManualLinkGetsProjectFromTask()

	/**
	 * The membership gate reads the project from the task too, so a link
	 * claiming the caller's own project cannot land on another project's task.
	 */
	public function testMemberGateUsesTheTasksProjectNotTheSentOne(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('dave');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$gate = new ProjectMemberAccessListener(
			membership: $this->membershipService(),
			scopeResolver: $this->scopeResolver(),
			userSession: $session,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$event = new ObjectCreatingEvent($this->link(data: ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000b1', 'url' => 'https://example.org/x']));
		$gate->handle($event);

		self::assertTrue($event->isPropagationStopped(), 'dave is no member of proj-a, the project of VC-12');
	}//end testMemberGateUsesTheTasksProjectNotTheSentOne()
	/**
	 * Integriq hands over the forge text; planninq finds the key in it.
	 */
	public function testKeyInForgeTextResolves(): void {
		$event = new ObjectCreatingEvent($this->link(data: ['taskKey' => 'Merge branch feature/vc-12-printer (see SHA-256 notes)'] + self::LINK));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame(['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'taskKey' => 'VC-12', 'source' => 'integriq'], $event->getModifiedData());
	}//end testKeyInForgeTextResolves()

	/**
	 * A later event about the same merge request replaces the integration's
	 * link, so its state follows the forge and no second link appears.
	 */
	public function testLaterIntegriqEventReplacesTheLink(): void {
		$this->objects->seed('forgeLink', 'fl-0', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'state' => 'open', 'source' => 'integriq']);

		$event = new ObjectCreatingEvent($this->link(data: ['state' => 'merged'] + self::LINK));
		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		$links = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: 'planninq', schema: 'forgeLink'),
			filters: ['externalId' => 'github:acme/portal#42']
		);
		self::assertSame(expected: [], actual: $links);
	}//end testLaterIntegriqEventReplacesTheLink()

	/**
	 * A member cannot add a link that claims to come from the integration: it is stored as their own, editable link.
	 */
	public function testAPersonsLinkIsAlwaysManual(): void {
		$event = new ObjectCreatingEvent($this->link(data: self::LINK));
		$this->listener(actor: 'alice')->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame('manual', $event->getModifiedData()['source'] ?? null);

		$stored = ['source' => 'manual', 'task' => '00000000-0000-4000-8000-000000000012'] + self::LINK;
		$update = new ObjectUpdatingEvent($this->link(data: ['source' => 'integriq'] + $stored), $this->link(data: $stored));
		$this->listener(actor: 'alice')->handle($update);
		self::assertSame('manual', $update->getModifiedData()['source'] ?? null, 'nor can a link be turned into one later');
	}//end testAPersonsLinkIsAlwaysManual()

	/**
	 * The integration's write, without a person behind it, keeps its source; so does a system operation.
	 */
	public function testTheIntegrationKeepsItsSource(): void {
		$event = new ObjectCreatingEvent($this->link(data: self::LINK));
		$this->listener()->handle($event);
		self::assertSame('integriq', $event->getModifiedData()['source'] ?? null);

		$system = new ObjectCreatingEvent($this->link(data: self::LINK));
		(new SystemOperationContext())->run(fn () => $this->listener(actor: 'alice')->handle($system));
		self::assertSame('integriq', $system->getModifiedData()['source'] ?? null);
	}//end testTheIntegrationKeepsItsSource()

	/**
	 * An integration repeat removes every earlier integration link to the same forge item, not only the first.
	 */
	public function testEveryEarlierIntegrationLinkIsReplaced(): void {
		foreach (['fl-a', 'fl-b'] as $id) {
			$this->objects->seed('forgeLink', $id, ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'integriq']);
		}

		$event = new ObjectCreatingEvent($this->link(data: ['state' => 'merged'] + self::LINK));
		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertArrayNotHasKey('fl-a', $this->objects->rows['forgeLink']);
		self::assertArrayNotHasKey('fl-b', $this->objects->rows['forgeLink']);
	}//end testEveryEarlierIntegrationLinkIsReplaced()

	/**
	 * A padded task id resolves, and the link stores the task's own id.
	 */
	public function testAPaddedTaskIdIsStoredTrimmed(): void {
		$manual = ['task' => '  00000000-0000-4000-8000-000000000012 ', 'kind' => 'link', 'url' => 'https://example.org/notes'];
		$event  = new ObjectCreatingEvent($this->link(data: $manual));

		$this->listener(actor: 'alice')->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame('00000000-0000-4000-8000-000000000012', $event->getModifiedData()['task'] ?? null);
	}//end testAPaddedTaskIdIsStoredTrimmed()

	/**
	 * A task found by another identifier than its uuid is stored by its uuid.
	 */
	public function testATaskFoundByAnotherIdentifierIsStoredByItsUuid(): void {
		$rows = $this->objects->rows;
		$this->objects = new class() extends InMemoryObjectService {
			public function find(
				int|string $id,
				?ObjectFindOptions $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?object {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$_render = $options?->render ?? true;
				$_audit = $options?->audit ?? true;
				$uuid = ['printer-driver' => '00000000-0000-4000-8000-000000000012'][(string)$id] ?? $id;
				return parent::find($uuid, $options, $_rbac, $_multitenancy);
			}
		};
		foreach ($rows as $table => $byId) {
			foreach ($byId as $uuid => $data) {
				$this->objects->seed($table, (string)$uuid, $data);
			}
		}

		$event = new ObjectCreatingEvent($this->link(data: ['task' => 'printer-driver', 'kind' => 'link', 'url' => 'https://example.org/notes']));
		$this->listener(actor: 'alice')->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame('00000000-0000-4000-8000-000000000012', $event->getModifiedData()['task'] ?? null);
	}//end testATaskFoundByAnotherIdentifierIsStoredByItsUuid()

	/**
	 * A task, project or key an earlier listener put in the modified data is replaced by the resolved ones.
	 */
	public function testEarlierModifiedDataCannotPointTheLinkElsewhere(): void {
		$event = new ObjectCreatingEvent($this->link(data: self::LINK));
		$event->setModifiedData(['task' => 'forged', 'project' => 'forged', 'taskKey' => 'ZZ-1', 'note' => 'kept']);

		$this->listener()->handle($event);

		self::assertSame('00000000-0000-4000-8000-000000000012', $event->getModifiedData()['task']);
		self::assertSame('00000000-0000-4000-8000-0000000000a1', $event->getModifiedData()['project']);
		self::assertSame('VC-12', $event->getModifiedData()['taskKey']);
		self::assertSame('kept', $event->getModifiedData()['note']);
	}//end testEarlierModifiedDataCannotPointTheLinkElsewhere()

	/**
	 * An update with no person behind it keeps the source it sends.
	 */
	public function testAnIntegrationUpdateKeepsTheSourceItSends(): void {
		$stored = ['source' => 'manual', 'task' => '00000000-0000-4000-8000-000000000012'] + self::LINK;
		$update = new ObjectUpdatingEvent($this->link(data: ['source' => 'integriq'] + $stored), $this->link(data: $stored));

		$this->listener()->handle($update);

		self::assertArrayNotHasKey('source', $update->getModifiedData());
	}//end testAnIntegrationUpdateKeepsTheSourceItSends()

	/**
	 * A padded forge id is stored trimmed, so a later link to the same item finds it.
	 */
	public function testAPaddedForgeIdIsStoredTrimmed(): void {
		$event = new ObjectCreatingEvent($this->link(data: ['externalId' => "  github:acme/portal#42\t"] + self::LINK));

		$this->listener()->handle($event);

		self::assertSame('github:acme/portal#42', $event->getModifiedData()['externalId'] ?? null);
	}//end testAPaddedForgeIdIsStoredTrimmed()

	/**
	 * An integration repeat replaces the integration's own link and keeps a link a person added by hand.
	 */
	public function testAnIntegrationRepeatKeepsAManualLink(): void {
		$this->objects->seed('forgeLink', 'fl-manual', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'manual']);
		$this->objects->seed('forgeLink', 'fl-sync', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'integriq']);

		$event = new ObjectCreatingEvent($this->link(data: ['state' => 'merged'] + self::LINK));
		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertArrayHasKey('fl-manual', $this->objects->rows['forgeLink']);
		self::assertArrayNotHasKey('fl-sync', $this->objects->rows['forgeLink']);
	}//end testAnIntegrationRepeatKeepsAManualLink()

	/**
	 * The resolved source always wins over a source an earlier listener put in the modified data.
	 */
	public function testTheResolvedSourceReplacesAnEarlierModifiedSource(): void {
		$event = new ObjectCreatingEvent($this->link(data: self::LINK));
		$event->setModifiedData(['source' => 'manual']);
		$this->listener()->handle($event);
		self::assertSame('integriq', $event->getModifiedData()['source'] ?? null);

		$person = new ObjectCreatingEvent($this->link(data: ['source' => 'manual'] + self::LINK));
		$person->setModifiedData(['source' => 'integriq']);
		$this->listener(actor: 'alice')->handle($person);
		self::assertSame('manual', $person->getModifiedData()['source'] ?? null);
	}//end testTheResolvedSourceReplacesAnEarlierModifiedSource()

	/**
	 * A person who sends the integration's source for a forge id already on the task is refused, and nothing is removed.
	 */
	public function testAPersonClaimingTheIntegrationSourceOnARepeatIsRefused(): void {
		$this->objects->seed('forgeLink', 'fl-sync', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'integriq']);

		$event = new ObjectCreatingEvent($this->link(data: ['source' => 'integriq'] + self::LINK));
		$this->listener(actor: 'alice')->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame(ForgeLinkResolveListener::ERROR_DUPLICATE, ($event->getErrors()['code'] ?? null));
		self::assertSame([], $event->getModifiedData());
		self::assertSame(['fl-sync'], array_keys($this->objects->rows['forgeLink']));
	}//end testAPersonClaimingTheIntegrationSourceOnARepeatIsRefused()

	/**
	 * An integration repeat removes only links whose source is the integration; a link without a source or with another one stays.
	 */
	public function testAnIntegrationRepeatRemovesOnlyItsOwnLinks(): void {
		$base = ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42'];
		$this->objects->seed('forgeLink', 'fl-nosource', $base);
		$this->objects->seed('forgeLink', 'fl-legacy', $base + ['source' => 'gitlab-sync']);
		$this->objects->seed('forgeLink', 'fl-sync', $base + ['source' => 'integriq']);

		$event = new ObjectCreatingEvent($this->link(data: ['state' => 'merged'] + self::LINK));
		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame(['fl-nosource', 'fl-legacy'], array_keys($this->objects->rows['forgeLink']));
	}//end testAnIntegrationRepeatRemovesOnlyItsOwnLinks()

	/**
	 * A forge id in another case is the same item: it is stored in canonical form and a person's repeat is refused.
	 */
	public function testACaseVariantOfAForgeIdIsTheSameItem(): void {
		$this->objects->seed('forgeLink', 'fl-sync', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => 'github:acme/portal#42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'integriq']);

		$person = new ObjectCreatingEvent($this->link(data: ['externalId' => ' GitHub:Acme/Portal#42', 'source' => 'manual'] + self::LINK));
		$this->listener(actor: 'alice')->handle($person);
		self::assertSame(ForgeLinkResolveListener::ERROR_DUPLICATE, ($person->getErrors()['code'] ?? null));
		self::assertArrayHasKey('fl-sync', $this->objects->rows['forgeLink']);

		$event = new ObjectCreatingEvent($this->link(data: ['externalId' => 'GitHub:Acme/Portal#42'] + self::LINK));
		$this->listener()->handle($event);
		self::assertFalse($event->isPropagationStopped());
		self::assertSame('github:acme/portal#42', $event->getModifiedData()['externalId'] ?? null);
		self::assertArrayNotHasKey('fl-sync', $this->objects->rows['forgeLink']);
	}//end testACaseVariantOfAForgeIdIsTheSameItem()

	/**
	 * A forge id already in canonical form is left out of the changes.
	 */
	public function testACanonicalForgeIdIsNotRewritten(): void {
		$event = new ObjectCreatingEvent($this->link(data: self::LINK));
		$this->listener()->handle($event);

		self::assertArrayNotHasKey('externalId', $event->getModifiedData());
	}//end testACanonicalForgeIdIsNotRewritten()

	/**
	 * A forge id that is not text is refused before anything is looked up or removed.
	 */
	public function testAForgeIdThatIsNotTextIsRefused(): void {
		$this->objects->seed('forgeLink', 'fl-sync', ['task' => '00000000-0000-4000-8000-000000000012', 'project' => '00000000-0000-4000-8000-0000000000a1', 'externalId' => '42', 'url' => 'https://github.com/acme/portal/pull/42', 'source' => 'integriq']);

		foreach ([42, ['github:acme/portal#42'], 4.2, true] as $sent) {
			$event = new ObjectCreatingEvent($this->link(data: ['externalId' => $sent] + self::LINK));
			$this->listener()->handle($event);

			self::assertTrue($event->isPropagationStopped(), var_export($sent, true));
			self::assertSame(ForgeLinkResolveListener::ERROR_INVALID_ID, ($event->getErrors()['code'] ?? null));
			self::assertSame([], $event->getModifiedData());
			self::assertArrayHasKey('fl-sync', $this->objects->rows['forgeLink']);
		}
	}//end testAForgeIdThatIsNotTextIsRefused()

	/**
	 * A link without a forge id gets none.
	 */
	public function testALinkWithoutAForgeIdGetsNone(): void {
		foreach ([null, ''] as $sent) {
			$data = self::LINK;
			unset($data['externalId']);
			if ($sent !== null) {
				$data['externalId'] = $sent;
			}

			$event = new ObjectCreatingEvent($this->link(data: $data));
			$this->listener(actor: 'alice')->handle($event);

			self::assertFalse($event->isPropagationStopped());
			self::assertArrayNotHasKey('externalId', $event->getModifiedData());
		}
	}//end testALinkWithoutAForgeIdGetsNone()
}//end class
