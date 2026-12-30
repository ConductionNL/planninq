<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Exception;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Exception\DependencyValidationException;
use PHPUnit\Framework\TestCase;

/**
 * A dependency failure carries a code that maps to the HTTP answer.
 */
class DependencyValidationExceptionTest extends TestCase {
	/**
	 * It Keeps Message And Code.
	 *
	 * @return void
	 */
	public function testItKeepsMessageAndCode(): void {
		$exception = new DependencyValidationException('A task cannot depend on itself.', DependencyValidationException::CODE_VALIDATION);

		$this->assertSame('A task cannot depend on itself.', $exception->getMessage());
		$this->assertSame(1, $exception->getCode());
		$this->assertInstanceOf(\RuntimeException::class, $exception);
	}

	/**
	 * The Codes Are Distinct.
	 *
	 * @return void
	 */
	public function testTheCodesAreDistinct(): void {
		$codes = [
			DependencyValidationException::CODE_VALIDATION,
			DependencyValidationException::CODE_NOT_FOUND,
			DependencyValidationException::CODE_FORBIDDEN,
			DependencyValidationException::CODE_UNAUTHENTICATED,
			DependencyValidationException::CODE_UNAVAILABLE,
		];

		$this->assertSame($codes, array_values(array_unique($codes)));
	}
}
