<?php

/**
 * ProjectActionSupport tests.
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

use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Service\OpenRegisterObjects;
use OCA\Planninq\Service\ProjectActionSupport;
use OCA\Planninq\Service\ProjectMembershipService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Who may act on a project: the caller, admins and owners.
 */
class ProjectActionSupportTest extends TestCase {

	/**
	 * The support for this caller.
	 *
	 * @param string|null $uid   The caller, null for none.
	 * @param bool        $admin Whether the caller is an admin.
	 *
	 * @return ProjectActionSupport
	 */
	private function support(?string $uid, bool $admin = false): ProjectActionSupport {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);
		$groups->method('getUserGroupIds')->willReturn([]);
		$membership = $this->createMock(ProjectMembershipService::class);
		$membership->method('objectData')->willReturn(['owner' => 'olga', 'members' => []]);
		$membership->expects($this->never())->method('childLists');

		return new ProjectActionSupport(membership: $membership, objects: $this->createMock(OpenRegisterObjects::class), userSession: $session, groupManager: $groups);
	}//end support()

	/**
	 * Without a session the caller is refused as not logged in.
	 *
	 * @return void
	 */
	public function testNoCallerIsNotLoggedIn(): void {
		try {
			$this->support(uid: null)->caller();
			$this->fail('A missing session must be refused.');
		} catch (ProjectActionException $e) {
			$this->assertSame('planninq-not-logged-in', $e->getReason());
			$this->assertSame(401, $e->getStatus());
		}
	}//end testNoCallerIsNotLoggedIn()

	/**
	 * An admin writes to any project without being on its lists.
	 *
	 * @return void
	 */
	public function testAnAdminWritesWithoutMembership(): void {
		$this->support(uid: 'root', admin: true)->assertWrites(projectId: 'p-1');

		$this->addToAssertionCount(1);
	}//end testAnAdminWritesWithoutMembership()

	/**
	 * The owner by uid owns the project.
	 *
	 * @return void
	 */
	public function testTheOwnerOwnsTheProject(): void {
		$olga = $this->createMock(IUser::class);
		$olga->method('getUID')->willReturn('olga');

		$this->assertTrue($this->support(uid: 'olga')->ownsProject(project: ['owner' => 'olga'], user: $olga));
	}//end testTheOwnerOwnsTheProject()
}//end class
