<?php

/**
 * Tests for WorkItemKeyListener and WorkItemKeyService: project keys and readable task keys.
 *
 * Built on the real OpenRegister event classes (stubs with the same API), the
 * real ProjectMembershipService and TaskScopeResolver over an in-memory
 * ObjectService, and a locking provider with the ILockingProvider contract.
 * Every payload the listener writes is validated against the real register
 * schema fragment.
 *
 * @category Tests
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Listener;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';
require_once __DIR__ . '/../Support/InMemoryLockingProvider.php';
require_once __DIR__ . '/../Support/MembershipFixture.php';
require_once __DIR__ . '/../Support/RegisterSchemaValidation.php';
require_once __DIR__ . '/../Support/SyncIdentityFixture.php';

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\Lifecycle\KeepLifecycleStatesScope;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\Planninq\BackgroundJob\NumberProjectTasks;
use OCA\Planninq\Listener\WorkItemKeyListener;
use OCA\Planninq\Service\WorkItemKeyService;
use OCA\Planninq\Tests\Unit\Support\InMemoryLockingProvider;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use OCA\Planninq\Tests\Unit\Support\RegisterSchemaValidation;
use OCA\Planninq\Tests\Unit\Support\SyncIdentityFixture;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

class WorkItemKeyListenerTest extends TestCase {
	use MembershipFixture;
	use RegisterSchemaValidation;
	use SyncIdentityFixture;

	private const VERG = '11111111-1111-4111-8111-111111111111';
	private const OTHER = '22222222-2222-4222-8222-222222222222';
	private const HAND = '33333333-3333-4333-8333-333333333333';

	private InMemoryLockingProvider $locks;

	/**
	 * Jobs queued: [class, argument].
	 *
	 * @var array<int,array{0:mixed,1:mixed}>
	 */
	private array $queued = [];

	protected function setUp(): void {
		parent::setUp();
		$this->objects = new InMemoryObjectService();
		$this->locks   = new InMemoryLockingProvider();
		$this->objects->seed('project', self::VERG, ['title' => 'Vergunningen Centrum', 'status' => 'active', 'owner' => 'carol', 'members' => ['carol', 'bob'], 'key' => 'VERG', 'nextTaskNumber' => 42]);
		$this->objects->seed('project', self::OTHER, ['title' => 'Secret project', 'status' => 'active', 'owner' => 'zoe', 'members' => ['zoe'], 'key' => 'SECR']);
		$this->objects->seed('project', self::HAND, ['title' => 'Handhaving', 'status' => 'active', 'owner' => 'carol', 'members' => ['carol']]);
	}//end setUp()

	private function keys(): WorkItemKeyService {
		return new WorkItemKeyService(
			membership: $this->membershipService(),
			container: $this->container(),
			locking: $this->locks,
			logger: $this->createMock(type: LoggerInterface::class)
		);
	}//end keys()

	private function listener(string $actor = ''): WorkItemKeyListener {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn($actor);
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($actor === '' ? null : $user);
		$jobList = $this->createMock(type: IJobList::class);
		$jobList->method('add')->willReturnCallback(function ($job, $argument = null): void {
			$this->queued[] = [$job, $argument];
		});

		return new WorkItemKeyListener(
			keys: $this->keys(),
			scopeResolver: $this->scopeResolver(),
			jobList: $jobList,
			logger: $this->createMock(type: LoggerInterface::class),
			userSession: $session,
			importScope: $this->importScope()
		);
	}//end listener()

	private function entity(string $slug, string $uuid, array $data): ObjectEntity {
		return InMemoryObjectService::entity(uuid: $uuid, data: $data, register: '1', schema: $this->schemaId(slug: $slug));
	}//end entity()

	private function stored(string $slug, string $uuid): array {
		return (array)$this->objects->find(id: $uuid, options: new ObjectFindOptions(schema: $slug))->getObject();
	}//end stored()

	private function createTask(array $data, string $actor = ''): ObjectCreatingEvent {
		$event = new ObjectCreatingEvent($this->entity(slug: 'task', uuid: '', data: $data + ['title' => 'Check the zoning plan', 'status' => 'open']));
		$this->listener(actor: $actor)->handle($event);

		return $event;
	}//end createTask()

	/**
	 * Scenario "Numbered on create": the next number of the project, and the counter moves on.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testANewTaskGetsTheNextNumberOfItsProject(): void {
		$event = $this->createTask(data: ['project' => self::VERG]);

		self::assertSame('VERG-42', $event->getModifiedData()['key'] ?? null);
		self::assertSame(43, $this->stored(slug: 'project', uuid: self::VERG)['nextTaskNumber']);
		self::assertSame([], $this->locks->held, 'the lock is released');
		self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: ['title' => 'Check the zoning plan', 'status' => 'open', 'project' => self::VERG] + $event->getModifiedData()));
		self::assertSame([], $this->registerSchemaErrors(slug: 'project', payload: $this->stored(slug: 'project', uuid: self::VERG)));

		$save = end($this->objects->saves);
		self::assertFalse($save['_rbac']);
		self::assertTrue($save['silent'], 'the counter write raises no events');
	}//end testANewTaskGetsTheNextNumberOfItsProject()

	/**
	 * A project whose counter was never set starts after its highest key, so an imported VERG-41 is not reissued.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testACounterlessProjectStartsAfterItsHighestKey(): void {
		$this->objects->seed('project', self::VERG, ['title' => 'Vergunningen Centrum', 'status' => 'active', 'owner' => 'carol', 'members' => ['carol'], 'key' => 'VERG']);
		$this->objects->seed('task', 'a', ['title' => 'A', 'project' => self::VERG, 'key' => 'VERG-41']);
		$this->objects->seed('task', 'b', ['title' => 'B', 'project' => self::VERG, 'key' => 'PLX-99']);
		$this->objects->seed('task', 'c', ['title' => 'C', 'project' => self::OTHER, 'key' => 'VERG-500']);

		self::assertSame('VERG-42', $this->createTask(data: ['project' => self::VERG])->getModifiedData()['key'] ?? null);
	}//end testACounterlessProjectStartsAfterItsHighestKey()

	/**
	 * Scenario "An imported key is kept".
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testAnIncomingKeyIsKept(): void {
		$event = $this->createTask(data: ['project' => self::VERG, 'key' => 'PLX-7']);

		self::assertArrayNotHasKey('key', $event->getModifiedData());
		self::assertSame(42, $this->stored(slug: 'project', uuid: self::VERG)['nextTaskNumber'], 'no number used');
	}//end testAnIncomingKeyIsKept()

	/**
	 * A person cannot choose a task's key: a sent key, another project's
	 * included, is replaced by the next number of the task's own project.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testAKeySentByAPersonIsReplaced(): void {
		$event = $this->createTask(data: ['project' => self::VERG, 'key' => 'SECR-57'], actor: 'bob');
		self::assertSame('VERG-42', $event->getModifiedData()['key'] ?? null);

		$keyless = $this->createTask(data: ['project' => self::HAND, 'key' => 'SECR-58'], actor: 'carol');
		self::assertArrayHasKey('key', $keyless->getModifiedData());
		self::assertNull($keyless->getModifiedData()['key'], 'a project without a key gives none');
	}//end testAKeySentByAPersonIsReplaced()

	/**
	 * An update by a person keeps the stored key, also when it sends another project's key or none.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testAnUpdateKeepsTheTaskKey(): void {
		$stored = ['title' => 'Check the zoning plan', 'status' => 'open', 'project' => self::VERG, 'key' => 'VERG-7'];
		foreach (['another project' => 'SECR-57', 'nulled' => null] as $case => $key) {
			$event = new ObjectUpdatingEvent($this->entity(slug: 'task', uuid: 't-7', data: ['key' => $key] + $stored), $this->entity(slug: 'task', uuid: 't-7', data: $stored));
			$this->listener(actor: 'bob')->handle($event);
			self::assertSame('VERG-7', $event->getModifiedData()['key'] ?? null, $case);
		}

		$unchanged = new ObjectUpdatingEvent($this->entity(slug: 'task', uuid: 't-7', data: ['title' => 'Done'] + $stored), $this->entity(slug: 'task', uuid: 't-7', data: $stored));
		$this->listener(actor: 'bob')->handle($unchanged);
		self::assertSame([], $unchanged->getModifiedData());
	}//end testAnUpdateKeepsTheTaskKey()

	/**
	 * A task in a project without a key gets no key.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testAProjectWithoutAKeyNumbersNothing(): void {
		self::assertArrayNotHasKey('key', $this->createTask(data: ['project' => self::HAND])->getModifiedData());
	}//end testAProjectWithoutAKeyNumbersNothing()

	/**
	 * Scenario "Two members create at the same moment": the second waits for the lock and gets the next number.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testTwoCreatesOnOneCounterGetDifferentKeys(): void {
		$first = $this->createTask(data: ['project' => self::VERG]);

		// The second create finds the lock held by the other request twice, then gets it.
		$this->locks->holdFor(path: WorkItemKeyService::LOCK_PREFIX . self::VERG, attempts: 2);
		$second = $this->createTask(data: ['project' => self::VERG]);

		self::assertSame('VERG-42', $first->getModifiedData()['key']);
		self::assertSame('VERG-43', $second->getModifiedData()['key']);
		self::assertSame(44, $this->stored(slug: 'project', uuid: self::VERG)['nextTaskNumber']);
		self::assertCount(4, $this->locks->attempts, 'one attempt, then two refused and one granted');
	}//end testTwoCreatesOnOneCounterGetDifferentKeys()

	/**
	 * A lock that never comes free fails the create rather than risk a duplicate key.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testALockThatStaysHeldRefusesTheCreate(): void {
		$this->locks->holdFor(path: WorkItemKeyService::LOCK_PREFIX . self::VERG, attempts: -1);
		$event = $this->createTask(data: ['project' => self::VERG]);

		self::assertSame(WorkItemKeyListener::ERROR_BUSY, $event->getErrors()['code'] ?? null);
		self::assertTrue($event->isPropagationStopped());
		self::assertSame(42, $this->stored(slug: 'project', uuid: self::VERG)['nextTaskNumber']);
	}//end testALockThatStaysHeldRefusesTheCreate()

	/**
	 * Scenario "A used key is refused": the message names no project.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.2
	 */
	public function testAKeyAnotherProjectUsesIsRefused(): void {
		$event = new ObjectCreatingEvent($this->entity(slug: 'project', uuid: '', data: ['title' => 'Another', 'status' => 'active', 'key' => 'secr']));
		$this->listener()->handle($event);

		self::assertSame(WorkItemKeyListener::ERROR_USED, $event->getErrors()['code'] ?? null);
		self::assertSame('This key is already used by another project.', $event->getErrors()['message']);
		self::assertStringNotContainsString('Secret', json_encode($event->getErrors()));
		self::assertTrue($event->isPropagationStopped());
	}//end testAKeyAnotherProjectUsesIsRefused()

	/**
	 * A key must be 2 to 10 letters and digits starting with a letter; it is stored uppercase.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.2
	 */
	public function testTheKeyFormatIsCheckedAndStoredUppercase(): void {
		foreach (['1AB', 'A', 'TOOLONGKEY1', 'VE-RG'] as $bad) {
			$event = new ObjectCreatingEvent($this->entity(slug: 'project', uuid: '', data: ['title' => 'X', 'status' => 'active', 'key' => $bad]));
			$this->listener()->handle($event);
			self::assertSame(WorkItemKeyListener::ERROR_FORMAT, $event->getErrors()['code'] ?? null, $bad);
		}

		$event = new ObjectCreatingEvent($this->entity(slug: 'project', uuid: '', data: ['title' => 'X', 'status' => 'active', 'key' => ' verg2 ']));
		$this->listener()->handle($event);
		self::assertSame([], $event->getErrors());
		self::assertSame('VERG2', $event->getModifiedData()['key']);
	}//end testTheKeyFormatIsCheckedAndStoredUppercase()

	/**
	 * Once tasks carry the key it stays; before that the owner may still change it.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.3
	 */
	public function testTheKeyIsFixedOnceTasksCarryIt(): void {
		$old   = $this->stored(slug: 'project', uuid: self::VERG);
		$event = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::VERG, data: ['key' => 'VRG'] + $old),
			$this->entity(slug: 'project', uuid: self::VERG, data: $old)
		);
		$this->listener()->handle($event);
		self::assertSame(WorkItemKeyListener::ERROR_FIXED, $event->getErrors()['code'] ?? null);

		$fresh = ['key' => 'NEW'] + $this->stored(slug: 'project', uuid: self::OTHER);
		$event = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::OTHER, data: ['key' => 'SEC'] + $fresh),
			$this->entity(slug: 'project', uuid: self::OTHER, data: $fresh)
		);
		$this->listener()->handle($event);
		self::assertSame([], $event->getErrors(), 'no task numbered yet, so the key may change');

		$same = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::VERG, data: ['key' => 'VERG', 'title' => 'Renamed'] + $old),
			$this->entity(slug: 'project', uuid: self::VERG, data: $old)
		);
		$this->listener()->handle($same);
		self::assertSame([], $same->getErrors(), 'keeping the key is not a change, and not a clash with itself');

		$without = $old;
		unset($without['key']);
		$omitted = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::VERG, data: ['title' => 'Renamed'] + $without),
			$this->entity(slug: 'project', uuid: self::VERG, data: $old)
		);
		$this->listener()->handle($omitted);
		self::assertSame([], $omitted->getErrors(), 'a write that leaves the key out is not a change');
		self::assertSame('VERG', $omitted->getModifiedData()['key'], 'and the stored key is kept');

		$cleared = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::VERG, data: ['key' => null] + $old),
			$this->entity(slug: 'project', uuid: self::VERG, data: $old)
		);
		$this->listener()->handle($cleared);
		self::assertSame([], $cleared->getErrors(), 'a PUT fills an unsent key with null: not a refusal');
		self::assertSame('VERG', $cleared->getModifiedData()['key'], 'the key of a numbered project is kept');
	}//end testTheKeyIsFixedOnceTasksCarryIt()

	/**
	 * A client cannot rewind the counter; only the system write moves it.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.1
	 */
	public function testAClientCannotWriteTheCounter(): void {
		$old   = $this->stored(slug: 'project', uuid: self::VERG);
		$event = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::VERG, data: ['nextTaskNumber' => 1] + $old),
			$this->entity(slug: 'project', uuid: self::VERG, data: $old)
		);
		$this->listener()->handle($event);
		self::assertSame(42, $event->getModifiedData()['nextTaskNumber']);

		$create = new ObjectCreatingEvent($this->entity(slug: 'project', uuid: '', data: ['title' => 'X', 'status' => 'active', 'nextTaskNumber' => 99]));
		$this->listener()->handle($create);
		self::assertNull($create->getModifiedData()['nextTaskNumber']);

		$system = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::VERG, data: ['nextTaskNumber' => 50] + $old),
			$this->entity(slug: 'project', uuid: self::VERG, data: $old)
		);
		(new SystemOperationContext())->run(fn () => $this->listener()->handle($system));
		self::assertSame([], $system->getModifiedData());
	}//end testAClientCannotWriteTheCounter()

	/**
	 * Scenario "Number an existing project": setting the first key queues the numbering job.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.3
	 */
	public function testTheFirstKeyQueuesTheNumberingOfExistingTasks(): void {
		$old   = $this->stored(slug: 'project', uuid: self::HAND);
		$event = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::HAND, data: ['key' => 'HAND'] + $old),
			$this->entity(slug: 'project', uuid: self::HAND, data: $old)
		);
		$this->listener()->handle($event);

		self::assertSame([], $event->getErrors());
		self::assertSame([[NumberProjectTasks::class, ['project' => self::HAND]]], $this->queued);
	}//end testTheFirstKeyQueuesTheNumberingOfExistingTasks()

	/**
	 * Scenario "Number an existing project": the job numbers keyless tasks in creation order and leaves keyed ones.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.3
	 */
	public function testTheJobNumbersTheKeylessTasksInOrder(): void {
		$this->objects->seed('project', self::HAND, ['title' => 'Handhaving', 'status' => 'active', 'owner' => 'carol', 'members' => ['carol'], 'key' => 'HAND']);
		$this->objects->seed('task', 't1', ['title' => 'First', 'status' => 'open', 'project' => self::HAND]);
		$this->objects->seed('task', 't2', ['title' => 'Second', 'status' => 'open', 'project' => self::HAND, 'key' => 'OLD-3']);
		$this->objects->seed('task', 't3', ['title' => 'Third', 'status' => 'open', 'project' => self::HAND]);
		$this->objects->seed('task', 't4', ['title' => 'Fourth', 'status' => 'done', 'project' => self::HAND]);
		$this->objects->seed('task', 'x', ['title' => 'Elsewhere', 'status' => 'open', 'project' => self::VERG]);

		$job = new NumberProjectTasks(time: $this->createMock(type: ITimeFactory::class), keys: $this->keys());
		$job->numberProject(argument: ['project' => self::HAND]);

		self::assertSame('HAND-1', $this->stored(slug: 'task', uuid: 't1')['key']);
		self::assertSame('OLD-3', $this->stored(slug: 'task', uuid: 't2')['key']);
		self::assertSame('HAND-2', $this->stored(slug: 'task', uuid: 't3')['key']);
		self::assertSame('HAND-3', $this->stored(slug: 'task', uuid: 't4')['key']);
		self::assertArrayNotHasKey('key', $this->stored(slug: 'task', uuid: 'x'));
		self::assertSame(4, $this->stored(slug: 'project', uuid: self::HAND)['nextTaskNumber']);
		self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: $this->stored(slug: 'task', uuid: 't1')));

		$job->numberProject(argument: ['project' => self::HAND]);
		self::assertSame('HAND-1', $this->stored(slug: 'task', uuid: 't1')['key'], 'a second run renumbers nothing');
		self::assertSame(4, $this->stored(slug: 'project', uuid: self::HAND)['nextTaskNumber']);
	}//end testTheJobNumbersTheKeylessTasksInOrder()

	/**
	 * Two portal reports in a row get two numbers. The portal writes as an app,
	 * and OpenRegister then evaluates the write as anonymous: its system scope
	 * reads as inactive, also for the counter write nested inside. The project
	 * guard put the old counter back and both reports became the same key
	 * (SRV-2 twice on Mijn Zuidwaard, 4 Dec).
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function testTwoCreatesWhileTheSystemScopeReadsInactiveGetDifferentKeys(): void {
		$listener = $this->listener();
		$this->objects->beforeSave = function (string $schema, string $uuid, array $object) use ($listener): array {
			if ($schema !== 'project') {
				return $object;
			}

			$event = new ObjectUpdatingEvent(
				$this->entity(slug: 'project', uuid: $uuid, data: $object),
				$this->entity(slug: 'project', uuid: $uuid, data: $this->stored(slug: 'project', uuid: $uuid))
			);
			$this->withoutSystemScope(operation: fn () => $listener->handle($event));

			return array_merge($object, $event->getModifiedData());
		};

		$first  = new ObjectCreatingEvent($this->entity(slug: 'task', uuid: '', data: ['project' => self::VERG, 'title' => 'Fault one', 'status' => 'open']));
		$second = new ObjectCreatingEvent($this->entity(slug: 'task', uuid: '', data: ['project' => self::VERG, 'title' => 'Fault two', 'status' => 'open']));
		$this->withoutSystemScope(operation: fn () => $listener->handle($first));
		$this->withoutSystemScope(operation: fn () => $listener->handle($second));

		self::assertSame('VERG-42', $first->getModifiedData()['key']);
		self::assertSame('VERG-43', $second->getModifiedData()['key']);
		self::assertSame(44, $this->stored(slug: 'project', uuid: self::VERG)['nextTaskNumber']);

		// A person's write to the same project still cannot move the counter.
		$old    = $this->stored(slug: 'project', uuid: self::VERG);
		$rewind = new ObjectUpdatingEvent(
			$this->entity(slug: 'project', uuid: self::VERG, data: ['nextTaskNumber' => 1] + $old),
			$this->entity(slug: 'project', uuid: self::VERG, data: $old)
		);
		$this->withoutSystemScope(operation: fn () => $listener->handle($rewind));
		self::assertSame(44, $rewind->getModifiedData()['nextTaskNumber']);
	}//end testTwoCreatesWhileTheSystemScopeReadsInactiveGetDifferentKeys()

	/**
	 * Run an operation with the system scope reading as inactive, even inside
	 * (new SystemOperationContext())->run(), as OpenRegister's anonymous evaluation makes it.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return void
	 */
	private function withoutSystemScope(callable $operation): void {
		$depth = new \ReflectionProperty(SystemOperationContext::class, 'depth');
		$saved = $depth->getValue();
		$depth->setValue(null, 0);
		try {
			$operation();
		} finally {
			$depth->setValue(null, $saved);
		}
	}//end withoutSystemScope()

	/**
	 * The sync account's write inside the import scope keeps the sent key and uses no number.
	 *
	 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.3
	 */
	public function testASyncAccountsImportKeepsTheSentKey(): void {
		$event = null;
		KeepLifecycleStatesScope::run(function () use (&$event): void {
			$event = $this->createTask(data: ['project' => self::VERG, 'key' => 'CON-42'], actor: 'integriq');
		});

		self::assertArrayNotHasKey('key', $event->getModifiedData());
		self::assertSame(42, $this->stored(slug: 'project', uuid: self::VERG)['nextTaskNumber'], 'no number used');
	}//end testASyncAccountsImportKeepsTheSentKey()

	/**
	 * A person who is not in the sync group gets the project's next key, import scope or not.
	 *
	 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.3
	 */
	public function testAPersonsImportStillGetsTheNextKey(): void {
		$event = null;
		KeepLifecycleStatesScope::run(function () use (&$event): void {
			$event = $this->createTask(data: ['project' => self::VERG, 'key' => 'CON-42'], actor: 'bob');
		});
		self::assertSame('VERG-42', $event->getModifiedData()['key'] ?? null);

		$plain = $this->createTask(data: ['project' => self::VERG, 'key' => 'CON-43'], actor: 'bob');
		self::assertSame('VERG-43', $plain->getModifiedData()['key'] ?? null);
	}//end testAPersonsImportStillGetsTheNextKey()
}//end class
