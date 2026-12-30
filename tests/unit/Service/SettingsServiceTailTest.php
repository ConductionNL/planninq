<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#3
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\CreationPolicyService;
use OCA\Planninq\Service\DueReminderWindowService;
use OCA\Planninq\Service\MailIntake\MailIntakeSettings;
use OCA\Planninq\Service\ProjectPolicySchemaService;
use OCA\Planninq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The remaining branches of SettingsService: a bad stored lead time, the
 * due-reminder toggle, the register key and who sees the mail intake settings.
 */
#[CoversClass(\OCA\Planninq\Service\SettingsService::class)]
#[UsesClass(\OCA\Planninq\Service\BoardViewPreferenceService::class)]
#[UsesClass(\OCA\Planninq\Service\CreationPolicyService::class)]
#[UsesClass(\OCA\Planninq\Service\DefaultViewPreferenceService::class)]
#[UsesClass(\OCA\Planninq\Service\DueReminderWindowService::class)]
#[UsesClass(\OCA\Planninq\Service\PersonalPreferenceWriter::class)]
#[UsesClass(\OCA\Planninq\Service\ProjectPolicySchemaService::class)]
#[UsesClass(\OCA\Planninq\Service\RunningTimerPreferenceService::class)]
#[UsesClass(\OCA\Planninq\Service\SettingValueValidator::class)]
final class SettingsServiceTailTest extends TestCase {

	/**
	 * App config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * User config.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * Group manager deciding who is admin.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The service, with or without mail intake settings.
	 *
	 * @param MailIntakeSettings|null $mailIntake The mail intake settings.
	 *
	 * @return SettingsService
	 */
	private function service(?MailIntakeSettings $mailIntake=null): SettingsService {
		$this->appConfig    = $this->createMock(IAppConfig::class);
		$this->config       = $this->createMock(IConfig::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userSession  = $this->createMock(IUserSession::class);
		$appManager         = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(false);
		$container = $this->createMock(ContainerInterface::class);
		$logger    = $this->createMock(LoggerInterface::class);

		return new SettingsService(
			appConfig: $this->appConfig,
			config: $this->config,
			appManager: $appManager,
			container: $container,
			userSession: $this->userSession,
			logger: $logger,
			dueReminderWindow: new DueReminderWindowService(appManager: $appManager, container: $container, logger: $logger),
			policySchema: new ProjectPolicySchemaService(appManager: $appManager, container: $container, logger: $logger),
			creationPolicy: new CreationPolicyService(appConfig: $this->appConfig, groupManager: $this->groupManager, userSession: $this->userSession),
			mailIntake: $mailIntake,
		);
	}

	/**
	 * A stored lead time that is not a whole number in range falls back to 24 hours.
	 *
	 * @return void
	 */
	public function testABadStoredLeadTimeFallsBackToTheDefault(): void {
		$service = $this->service();
		$this->appConfig->method('getValueString')->willReturn('soon');

		$this->assertSame(24, $service->getDueReminderLeadHours());
	}

	/**
	 * A valid stored lead time is used as is.
	 *
	 * @return void
	 */
	public function testAValidStoredLeadTimeIsUsed(): void {
		$service = $this->service();
		$this->appConfig->method('getValueString')->willReturn('48');

		$this->assertSame(48, $service->getDueReminderLeadHours());
	}

	/**
	 * The due-reminder toggle stores "false" only for a false value; anything
	 * else (including a value that is not a boolean) switches it on.
	 *
	 * @return void
	 */
	public function testTheDueReminderToggleIsStoredPerUser(): void {
		$service = $this->service();
		$this->userSession->method('getUser')->willReturn(null);
		$stored = [];
		$this->config->method('setUserValue')->willReturnCallback(
			static function (string $uid, string $app, string $key, string $value) use (&$stored): void {
				$stored[] = [$uid, $app, $key, $value];
			}
		);

		$service->updateUserSettings(userId: 'anna', data: ['notify_due_reminder' => 'false']);
		$service->updateUserSettings(userId: 'anna', data: ['notify_due_reminder' => 'yes']);
		$service->updateUserSettings(userId: 'anna', data: ['notify_due_reminder' => 'maybe']);

		$this->assertSame(
			[
				['anna', 'planninq', 'notify_due_reminder', 'false'],
				['anna', 'planninq', 'notify_due_reminder', 'true'],
				['anna', 'planninq', 'notify_due_reminder', 'true'],
			],
			$stored
		);
	}

	/**
	 * The register key is stored as a string through updateSettings().
	 *
	 * @return void
	 */
	public function testTheRegisterKeyIsStored(): void {
		$service = $this->service();
		$this->userSession->method('getUser')->willReturn(null);
		$stored = [];
		$this->appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);

		$service->updateSettings(['register' => 7]);

		$this->assertSame('7', $stored['register']);
	}

	/**
	 * An admin sees every mail intake setting.
	 *
	 * @return void
	 */
	public function testAnAdminSeesEveryMailIntakeSetting(): void {
		$service = $this->service(mailIntake: $this->mailIntake());
		$this->signIn(admin: true);

		$settings = $service->getSettings();

		$this->assertSame('imap.example.nl', $settings[MailIntakeSettings::HOST]);
		$this->assertSame('taken@example.nl', $settings[MailIntakeSettings::USERNAME]);
		$this->assertSame('1', $settings[MailIntakeSettings::ENABLED]);
	}

	/**
	 * Anyone else sees only whether intake is on and its address.
	 *
	 * @return void
	 */
	public function testANonAdminSeesOnlyWhetherIntakeIsOnAndItsAddress(): void {
		$service = $this->service(mailIntake: $this->mailIntake());
		$this->signIn(admin: false);

		$settings = $service->getSettings();

		$this->assertSame('1', $settings[MailIntakeSettings::ENABLED]);
		$this->assertSame('taken@example.nl', $settings[MailIntakeSettings::ADDRESS]);
		$this->assertArrayNotHasKey(MailIntakeSettings::HOST, $settings);
		$this->assertArrayNotHasKey(MailIntakeSettings::USERNAME, $settings);
	}

	/**
	 * Mail intake settings with a host, a username and an address.
	 *
	 * @return MailIntakeSettings&MockObject
	 */
	private function mailIntake(): MailIntakeSettings&MockObject {
		$mailIntake = $this->createMock(MailIntakeSettings::class);
		$mailIntake->method('get')->willReturn(
			array_merge(
				MailIntakeSettings::DEFAULTS,
				[
					MailIntakeSettings::ENABLED  => '1',
					MailIntakeSettings::HOST     => 'imap.example.nl',
					MailIntakeSettings::USERNAME => 'taken@example.nl',
					MailIntakeSettings::ADDRESS  => 'taken@example.nl',
				]
			)
		);

		return $mailIntake;
	}

	/**
	 * Sign in a user, admin or not.
	 *
	 * @param bool $admin Whether the user is an admin.
	 *
	 * @return void
	 */
	private function signIn(bool $admin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn($admin);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => $default
		);
		$this->config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, mixed $default=''): mixed => $default
		);
	}
}
