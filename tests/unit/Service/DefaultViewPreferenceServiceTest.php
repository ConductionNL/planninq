<?php

/**
 * Unit tests for DefaultViewPreferenceService.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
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

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\DefaultViewPreferenceService;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A person's default project view is stored, read back and validated.
 */
#[CoversClass(DefaultViewPreferenceService::class)]
final class DefaultViewPreferenceServiceTest extends TestCase {

	/**
	 * Stored user values, by user and key.
	 *
	 * @var array<string,string>
	 */
	private array $values = [];

	/**
	 * The service over an in-memory IConfig.
	 *
	 * @return DefaultViewPreferenceService
	 */
	private function service(): DefaultViewPreferenceService {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			function (string $user, string $app, string $key, mixed $default = ''): string {
				return ($this->values[$user . '/' . $key] ?? (string)$default);
			}
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $user, string $app, string $key, string $value): void {
				$this->values[$user . '/' . $key] = $value;
			}
		);

		return new DefaultViewPreferenceService(config: $config);
	}//end service()

	/**
	 * Nothing stored opens projects on the board.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	public function testBoardByDefault(): void {
		self::assertSame(expected: 'board', actual: $this->service()->get(userId: 'anna'));
	}//end testBoardByDefault()

	/**
	 * A chosen view is stored per person and read back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	public function testStoresAndReadsBackPerPerson(): void {
		$service = $this->service();
		self::assertTrue(condition: $service->save(userId: 'anna', value: 'list'));
		self::assertTrue(condition: $service->save(userId: 'bob', value: 'week'));

		self::assertSame(expected: 'list', actual: $service->get(userId: 'anna'));
		self::assertSame(expected: 'week', actual: $service->get(userId: 'bob'));
		self::assertSame(expected: 'list', actual: $this->values['anna/default_view']);
	}//end testStoresAndReadsBackPerPerson()

	/**
	 * An unknown view is refused and the stored one stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	public function testRefusesAnUnknownView(): void {
		$service = $this->service();
		$service->save(userId: 'anna', value: 'week');

		self::assertFalse(condition: $service->save(userId: 'anna', value: 'kanban'));
		self::assertFalse(condition: $service->save(userId: 'anna', value: ['list']));
		self::assertFalse(condition: $service->save(userId: 'anna', value: null));
		self::assertSame(expected: 'week', actual: $service->get(userId: 'anna'));
	}//end testRefusesAnUnknownView()

	/**
	 * A stored value that is no longer a view (the old `kanban`) reads as the board.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	public function testAnOldStoredValueReadsAsTheBoard(): void {
		$this->values['anna/default_view'] = 'kanban';

		self::assertSame(expected: 'board', actual: $this->service()->get(userId: 'anna'));
	}//end testAnOldStoredValueReadsAsTheBoard()
}//end class
