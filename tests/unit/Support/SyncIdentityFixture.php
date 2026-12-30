<?php

/**
 * Builds an OpenRegisterImportScope whose sync group holds one account.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Support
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

namespace OCA\Planninq\Tests\Unit\Support;

use OCA\Planninq\Service\OpenRegisterImportScope;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * The account `integriq` is in the sync group `integriq-sync`; nobody else is in any group.
 */
trait SyncIdentityFixture {

	/**
	 * The sync account's user id.
	 *
	 * @var string
	 */
	private static string $syncAccount = 'integriq';

	/**
	 * An import scope reading the default sync group, or the group the setting names.
	 *
	 * @param string|null $configuredGroup The `import_sync_group` value; null leaves the setting unset.
	 *
	 * @return OpenRegisterImportScope
	 */
	private function importScope(?string $configuredGroup = null): OpenRegisterImportScope {
		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => $uid === self::$syncAccount && $group === 'integriq-sync'
		);
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $configuredGroup ?? $default
		);

		return new OpenRegisterImportScope(groupManager: $groups, appConfig: $config);
	}//end importScope()
}//end trait
