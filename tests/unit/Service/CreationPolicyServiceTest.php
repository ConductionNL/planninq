<?php

/**
 * CreationPolicyService tests.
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

use OCA\Planninq\Service\CreationPolicyService;
use OCA\Planninq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Service\CreationPolicyService::class)]
class CreationPolicyServiceTest extends TestCase {

	/**
	 * The policy over these stored values, without a session.
	 *
	 * @param array<string,string> $values The app config values by key.
	 *
	 * @return CreationPolicyService
	 */
	private function signedOut(array $values): CreationPolicyService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isInGroup');

		return new CreationPolicyService(appConfig: $config, groupManager: $groups, userSession: $session);
	}//end signedOut()

	/**
	 * Under the groups policy nobody without a session creates.
	 *
	 * @return void
	 */
	public function testWithoutASessionNobodyCreatesUnderTheGroupsPolicy(): void {
		$policy = $this->signedOut(values: ['allow_project_creation' => 'groups', SettingsService::CREATION_GROUPS_KEY => '["planners"]']);

		$this->assertFalse($policy->canCreate());
		$this->assertSame(['planners'], $policy->reviewerGroups());
	}//end testWithoutASessionNobodyCreatesUnderTheGroupsPolicy()

	/**
	 * A stored group list that is no JSON list counts as no groups.
	 *
	 * @return void
	 */
	public function testAStoredGroupListThatIsNoListIsEmpty(): void {
		$this->assertSame([], $this->signedOut(values: [SettingsService::CREATION_GROUPS_KEY => '"planners"'])->creationGroups());
		$this->assertSame([], $this->signedOut(values: [SettingsService::CREATION_GROUPS_KEY => 'not json'])->creationGroups());
	}//end testAStoredGroupListThatIsNoListIsEmpty()
}//end class
