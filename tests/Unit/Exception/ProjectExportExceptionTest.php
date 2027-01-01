<?php

/**
 * Unit tests for the project export exception.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Exception
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Exception;

use OCA\Planninq\Exception\ProjectExportException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins the reason codes and what the exception carries to the requester notification.
 */
#[CoversClass(\OCA\Planninq\Exception\ProjectExportException::class)]
class ProjectExportExceptionTest extends TestCase {

	/**
	 * The exception keeps the reason, the log message and the project title.
	 *
	 * @return void
	 */
	public function testItCarriesReasonMessageAndProjectTitle(): void {
		$exception = new ProjectExportException(
			reason: ProjectExportException::REFUSED,
			message: 'Export gate refused the task schema.',
			projectTitle: 'Website relaunch'
		);

		$this->assertInstanceOf(RuntimeException::class, $exception);
		$this->assertSame('refused', $exception->getReason());
		$this->assertSame('Export gate refused the task schema.', $exception->getMessage());
		$this->assertSame('Website relaunch', $exception->getProjectTitle());
	}//end testItCarriesReasonMessageAndProjectTitle()

	/**
	 * The title is empty when the project was not read before the failure.
	 *
	 * @return void
	 */
	public function testProjectTitleDefaultsToEmpty(): void {
		$exception = new ProjectExportException(reason: ProjectExportException::NOT_FOUND, message: 'No such project.');

		$this->assertSame('not-found', $exception->getReason());
		$this->assertSame('', $exception->getProjectTitle());
	}//end testProjectTitleDefaultsToEmpty()

	/**
	 * The three reason codes are distinct strings callers can branch on.
	 *
	 * @return void
	 */
	public function testReasonCodesAreDistinct(): void {
		$codes = [
			ProjectExportException::REFUSED,
			ProjectExportException::NOT_FOUND,
			ProjectExportException::UNAVAILABLE,
		];

		$this->assertSame(['refused', 'not-found', 'unavailable'], $codes);
		$this->assertCount(3, array_unique($codes));
	}//end testReasonCodesAreDistinct()
}//end class
