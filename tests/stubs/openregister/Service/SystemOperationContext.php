<?php

/**
 * Test stub of OpenRegister's SystemOperationContext.
 *
 * Same API as lib/Service/SystemOperationContext.php in
 * ConductionNL/openregister (instance run() and isActive() over a per-request
 * static depth counter, since openregister 23323cda), so
 * planninq's system-scoped writes can be tested without OpenRegister.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

/**
 * Ambient marker for a trusted system operation.
 */
final class SystemOperationContext {

	/**
	 * Nesting depth of active scopes.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * Run a callable inside the system-operation scope.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed Whatever the callable returns.
	 */
	public function run(callable $operation) {
		self::$depth++;

		try {
			return $operation();
		} finally {
			self::$depth--;
		}
	}//end run()

	/**
	 * Whether a system operation is running.
	 *
	 * @return bool
	 */
	public function isActive(): bool {
		return self::$depth > 0;
	}//end isActive()
}//end class
