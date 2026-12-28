<?php

/**
 * OpenRegisterImportScope reads OpenRegister's historic-import scope, and is false without it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\OpenRegister\Service\Lifecycle\KeepLifecycleStatesScope;
use OCA\Planninq\Service\OpenRegisterImportScope;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.1
 */
class OpenRegisterImportScopeTest extends TestCase {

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
}//end class
