<?php

/**
 * ProjectMembershipService tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';
require_once __DIR__ . '/../Support/MembershipFixture.php';

use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The edges of the project membership service: empty ids, malformed lists, references.
 */
class ProjectMembershipServiceTest extends TestCase {
	use MembershipFixture;

	private const PROJECT = '33333333-3333-4333-8333-333333333333';

	private const TASK = '44444444-4444-4444-8444-444444444444';

	/**
	 * A list field that is not a list counts as empty.
	 *
	 * @return void
	 */
	public function testAListFieldThatIsNoListCountsAsEmpty(): void {
		$lists = $this->membershipService()->childLists(project: ['owner' => 'olga', 'members' => 'bob', 'viewers' => 'eve']);

		$this->assertSame(expected: ['olga'], actual: $lists['members']);
		$this->assertSame(expected: [], actual: $lists['viewers']);
	}//end testAListFieldThatIsNoListCountsAsEmpty()

	/**
	 * Without a project id there are no members, no owner and nothing to sync.
	 *
	 * @return void
	 */
	public function testAnEmptyProjectIdResolvesToNothing(): void {
		$service = $this->membershipService();

		$this->assertNull(actual: $service->membersOfProject(projectId: ''));
		$this->assertNull(actual: $service->ownerOfProject(projectId: ''));
		$this->assertSame(expected: 0, actual: $service->syncProjectMembers(projectId: '', members: ['bob']));
		$this->assertSame(expected: [], actual: $this->objects->saves);
		$this->assertSame(expected: [], actual: $this->objects->searches);
	}//end testAnEmptyProjectIdResolvesToNothing()

