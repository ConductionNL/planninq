<?php

/**
 * Planninq OpenRegisterImportScope
 *
 * Whether the current write is a historic import: OpenRegister's scope that keeps
 * lifecycle states, which a flow's object-write step opens for `lifecycle: import`.
 * Absent on an OpenRegister without the scope, where no write is an import.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * OpenRegister's historic-import scope, read without a hard dependency on it.
 *
 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.1
 */
final class OpenRegisterImportScope {

	/**
	 * OpenRegister's scope class: a static isActive() that is true inside an import write.
	 *
	 * @var string
	 */
	public const CONTEXT = 'OCA\\OpenRegister\\Service\\Lifecycle\\KeepLifecycleStatesScope';

	/**
	 * Whether the write now running is a historic import.
	 *
	 * @return bool False when OpenRegister has no such scope or it is not open.
	 *
	 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.1
	 */
	public function isActive(): bool {
		$class = (string)constant(self::class . '::CONTEXT');
		if (class_exists($class) === false || is_callable([$class, 'isActive']) === false) {
			return false;
		}

		return call_user_func([$class, 'isActive']) === true;
	}//end isActive()
}//end class
