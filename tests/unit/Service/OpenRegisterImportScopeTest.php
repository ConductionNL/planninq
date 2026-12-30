<?php

/**
 * OpenRegisterImportScope reads OpenRegister's historic-import scope and trusts it only for the sync group.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/SyncIdentityFixture.php';

use OCA\OpenRegister\Service\Lifecycle\KeepLifecycleStatesScope;
use OCA\Planninq\Service\OpenRegisterImportScope;
use OCA\Planninq\Tests\Unit\Support\SyncIdentityFixture;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.1
 */
class OpenRegisterImportScopeTest extends TestCase {
	use SyncIdentityFixture;

	/**
	 * A user double with the given id.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * The scope is active inside an import write and only there.
	 *
	 * @return void
	 */
	public function testItIsActiveOnlyInsideTheImportScope(): void {
		$scope = new OpenRegisterImportScope();

		$this->assertFalse(condition: $scope->isActive());
		$this->assertTrue(condition: KeepLifecycleStatesScope::run(static fn (): bool => $scope->isActive()));
		$this->assertFalse(condition: $scope->isActive());
	}//end testItIsActiveOnlyInsideTheImportScope()

	/**
	 * Only a sync-group account inside the scope is trusted; a person, no user, or no scope is not.
	 *
	 * @return void
	 */
	public function testOnlyTheSyncGroupInsideTheScopeIsTrusted(): void {
		$scope = $this->importScope();
		$sync  = $this->user(uid: 'integriq');
		$bob   = $this->user(uid: 'bob');

		$this->assertTrue(condition: KeepLifecycleStatesScope::run(static fn (): bool => $scope->isTrustedFor(user: $sync)));
		$this->assertFalse(condition: KeepLifecycleStatesScope::run(static fn (): bool => $scope->isTrustedFor(user: $bob)));
		$this->assertFalse(condition: KeepLifecycleStatesScope::run(static fn (): bool => $scope->isTrustedFor(user: null)));
		$this->assertFalse(condition: $scope->isTrustedFor(user: $sync));
	}//end testOnlyTheSyncGroupInsideTheScopeIsTrusted()

	/**
	 * Without a group manager, or with the setting cleared or naming another group, no import is trusted.
	 *
	 * @return void
	 */
	public function testNoGroupTrustsNoImport(): void {
		$sync = $this->user(uid: 'integriq');

		foreach ([new OpenRegisterImportScope(), $this->importScope(configuredGroup: ''), $this->importScope(configuredGroup: 'other-sync')] as $scope) {
			$this->assertFalse(condition: KeepLifecycleStatesScope::run(static fn (): bool => $scope->isTrustedFor(user: $sync)));
		}
	}//end testNoGroupTrustsNoImport()
}//end class
