<?php
/**
 * Unit tests for the setup-status initial-state listener.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Listener;

use OCA\Planninq\Controller\SetupStatusReport;
use OCA\Planninq\Listener\SetupStatusStateListener;
use OCA\Planninq\Service\DemoDataService;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Planninq\Listener\SetupStatusStateListener
 * @covers \OCA\Planninq\Controller\SetupStatusReport
 */
class SetupStatusStateListenerTest extends TestCase {
	/** @var array<string, \Closure> */
	private array $lazy = [];

	/**
	 * Build the listener for a user, over a report that answers the given values.
	 *
	 * @param bool $isAdmin Whether the signed-in user is a full administrator.
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return SetupStatusStateListener The listener.
	 */
	private function listener(bool $isAdmin, bool $signedIn = true): SetupStatusStateListener {
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			function (string $key, \Closure $data): void {
				$this->lazy[$key] = $data;
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$demo = $this->createMock(DemoDataService::class);
		$demo->method('listChoices')->willReturn([['id' => 'club']]);

		return new SetupStatusStateListener($initialState, $session, $groups, new SetupStatusReport($appConfig, $demo));

	}//end listener()

	/**
	 * Build a render event for an app's template.
	 *
	 * @param string $app      The app that renders.
	 * @param string $template The template name.
	 * @param bool   $loggedIn Whether the page is for a signed-in user.
	 *
	 * @return BeforeTemplateRenderedEvent The event.
	 */
	private function event(string $app, string $template, bool $loggedIn = true): BeforeTemplateRenderedEvent {
		return new BeforeTemplateRenderedEvent($loggedIn, new TemplateResponse($app, $template));

	}//end event()

	/**
	 * A full administrator's page carries the document GET /api/setup/status answers.
	 *
	 * @return void
	 */
	public function testAdminPageCarriesTheSetupStatus(): void {
		$this->listener(isAdmin: true)->handle($this->event('planninq', 'index'));

		$payload = $this->lazy['setup_status']();
		$this->assertSame(1, $payload['version']);
		$this->assertSame([['id' => 'club']], $payload['datasets']);
		$this->assertSame(false, $payload['steps']['demo-data']['done']);
		$this->assertSame(true, $payload['steps']['welcome']['done']);
	}//end testAdminPageCarriesTheSetupStatus()

	/**
	 * Anyone else, another app's page, another template and a signed-out page carry nothing.
	 *
	 * @return void
	 */
	public function testNothingIsCarriedWhenItDoesNotApply(): void {
		$this->listener(isAdmin: false)->handle($this->event('planninq', 'index'));
		$this->listener(isAdmin: true)->handle($this->event('files', 'index'));
		$this->listener(isAdmin: true)->handle($this->event('planninq', 'settings'));
		$this->listener(isAdmin: true)->handle($this->event('planninq', 'index', loggedIn: false));
		$this->listener(isAdmin: true, signedIn: false)->handle($this->event('planninq', 'index'));
		$this->listener(isAdmin: true)->handle(new Event());

		$this->assertSame([], $this->lazy);
	}//end testNothingIsCarriedWhenItDoesNotApply()

	/**
	 * A failing report gives null, so the shell asks the endpoint and the page never fails.
	 *
	 * @return void
	 */
	public function testFailingReportCarriesNull(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willThrowException(new \RuntimeException('config down'));
		$listener = new SetupStatusStateListener(
			$this->createMock(IInitialState::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			new SetupStatusReport($appConfig, $this->createMock(DemoDataService::class))
		);

		$this->assertNull($listener->status());
	}//end testFailingReportCarriesNull()
}//end class