	/**
	 * Without OpenRegister, reading rows is refused.
	 *
	 * @return void
	 */
	public function testRowsWithoutOpenRegisterAreRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'OpenRegister is not installed.');

		$this->membershipService(openRegisterInstalled: false)->rows(schema: 'task', filters: []);
	}//end testRowsWithoutOpenRegisterAreRefused()

	/**
	 * A project reference given as an object is read by its id, uuid, value or @self id.
	 *
	 * @return void
	 */
	public function testAnObjectReferenceIsReadByItsId(): void {
		$service = $this->membershipService();

		$this->assertSame(expected: self::PROJECT, actual: $service->projectIdFor(schemaSlug: 'task', data: ['project' => ['id' => ' ' . self::PROJECT . ' ']]));
		$this->assertSame(expected: self::PROJECT, actual: $service->projectIdFor(schemaSlug: 'risk', data: ['project' => ['@self' => ['id' => self::PROJECT]]]));
		$this->assertSame(expected: '', actual: $service->projectIdFor(schemaSlug: 'risk', data: ['project' => ['id' => 42]]));
	}//end testAnObjectReferenceIsReadByItsId()

	/**
	 * syncAll() leaves a dependency that already names its project alone, and backfills one that does not.
	 *
	 * @return void
	 */
	public function testSyncAllBackfillsOnlyDependenciesWithoutAProject(): void {
		$this->container();
		$this->objects->seed('task', self::TASK, ['title' => 'Draft', 'project' => self::PROJECT]);
		$this->objects->seed('dependency', 'd1', ['blocker' => self::TASK, 'blocked' => 'x', 'project' => self::PROJECT]);
		$this->objects->seed('dependency', 'd2', ['blocker' => self::TASK, 'blocked' => 'y']);

		$result = $this->membershipService()->syncAll();

		$this->assertSame(expected: ['projects' => 0, 'written' => 1], actual: $result);
		$this->assertCount(expectedCount: 1, haystack: $this->objects->saves);
		$this->assertSame(expected: 'd2', actual: $this->objects->saves[0]['uuid']);
		$this->assertSame(expected: self::PROJECT, actual: $this->objects->saves[0]['object']['project']);
	}//end testSyncAllBackfillsOnlyDependenciesWithoutAProject()

	/**
	 * A manager adds Carla: each of the project's twelve tasks lists her, and another project's task does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/project-membership/spec.md
	 */
	public function testANewMemberIsWrittenToEveryExistingTask(): void {
		$this->container();
		$old = ['anna', 'bram'];
		for ($i = 1; $i <= 12; $i++) {
			$this->objects->seed('task', 'task-' . $i, ['title' => 'Task ' . $i, 'project' => self::PROJECT, 'members' => $old]);
		}

		$this->objects->seed('task', 'elsewhere', ['title' => 'Elsewhere', 'project' => 'other-project', 'members' => ['dave']]);

		$written = $this->membershipService()->syncProjectMembers(projectId: self::PROJECT, members: ['anna', 'bram', 'carla']);

		$this->assertSame(expected: 12, actual: $written);
		for ($i = 1; $i <= 12; $i++) {
			$this->assertSame(expected: ['anna', 'bram', 'carla'], actual: $this->objects->rows['task']['task-' . $i]['members']);
		}

		$this->assertSame(expected: ['dave'], actual: $this->objects->rows['task']['elsewhere']['members']);
	}//end testANewMemberIsWrittenToEveryExistingTask()

	/**
	 * A new member is copied onto every object of the project, time entries of its tasks included.
	 *
	 * @return void
	 */
	public function testANewMemberIsCopiedToEveryObjectOfTheProject(): void {
		$this->container();
		$this->objects->seed('task', self::TASK, ['title' => 'Draft', 'project' => self::PROJECT, 'members' => ['anna', 'bram']]);
		$this->objects->seed('column', 'c1', ['title' => 'Todo', 'project' => self::PROJECT, 'members' => ['anna', 'bram']]);
		$this->objects->seed('plannedTimeEntry', 'e1', ['task' => self::TASK, 'members' => ['anna']]);
		$this->objects->seed('task', 'other', ['title' => 'Elsewhere', 'project' => 'another-project', 'members' => ['dora']]);

		$written = $this->membershipService()->syncProjectMembers(projectId: self::PROJECT, members: ['anna', 'bram', 'carla']);

		$this->assertSame(expected: 3, actual: $written);
		$this->assertSame(expected: ['anna', 'bram', 'carla'], actual: $this->objects->rows['task'][self::TASK]['members']);
		$this->assertSame(expected: ['anna', 'bram', 'carla'], actual: $this->objects->rows['column']['c1']['members']);
		$this->assertSame(expected: ['anna', 'bram', 'carla'], actual: $this->objects->rows['plannedTimeEntry']['e1']['members']);
		$this->assertSame(expected: ['dora'], actual: $this->objects->rows['task']['other']['members']);
	}//end testANewMemberIsCopiedToEveryObjectOfTheProject()

	/**
	 * An object whose list already matches is not written again, whatever the order or repeats of the new list.
	 *
	 * @return void
	 */
	public function testAnObjectInStepIsLeftAlone(): void {
		$this->container();
		$this->objects->seed('task', self::TASK, ['title' => 'Draft', 'project' => self::PROJECT, 'members' => ['anna', 'bram']]);
		$this->objects->seed('column', 'c1', ['title' => 'Todo', 'project' => self::PROJECT]);

		$written = $this->membershipService()->syncProjectMembers(projectId: self::PROJECT, members: ['bram', 'anna', 'anna', '']);

		$this->assertSame(expected: 1, actual: $written);
		$this->assertCount(expectedCount: 1, haystack: $this->objects->saves);
		$this->assertSame(expected: 'c1', actual: $this->objects->saves[0]['uuid']);
		$this->assertFalse(condition: $this->objects->saves[0]['_rbac']);
		$this->assertTrue(condition: $this->objects->saves[0]['silent']);
		$this->assertSame(expected: ['anna', 'bram'], actual: $this->objects->rows['column']['c1']['members']);
	}//end testAnObjectInStepIsLeftAlone()

	/**
	 * One object that refuses the write does not stop the others and is not counted.
	 *
	 * @return void
	 */
	public function testARefusedWriteDoesNotStopTheOthers(): void {
		$this->container();
		$this->objects->seed('task', self::TASK, ['title' => 'Draft', 'project' => self::PROJECT, 'members' => ['anna']]);
		$this->objects->seed('column', 'c1', ['title' => 'Todo', 'project' => self::PROJECT, 'members' => ['anna']]);
		$this->objects->failingSaves = [self::TASK];

		$written = $this->membershipService()->syncProjectMembers(projectId: self::PROJECT, members: ['anna', 'carla']);

		$this->assertSame(expected: 1, actual: $written);
		$this->assertSame(expected: ['anna'], actual: $this->objects->rows['task'][self::TASK]['members']);
		$this->assertSame(expected: ['anna', 'carla'], actual: $this->objects->rows['column']['c1']['members']);
	}//end testARefusedWriteDoesNotStopTheOthers()
}//end class
