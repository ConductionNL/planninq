<?php

/**
 * ProjectRulesService tests.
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

use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\ProjectRulesService;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The parent and reader rules of a project.
 */
class ProjectRulesServiceTest extends TestCase {

	/**
	 * The rules over projects by id.
	 *
	 * @param array<string,array<string,mixed>> $projects The projects.
	 *
	 * @return ProjectRulesService
	 */
	private function rules(array $projects = []): ProjectRulesService {
		$membership = $this->createMock(ProjectMembershipServiceInterface::class);
		$membership->method('objectData')->willReturnCallback(static fn (string $schema, string $id): ?array => ($projects[$id] ?? null));
		$membership->method('rows')->willReturn([]);
		$membership->method('normalise')->willReturnCallback(
			static fn (mixed $members): array => is_array($members) === true ? array_values(array_map('strval', $members)) : []
		);

		return new ProjectRulesService(membership: $membership, userSession: $this->createMock(IUserSession::class), groupManager: $this->createMock(IGroupManager::class));
	}//end rules()

	/**
	 * A project without a parent is never refused.
	 *
	 * @return void
	 */
	public function testNoParentIsNoRefusal(): void {
		$this->assertNull($this->rules()->refusal(projectId: 'p', parentId: ''));
	}//end testNoParentIsNoRefusal()

	/**
	 * A parent whose own parent, given as a reference object, is the project makes a cycle.
	 *
	 * @return void
	 */
	public function testAReferenceObjectInTheChainIsFollowed(): void {
		$rules = $this->rules(projects: ['par' => ['parent' => ['id' => 'p']], 'up' => ['parent' => ['@self' => ['id' => 'p']]]]);

		$this->assertSame(ProjectRulesService::CYCLE, $rules->refusal(projectId: 'p', parentId: 'par'));
		$this->assertSame(ProjectRulesService::CYCLE, $rules->refusal(projectId: 'p', parentId: 'up'));
		$this->assertNull($rules->refusal(projectId: 'q', parentId: 'par'));
	}//end testAReferenceObjectInTheChainIsFollowed()

	/**
	 * A project cannot be its own parent; a project being created cannot close a loop.
	 *
	 * @return void
	 */
	public function testAProjectIsNotItsOwnParent(): void {
		$rules = $this->rules(projects: ['par' => ['parent' => ['id' => 'p']]]);

		$this->assertSame(ProjectRulesService::CYCLE, $rules->refusal(projectId: 'p', parentId: 'p'));
		$this->assertNull($rules->refusal(projectId: '', parentId: 'par'));
	}//end testAProjectIsNotItsOwnParent()

	/**
	 * The owner and anyone on a reader list read a project; others do not.
	 *
	 * @return void
	 */
	public function testOwnersAndListedPeopleRead(): void {
		$rules   = $this->rules();
		$project = ['owner' => 'olga', 'members' => ['mo'], 'viewers' => ['vera'], 'viewerGroups' => ['auditors']];

		$this->assertTrue($rules->readableBy(project: $project, reader: ['uid' => 'olga', 'groupIds' => []]));
		$this->assertTrue($rules->readableBy(project: $project, reader: ['uid' => 'mo', 'groupIds' => []]));
		$this->assertTrue($rules->readableBy(project: $project, reader: ['uid' => 'vera', 'groupIds' => []]));
		$this->assertTrue($rules->readableBy(project: $project, reader: ['uid' => 'ann', 'groupIds' => ['auditors']]));
		$this->assertFalse($rules->readableBy(project: $project, reader: ['uid' => 'eve', 'groupIds' => ['staff']]));
		$this->assertFalse($rules->readableBy(project: ['owner' => ''], reader: ['uid' => '', 'groupIds' => []]));
	}//end testOwnersAndListedPeopleRead()

	/**
	 * A key no field defines is refused, unless it keeps the value already stored under it.
	 *
	 * @return void
	 */
	public function testAnUndefinedFieldIsRefusedUnlessItIsStoredUnchanged(): void {
		$rules = $this->rules();

		$this->assertSame('There is no project field "colour".', $rules->problem(values: ['colour' => 'red']));
		$this->assertNull($rules->problem(values: ['colour' => 'red'], stored: ['colour' => 'red']));
		$this->assertSame('There is no project field "colour".', $rules->problem(values: ['colour' => 'blue'], stored: ['colour' => 'red']));
		$this->assertSame('There is no project field "size".', $rules->problem(values: ['colour' => 'red', 'size' => 3], stored: ['colour' => 'red']));
	}//end testAnUndefinedFieldIsRefusedUnlessItIsStoredUnchanged()
}//end class
