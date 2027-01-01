<?php

/**
 * Unit tests for the project owner guard.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Controller
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Controller;

use OCA\Planninq\Controller\ProjectOwnerGuard;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins who the owner-or-admin guard lets through and the answer it gives the rest.
 */
#[CoversClass(\OCA\Planninq\Controller\ProjectOwnerGuard::class)]
class ProjectOwnerGuardTest extends TestCase {

	/**
	 * Build a guard over a project owner and an admin answer.
	 *
	 * @param string|null $owner   The project's owner, or null for none.
	 * @param bool        $isAdmin Whether the group manager calls the caller an admin.
	 *
	 * @return ProjectOwnerGuard The guard.
	 */
	private function guard(?string $owner, bool $isAdmin=false): ProjectOwnerGuard {
		$membership = $this->createMock(type: ProjectMembershipServiceInterface::class);
		$membership->method('ownerOfProject')->willReturn($owner);

		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);

		return new ProjectOwnerGuard(membership: $membership, groupManager: $groups);
	}//end guard()

	/**
	 * Build a signed-in user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser The user.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * Nobody signed in is answered with 401.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsUnauthorized(): void {
		$response = $this->guard(owner: 'alice')->refusal(user: null, projectId: 'p1');

		$this->assertNotNull(actual: $response);
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Authentication required.'], actual: $response->getData());
	}//end testNobodySignedInIsUnauthorized()

	/**
	 * A project without an owner is answered with 404, even for an admin.
	 *
	 * @return void
	 */
	public function testProjectWithoutOwnerIsNotFound(): void {
		$response = $this->guard(owner: null, isAdmin: true)->refusal(user: $this->user(uid: 'root'), projectId: 'p1');

		$this->assertNotNull(actual: $response);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Project not found.'], actual: $response->getData());
	}//end testProjectWithoutOwnerIsNotFound()

	/**
	 * The owner passes the guard.
	 *
	 * @return void
	 */
	public function testOwnerIsLetThrough(): void {
		$this->assertNull(actual: $this->guard(owner: 'alice')->refusal(user: $this->user(uid: 'alice'), projectId: 'p1'));
	}//end testOwnerIsLetThrough()

	/**
	 * An admin who is not the owner passes the guard.
	 *
	 * @return void
	 */
	public function testAdminIsLetThrough(): void {
		$this->assertNull(
			actual: $this->guard(owner: 'alice', isAdmin: true)->refusal(user: $this->user(uid: 'root'), projectId: 'p1')
		);
	}//end testAdminIsLetThrough()

	/**
	 * Anyone else is answered with 403 carrying the endpoint's own message.
	 *
	 * @return void
	 */
	public function testSomeoneElseIsForbiddenWithTheEndpointsMessage(): void {
		$guard = $this->guard(owner: 'alice');
		$caller = $this->user(uid: 'bob');

		$default = $guard->refusal(user: $caller, projectId: 'p1');
		$this->assertNotNull(actual: $default);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $default->getStatus());
		$this->assertSame(expected: ['error' => 'Only the project owner can do this.'], actual: $default->getData());

		$guard->forbiddenMessage = 'Only the project owner can import a plan.';
		$named = $guard->refusal(user: $caller, projectId: 'p1');
		$this->assertNotNull(actual: $named);
		$this->assertSame(expected: ['error' => 'Only the project owner can import a plan.'], actual: $named->getData());
	}//end testSomeoneElseIsForbiddenWithTheEndpointsMessage()
}//end class
