<?php

/**
 * Tests for IterationService: closing an iteration checks the caller, then
 * appends a versioned snapshot of its tasks at the server's time.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service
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

namespace OCA\Planninq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';
require_once __DIR__ . '/../Support/MembershipFixture.php';

use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Service\OpenRegisterObjects;
use OCA\Planninq\Service\IterationService;
use OCA\Planninq\Service\ProjectActionSupport;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/iterations/tasks.md#task-2.2
 */
class IterationServiceTest extends TestCase {
	use MembershipFixture;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = new InMemoryObjectService();
		$this->objects->seed('project', 'proj-a', ['title' => 'A', 'owner' => 'carol', 'members' => ['bob']]);
		$this->objects->seed('project', 'proj-b', ['title' => 'B', 'owner' => 'dave', 'members' => ['dave']]);
		$this->objects->seed('iteration', 'it-1', ['name' => 'Sprint 1', 'status' => 'active', 'project' => 'proj-a']);
		$this->objects->seed('task', 't-1', ['title' => 'Draft', 'status' => 'done', 'project' => 'proj-a', 'iteration' => 'it-1']);
		$this->objects->seed('task', 't-2', ['title' => 'Check', 'status' => 'cancelled', 'project' => 'proj-a', 'iteration' => 'it-1']);
		$this->objects->seed('task', 't-3', ['title' => 'Send', 'status' => 'open', 'project' => 'proj-a', 'iteration' => 'it-1']);
		$this->objects->seed('task', 't-4', ['title' => 'Later', 'status' => 'open', 'project' => 'proj-a']);
	}//end setUp()

	/**
	 * The service acting as the given user.
	 *
	 * @param string $actor The caller.
	 *
	 * @return IterationService
	 */
	private function service(string $actor): IterationService {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn($actor);
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('getUserGroupIds')->willReturn([]);
		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2027-01-15T17:00:00+00:00'));
		$apps = $this->createMock(type: IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);

		$support = new ProjectActionSupport(
			membership: $this->membershipService(),
			objects: new OpenRegisterObjects(appManager: $apps, container: $this->container()),
			userSession: $session,
			groupManager: $groups
		);

		return new IterationService(membership: $this->membershipService(), support: $support, timeFactory: $time);
	}//end service()

	/**
	 * Closing writes status closed and snapshot 1 with done and cancelled tasks counted as done.
	 */
	public function testClosingSnapshotsItsTasksAtTheServersTime(): void {
		$closed = $this->service(actor: 'bob')->close(iterationId: 'it-1');

		$stored = $this->objects->rows['iteration']['it-1'];
		self::assertSame('closed', $stored['status']);
		self::assertSame([['version' => 1, 'closedAt' => '2027-01-15T17:00:00+00:00', 'closedBy' => 'bob', 'done' => 2, 'total' => 3]], $stored['snapshots']);
		self::assertSame('closed', $closed['status']);
	}//end testClosingSnapshotsItsTasksAtTheServersTime()

	/**
	 * Reopening and closing again appends version 2 and keeps version 1.
	 */
	public function testClosingAgainAppendsTheNextVersion(): void {
		$this->service(actor: 'bob')->close(iterationId: 'it-1');
		$this->objects->rows['iteration']['it-1']['status'] = 'active';
		$this->objects->rows['task']['t-3']['status']       = 'done';

		$this->service(actor: 'bob')->close(iterationId: 'it-1');

		$snapshots = $this->objects->rows['iteration']['it-1']['snapshots'];
		self::assertSame([1, 2], array_column($snapshots, 'version'));
		self::assertSame([2, 3], array_column($snapshots, 'done'));
	}//end testClosingAgainAppendsTheNextVersion()

	/**
	 * An outsider is refused, and a closed iteration is not closed twice.
	 */
	public function testClosingRefusals(): void {
		$this->assertRefused(action: fn () => $this->service(actor: 'dave')->close(iterationId: 'it-1'), code: 'planninq-not-a-project-member', status: 403);
		self::assertSame('active', $this->objects->rows['iteration']['it-1']['status']);

		$this->service(actor: 'bob')->close(iterationId: 'it-1');
		$this->assertRefused(action: fn () => $this->service(actor: 'bob')->close(iterationId: 'it-1'), code: 'planninq-iteration-closed', status: 409);
		$this->assertRefused(action: fn () => $this->service(actor: 'bob')->close(iterationId: 'missing'), code: 'planninq-not-found', status: 404);
	}//end testClosingRefusals()

	/**
	 * Assert the action is refused with the given reason and status.
	 *
	 * @param callable $action The action.
	 * @param string   $code   The expected reason.
	 * @param int      $status The expected HTTP status.
	 *
	 * @return void
	 */
	private function assertRefused(callable $action, string $code, int $status): void {
		try {
			$action();
			self::fail('expected ' . $code);
		} catch (ProjectActionException $e) {
			self::assertSame($code, $e->getReason());
			self::assertSame($status, $e->getStatus());
		}
	}//end assertRefused()
}//end class
