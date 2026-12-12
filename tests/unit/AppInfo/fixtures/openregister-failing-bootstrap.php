<?php

/**
 * Test fixture: openregister's Bootstrap whose aliasStoreController() fails
 * with an \Exception at runtime.
 *
 * Loaded only by AppHostRegistrationStoreTest, in a separate process, so the
 * declarations never reach another test.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\AppInfo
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

namespace OCA\OpenRegister\AppHost;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The leaf adoption value.
 */
final class LeafAdoption {
	/**
	 * Constructor.
	 *
	 * @param string               $appId   The leaf app id.
	 * @param array<string, mixed> $options The adoption overrides.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $options = [],
	) {
	}//end __construct()
}//end class

/**
 * A Bootstrap whose binding throws.
 */
class Bootstrap {
	/**
	 * How often the binding was attempted.
	 *
	 * @var integer
	 */
	public static int $attempts = 0;

	/**
	 * Fail to bind the store controller.
	 *
	 * @param IRegistrationContext $context  Leaf registration context.
	 * @param LeafAdoption         $adoption Leaf app id and namespace.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException Always.
	 */
	public static function aliasStoreController(IRegistrationContext $context, LeafAdoption $adoption): void {
		self::$attempts++;
		throw new \RuntimeException('engine failed for ' . $adoption->appId);
	}//end aliasStoreController()
}//end class
