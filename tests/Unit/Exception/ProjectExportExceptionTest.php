<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Exception;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Exception\ProjectExportException;
use PHPUnit\Framework\TestCase;

/**
 * A failed project export names the reason and, when known, the project it was for.
 */
class ProjectExportExceptionTest extends TestCase {
	/**
	 * It Keeps Reason Message And Project Title.
	 *
	 * @return void
	 */
	public function testItKeepsReasonMessageAndProjectTitle(): void {
		$exception = new ProjectExportException(reason: ProjectExportException::NOT_FOUND, message: 'No such project.', projectTitle: 'Website');

		$this->assertSame('not-found', $exception->getReason());
		$this->assertSame('No such project.', $exception->getMessage());
		$this->assertSame('Website', $exception->getProjectTitle());
	}

	/**
	 * The Project Title Defaults To Empty.
	 *
	 * @return void
	 */
	public function testTheProjectTitleDefaultsToEmpty(): void {
		$exception = new ProjectExportException(reason: ProjectExportException::REFUSED, message: 'Refused.');

		$this->assertSame('', $exception->getProjectTitle());
		$this->assertSame('refused', $exception->getReason());
	}

	/**
	 * The Unavailable Reason Has Its Own Value.
	 *
	 * @return void
	 */
	public function testTheUnavailableReasonHasItsOwnValue(): void {
		$this->assertSame('unavailable', ProjectExportException::UNAVAILABLE);
	}
}
