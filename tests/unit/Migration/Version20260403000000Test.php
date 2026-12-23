<?php

/**
 * Tests for Version20260403000000: a no-op schema step that changes nothing.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Migration;

use Closure;
use OCA\Planninq\Migration\Version20260403000000;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Migration\Version20260403000000::class)]
final class Version20260403000000Test extends TestCase {

	public function testChangeSchemaLeavesTheSchemaUntouched(): void {
		$output  = $this->createMock(IOutput::class);
		$closure = function (): never {
			throw new \LogicException('the schema must not be requested');
		};

		$step = new Version20260403000000();

		$this->assertNull($step->changeSchema($output, Closure::fromCallable($closure), []));
	}//end testChangeSchemaLeavesTheSchemaUntouched()
}//end class
