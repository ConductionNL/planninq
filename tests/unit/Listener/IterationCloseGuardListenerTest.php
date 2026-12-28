<?php

/**
 * Tests for IterationCloseGuardListener: a person's own write cannot close an
 * iteration or edit its snapshots; reopening and the close action pass.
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
require_once __DIR__ . '/../Support/MembershipFixture.php';

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\Lifecycle\KeepLifecycleStatesScope;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\Planninq\Listener\IterationCloseGuardListener;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/iterations/tasks.md#task-2.3
 */
class IterationCloseGuardListenerTest extends TestCase {
	use MembershipFixture;

	private const ITERATION = ['name' => 'Sprint 1', 'status' => 'active', 'project' => 'proj-a', 'snapshots' => []];

	private const SNAPSHOT = ['version' => 1, 'closedAt' => '2027-01-15T17:00:00+00:00', 'closedBy' => 'bob', 'done' => 3, 'total' => 5];

	protected function setUp(): void {
		parent::setUp();
		$this->objects = new InMemoryObjectService();
	}//end setUp()

	private function listener(string $actor = 'bob'): IterationCloseGuardListener {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn($actor);
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($actor === '' ? null : $user);

		return new IterationCloseGuardListener(scopeResolver: $this->scopeResolver(), userSession: $session);
	}//end listener()

	private function iteration(array $data): ObjectEntity {
		return InMemoryObjectService::entity(uuid: 'it-1', data: $data, register: '1', schema: $this->schemaId(slug: 'iteration'));
	}//end iteration()

	/**
	 * A person cannot close an iteration or forge a snapshot, on create or update.
	 */
	public function testAPersonCannotCloseByWritingTheIteration(): void {
		$forged = ['status' => 'closed', 'snapshots' => [self::SNAPSHOT]] + self::ITERATION;

		$create = new ObjectCreatingEvent($this->iteration(data: $forged));
		$this->listener()->handle($create);
		self::assertSame(['snapshots' => [], 'status' => 'planned'], $create->getModifiedData());

		$update = new ObjectUpdatingEvent($this->iteration(data: $forged), $this->iteration(data: self::ITERATION));
		$this->listener()->handle($update);
		self::assertSame(['snapshots' => [], 'status' => 'active'], $update->getModifiedData());

		$closed  = ['status' => 'closed', 'snapshots' => [self::SNAPSHOT]] + self::ITERATION;
		$rewrite = new ObjectUpdatingEvent($this->iteration(data: ['snapshots' => [['done' => 5] + self::SNAPSHOT]] + $closed), $this->iteration(data: $closed));
		$this->listener()->handle($rewrite);
		self::assertSame(['snapshots' => [self::SNAPSHOT]], $rewrite->getModifiedData());
	}//end testAPersonCannotCloseByWritingTheIteration()

	/**
	 * Renaming, reopening, and the close action's own system write pass.
	 */
	public function testOrdinaryEditsReopeningAndTheCloseActionPass(): void {
		$rename = new ObjectUpdatingEvent($this->iteration(data: ['name' => 'Sprint 1b'] + self::ITERATION), $this->iteration(data: self::ITERATION));
		$this->listener()->handle($rename);
		self::assertSame([], $rename->getModifiedData());

		$closed = ['status' => 'closed', 'snapshots' => [self::SNAPSHOT]] + self::ITERATION;
		$reopen = new ObjectUpdatingEvent($this->iteration(data: ['status' => 'active'] + $closed), $this->iteration(data: $closed));
		$this->listener()->handle($reopen);
		self::assertSame([], $reopen->getModifiedData());

		$close = new ObjectUpdatingEvent($this->iteration(data: $closed), $this->iteration(data: self::ITERATION));
		(new SystemOperationContext())->run(fn () => $this->listener()->handle($close));
		self::assertSame([], $close->getModifiedData());
	}//end testOrdinaryEditsReopeningAndTheCloseActionPass()

	/**
	 * Another schema's object with iteration-like fields is not touched.
	 */
	public function testAnotherSchemasObjectPasses(): void {
		$task  = InMemoryObjectService::entity(uuid: 'task-1', data: ['status' => 'closed', 'snapshots' => [self::SNAPSHOT]], register: '1', schema: $this->schemaId(slug: 'task'));
		$event = new ObjectCreatingEvent($task);

		$this->listener()->handle($event);

		self::assertSame([], $event->getModifiedData());
	}//end testAnotherSchemasObjectPasses()

	/**
	 * A write inside OpenRegister's historic-import scope stores a closed iteration as sent.
	 *
	 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.3
	 */
	public function testAnImportKeepsTheClosedState(): void {
		$closed = ['status' => 'closed', 'snapshots' => []] + self::ITERATION;

		$create = new ObjectCreatingEvent($this->iteration(data: $closed));
		KeepLifecycleStatesScope::run(fn () => $this->listener()->handle($create));
		self::assertSame([], $create->getModifiedData());

		$update = new ObjectUpdatingEvent($this->iteration(data: $closed), $this->iteration(data: self::ITERATION));
		KeepLifecycleStatesScope::run(fn () => $this->listener()->handle($update));
		self::assertSame([], $update->getModifiedData());

		$after = new ObjectCreatingEvent($this->iteration(data: $closed));
		$this->listener()->handle($after);
		self::assertSame('planned', $after->getModifiedData()['status'] ?? null, 'the scope has ended: a person is guarded again');
	}//end testAnImportKeepsTheClosedState()
}//end class
