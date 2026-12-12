<?php

/**
 * ApplyRetentionCategories tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Repair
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

namespace OCA\Planninq\Tests\Unit\Repair;

use OCA\Planninq\Repair\ApplyRetentionCategories;
use OCA\Planninq\Service\RetentionCategoryService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The repair step that writes the retention categories into the schemas.
 */
class ApplyRetentionCategoriesTest extends TestCase {

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepHasAName(): void {
		$step = new ApplyRetentionCategories(retention: $this->createMock(RetentionCategoryService::class));

		$this->assertSame('Write the retention categories of Planninq records into their schemas', $step->getName());
	}//end testTheStepHasAName()

	/**
	 * A partial write is a warning that points at the admin settings.
	 *
	 * @return void
	 */
	public function testAPartialWriteWarns(): void {
		$retention = $this->createMock(RetentionCategoryService::class);
		$retention->expects($this->once())->method('apply')->willReturn(false);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			'Planninq retention categories were not written to every schema; pick them again under Retention in the admin settings.'
		);

		(new ApplyRetentionCategories(retention: $retention))->run($output);
	}//end testAPartialWriteWarns()

	/**
	 * A complete write says nothing.
	 *
	 * @return void
	 */
	public function testACompleteWriteIsSilent(): void {
		$retention = $this->createMock(RetentionCategoryService::class);
		$retention->expects($this->once())->method('apply')->willReturn(true);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		(new ApplyRetentionCategories(retention: $retention))->run($output);
	}//end testACompleteWriteIsSilent()
}//end class
