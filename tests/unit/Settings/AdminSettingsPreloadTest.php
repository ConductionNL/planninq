<?php

/**
 * Tests for the settings payload the admin panel carries in its initial state.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Settings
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
 *
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.3
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Settings;

use OCA\OpenRegister\AppHost\Settings\AdminFormServices;
use OCA\OpenRegister\AppHost\Settings\SettingsPlacement;
use OCA\Planninq\AppInfo\AppHostRegistration;
use OCA\Planninq\Controller\SettingsController;
use OCA\Planninq\Settings\AdminSettings;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The admin page carries GET /api/settings in its initial state, so the open
 * tab draws without waiting for that read; any failure leaves the page to read it.
 */
class AdminSettingsPreloadTest extends TestCase {

	/**
	 * The initial-state keys and values the panel provided.
	 *
	 * @var array<string, mixed>
	 */
	private array $provided = [];

	/**
	 * An initial-state service that records what it is given.
	 *
	 * @return IInitialState
	 */
	private function initialState(): IInitialState {
		$state = $this->createMock(originalClassName: IInitialState::class);
		$state->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value): void {
				$this->provided[$key] = $value;
			}
		);

		return $state;
	}//end initialState()

	/**
	 * The panel with the given payload closure.
	 *
	 * @param \Closure|null $payload Answers what GET /api/settings answers.
	 *
	 * @return AdminSettings
	 */
	private function panel(?\Closure $payload): AdminSettings {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('0.2.48');

		return new AdminSettings(
			placement: new SettingsPlacement(appId: 'planninq', sectionId: 'planninq', priority: 10),
			services: new AdminFormServices(
				appManager: $appManager,
				initialState: $this->initialState(),
				appConfig: $this->createMock(originalClassName: IAppConfig::class)
			),
			settingsPayload: $payload
		);
	}//end panel()

	/**
	 * A 200 answer is carried as `settings`, next to the engine's version.
	 *
	 * @return void
	 */
	public function testTheSettingsAnswerIsCarriedInTheInitialState(): void {
		$payload = ['isAdmin' => true, 'openregisters' => true, 'due_reminder_lead_hours' => '48'];
		$this->panel(payload: static fn (): JSONResponse => new JSONResponse($payload))->getForm();

		self::assertSame(expected: $payload, actual: $this->provided['settings']);
		self::assertSame(expected: '0.2.48', actual: $this->provided['version']);
	}//end testTheSettingsAnswerIsCarriedInTheInitialState()

	/**
	 * A refusal, a non-object answer, an exception or no closure carry nothing.
	 *
	 * @return void
	 */
	public function testAnythingButAnObjectAnswerCarriesNothing(): void {
		$cases = [
			'refused'   => static fn (): JSONResponse => new JSONResponse(['error' => 'Not authenticated.'], Http::STATUS_UNAUTHORIZED),
			'no object' => static fn (): JSONResponse => new JSONResponse('nope'),
			'not json'  => static fn (): string => 'nope',
			'throws'    => static function (): never {
				throw new \RuntimeException('boom');
			},
			'none'      => null,
		];
		foreach ($cases as $name => $payload) {
			$this->provided = [];
			$this->panel(payload: $payload)->getForm();

			self::assertArrayNotHasKey(key: 'settings', array: $this->provided, message: $name);
			self::assertArrayHasKey(key: 'version', array: $this->provided, message: $name);
		}
	}//end testAnythingButAnObjectAnswerCarriesNothing()

	/**
	 * The registered panel answers with SettingsController::index(), and only
	 * when the form is drawn, not when the panel is built.
	 *
	 * @return void
	 */
	public function testTheRegisteredPanelAsksTheSettingsControllerWhenDrawn(): void {
		$factories = [];
		$context   = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, \Closure $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);
		(new AppHostRegistration())->registerSettings(context: $context);

		$controller = $this->createMock(originalClassName: SettingsController::class);
		$controller->expects(self::once())->method('index')->willReturn(new JSONResponse(['isAdmin' => true]));
		$services  = [
			'OCP\\App\\IAppManager'                      => $this->createMock(originalClassName: IAppManager::class),
			'OCP\\AppFramework\\Services\\IInitialState' => $this->initialState(),
			'OCP\\IAppConfig'                            => $this->createMock(originalClassName: IAppConfig::class),
			SettingsController::class                    => $controller,
		];
		$asked     = [];
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services, &$asked): object {
				$asked[] = $id;
				return $services[$id];
			}
		);

		$panel = $factories[AdminSettings::class]($container);
		self::assertNotContains(needle: SettingsController::class, haystack: $asked);

		$panel->getForm();
		self::assertSame(expected: ['isAdmin' => true], actual: $this->provided['settings']);
	}//end testTheRegisteredPanelAsksTheSettingsControllerWhenDrawn()
}//end class
