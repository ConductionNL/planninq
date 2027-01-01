<?php

/**
 * Tests for RandomUuid.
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

use OCA\Planninq\Service\RandomUuid;
use PHPUnit\Framework\TestCase;

/**
 * A generated uuid is a well-formed version 4 uuid and differs per call.
 */
final class RandomUuidTest extends TestCase {

	/**
	 * The uuid has the version 4 nibble and the RFC 4122 variant.
	 *
	 * @return void
	 */
	public function testAUuidIsAVersionFourUuid(): void {
		self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (new RandomUuid())->generate());
	}//end testAUuidIsAVersionFourUuid()

	/**
	 * Two calls give two different uuids.
	 *
	 * @return void
	 */
	public function testEveryCallGivesANewUuid(): void {
		self::assertNotSame((new RandomUuid())->generate(), (new RandomUuid())->generate());
	}//end testEveryCallGivesANewUuid()
}//end class
