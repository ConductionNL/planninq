<?php

/**
 * ProjectRoles tests.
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

use OCA\Planninq\Service\ProjectRoles;
use PHPUnit\Framework\TestCase;

/**
 * Who writes to and who is named on a project.
 */
class ProjectRolesTest extends TestCase {

	/**
	 * An empty uid writes nothing and holds nothing, even when a list holds ''.
	 *
	 * @return void
	 */
	public function testAnEmptyUidHasNoRole(): void {
		$project = ['owner' => '', 'members' => [''], 'memberGroups' => ['staff']];

		$this->assertFalse((new ProjectRoles())->mayWrite(project: $project, uid: '', groupIds: ['staff']));
		$this->assertFalse((new ProjectRoles())->holdsUser(project: $project, uid: ''));
	}//end testAnEmptyUidHasNoRole()

	/**
	 * Only the owner and the managers, members and viewers are held by the project.
	 *
	 * @return void
	 */
	public function testHoldsUserReadsTheOwnerAndThePeopleLists(): void {
		$project = ['owner' => 'olga', 'managers' => ['mia'], 'members' => ['mo'], 'viewers' => ['vera'], 'memberGroups' => ['staff']];
		$roles   = new ProjectRoles();

		$this->assertTrue($roles->holdsUser(project: $project, uid: 'olga'));
		$this->assertTrue($roles->holdsUser(project: $project, uid: 'vera'));
		$this->assertFalse($roles->holdsUser(project: $project, uid: 'staff'));
		$this->assertFalse($roles->holdsUser(project: $project, uid: 'eve'));
	}//end testHoldsUserReadsTheOwnerAndThePeopleLists()
}//end class
