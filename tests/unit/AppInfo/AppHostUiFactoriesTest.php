<?php

/**
 * The dashboard and preferences controllers AppHostRegistration builds.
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

namespace OCA\Planninq\Tests\Unit\AppInfo;

namespace OCA\Planninq\Tests\Unit\AppInfo;

use OCA\Planninq\AppInfo\AppHostRegistration;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * registerUi() aliases planninq's dashboard and preferences controllers to
 * openregister's generic ones, built with planninq's app id.
 */
class AppHostUiFactoriesTest extends TestCase {

	/**
	 * The factories registerUi() hands the registration context, by service id.
	 *
	 * @return array<string, \Closure>
	 */
	private function factories(): array {
		$factories = [];
		$context   = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, \Closure $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new AppHostRegistration())->registerUi(context: $context);

		return $factories;
	}//end factories()

	/**
	 * Both controllers are built from the container's services with planninq's app id.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testTheControllersAreBuiltWithPlanninqsAppId(): void {
		if (class_exists('OCA\\OpenRegister\\AppHost\\Controller\\GenericDashboardController') === true) {
			self::markTestSkipped('The real openregister controllers are on the class path.');
		}

		require_once __DIR__ . '/fixtures/openregister-generic-controllers.php';
		$services  = [
			'OCP\\IRequest'     => $this->createMock(originalClassName: IRequest::class),
			'OCP\\IConfig'      => $this->createMock(originalClassName: IConfig::class),
			'OCP\\IUserSession' => $this->createMock(originalClassName: IUserSession::class),
		];
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		$factories = $this->factories();
		self::assertSame(
			expected: ['OCA\\Planninq\\Controller\\DashboardController', 'OCA\\Planninq\\Controller\\PreferencesController'],
			actual: array_keys($factories)
		);

		$dashboard = $factories['OCA\\Planninq\\Controller\\DashboardController']($container);
		self::assertSame(expected: 'planninq', actual: $dashboard->appName);
		self::assertSame(expected: $services['OCP\\IRequest'], actual: $dashboard->request);

		$preferences = $factories['OCA\\Planninq\\Controller\\PreferencesController']($container);
		self::assertSame(expected: 'planninq', actual: $preferences->appName);
		self::assertSame(expected: $services['OCP\\IRequest'], actual: $preferences->request);
		self::assertSame(expected: $services['OCP\\IConfig'], actual: $preferences->config);
		self::assertSame(expected: $services['OCP\\IUserSession'], actual: $preferences->userSession);
	}//end testTheControllersAreBuiltWithPlanninqsAppId()
}//end class
