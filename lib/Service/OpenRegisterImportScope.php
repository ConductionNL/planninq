<?php

/**
 * Planninq OpenRegisterImportScope
 *
 * Whether the current write is a trusted import: a write inside OpenRegister's
 * scope that keeps lifecycle states (which a flow's object-write step opens for
 * `lifecycle: import`) made by an account in the configured sync group. The
 * scope alone is step configuration, so it never proves who writes.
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

use OCA\Planninq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * OpenRegister's historic-import scope, read without a hard dependency on it,
 * and trusted only for the sync group.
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
	 * App setting naming the group whose accounts may import planning states.
	 *
	 * @var string
	 */
	public const SYNC_GROUP_KEY = 'import_sync_group';

	/**
	 * The sync group when the setting is absent; integriq's sync account is a member.
	 *
	 * @var string
	 */
	public const DEFAULT_SYNC_GROUP = 'integriq-sync';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager|null $groupManager Tells a sync account; null trusts no import.
	 * @param IAppConfig|null    $appConfig    Holds the sync group setting; null uses the default group.
	 *
	 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.1
	 */
	public function __construct(
		private readonly ?IGroupManager $groupManager = null,
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * Whether the write now running is inside OpenRegister's historic-import scope.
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

	/**
	 * Whether the write now running is an import this user may make: the scope is
	 * open and the user is in the sync group.
	 *
	 * @param IUser|null $user The writing account; null (occ, cron) is not an import.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/import-keeps-planning-states/tasks.md#task-1.1
	 */
	public function isTrustedFor(?IUser $user): bool {
		if ($user === null || $this->groupManager === null || $this->isActive() === false) {
			return false;
		}

		$group = $this->syncGroup();

		return $group !== '' && $this->groupManager->isInGroup($user->getUID(), $group) === true;
	}//end isTrustedFor()

	/**
	 * The configured sync group; empty when an administrator cleared it, which trusts no import.
	 *
	 * @return string
	 */
	private function syncGroup(): string {
		if ($this->appConfig === null) {
			return self::DEFAULT_SYNC_GROUP;
		}

		return trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::SYNC_GROUP_KEY, self::DEFAULT_SYNC_GROUP));
	}//end syncGroup()
}//end class
