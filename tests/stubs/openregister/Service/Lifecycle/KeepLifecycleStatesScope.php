<?php

/**
 * Test stub of OpenRegister's KeepLifecycleStatesScope.
 *
 * Same API as lib/Service/Lifecycle/KeepLifecycleStatesScope.php in
 * ConductionNL/openregister (static run() and isActive() over a depth counter),
 * so a historic-import write can be tested without OpenRegister.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service\Lifecycle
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

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Scope inside which a write is a historic import.
 */
final class KeepLifecycleStatesScope {

	/**
	 * Nesting depth of active scopes.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * Run a callable inside the import scope.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed Whatever the callable returns.
	 */
	public static function run(callable $operation): mixed {
		self::$depth++;

		try {
			return $operation();
		} finally {
			self::$depth--;
		}
	}//end run()

	/**
	 * Whether an import is running.
	 *
	 * @return bool
	 */
	public static function isActive(): bool {
		return self::$depth !== 0;
	}//end isActive()
}//end class
