<?php

/**
 * What the repair step that writes retention categories says when a schema could not be written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of a repair step, no requirement of its own.
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Repair;

use OCA\Planninq\Repair\ApplyRetentionCategories;
use OCA\Planninq\Service\RetentionCategoryService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The warning of ApplyRetentionCategories.
 */
#[CoversClass(ApplyRetentionCategories::class)]
class ApplyRetentionCategoriesCasesTest extends TestCase {

	/**
	 * A written pick gives no warning.
	 *
	 * @return void
	 */
	public function testAFullyWrittenPickGivesNoWarning(): void {
		$retention = $this->createMock(RetentionCategoryService::class);
		$retention->expects($this->once())->method('apply')->willReturn(true);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		(new ApplyRetentionCategories(retention: $retention))->run($output);
	}//end testAFullyWrittenPickGivesNoWarning()

	/**
	 * A pick that could not be written to every schema warns the admin where to pick again.
	 *
	 * @return void
	 */
	public function testAPickThatCouldNotBeWrittenWarnsTheAdmin(): void {
		$retention = $this->createStub(RetentionCategoryService::class);
		$retention->method('apply')->willReturn(false);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('under Retention in the admin settings'));

		(new ApplyRetentionCategories(retention: $retention))->run($output);
	}//end testAPickThatCouldNotBeWrittenWarnsTheAdmin()

	/**
	 * The step is named for what it writes.
	 *
	 * @return void
	 */
	public function testTheStepIsNamedForWhatItWrites(): void {
		$step = new ApplyRetentionCategories(retention: $this->createStub(RetentionCategoryService::class));

		$this->assertSame('Write the retention categories of Planninq records into their schemas', $step->getName());
	}//end testTheStepIsNamedForWhatItWrites()
}//end class
