<?php

/**
 * Unit tests for SettingsService.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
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

use OCA\Planninq\AppInfo\Application;
use OCA\Planninq\Service\BoardViewPreferenceService;
use OCA\Planninq\Service\CreationPolicyService;
use OCA\Planninq\Service\DueReminderWindowService;
use OCA\Planninq\Service\ProjectPolicySchemaService;
use OCA\Planninq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for SettingsService admin settings methods.
 */
class SettingsServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var SettingsService
	 */
	private SettingsService $service;

	/**
	 * Mock IAppConfig.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Mock IConfig.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * Mock IAppManager.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager&MockObject $appManager;

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock IGroupManager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Mock IUserSession.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(type: IAppConfig::class);
		$this->config = $this->createMock(type: IConfig::class);
		$this->appManager = $this->createMock(type: IAppManager::class);
		$this->container = $this->createMock(type: ContainerInterface::class);
		$this->groupManager = $this->createMock(type: IGroupManager::class);
		$this->userSession = $this->createMock(type: IUserSession::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);

		// Real (not mocked) collaborator: DueReminderWindowService is a
		// behaviour-preserving move of the former private patchDueReminderWindow()
		// and resolves everything from the SAME mocked appManager/container, so
		// these tests keep exercising the real code path.
		$this->service = new SettingsService(
			appConfig: $this->appConfig,
			config: $this->config,
			appManager: $this->appManager,
			container: $this->container,
			userSession: $this->userSession,
			logger: $this->logger,
			dueReminderWindow: new DueReminderWindowService(
				appManager: $this->appManager,
				container: $this->container,
				logger: $this->logger,
			),
			policySchema: new ProjectPolicySchemaService(
				appManager: $this->appManager,
				container: $this->container,
				logger: $this->logger,
			),
			creationPolicy: new CreationPolicyService(
				appConfig: $this->appConfig,
				groupManager: $this->groupManager,
				userSession: $this->userSession,
			),
		);

	}//end setUp()

	/**
	 * A user's dashboard project order is stored as a JSON list of project ids
	 * for that user only, without duplicates or non-string ids.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portfolio-my-work-dashboard/tasks.md#task-3.1
	 */
	public function testDashboardProjectOrderIsStoredPerUser(): void {
		$stored = [];
		$this->config->method('setUserValue')->willReturnCallback(
			function (string $userId, string $app, string $key, string $value) use (&$stored): void {
				$stored[$userId.'/'.$app.'/'.$key] = $value;
			}
		);

		$this->service->setDashboardProjectOrder(userId: 'anna', order: ['p-2', 'p-1', 'p-2', 7, '', 'p-3']);

		self::assertSame(
			expected: ['anna/'.Application::APP_ID.'/'.SettingsService::DASHBOARD_ORDER_KEY => '["p-2","p-1","p-3"]'],
			actual: $stored
		);

	}//end testDashboardProjectOrderIsStoredPerUser()

	/**
	 * The stored order reads back as a list; a missing or broken value reads as empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portfolio-my-work-dashboard/tasks.md#task-3.1
	 */
	public function testDashboardProjectOrderReadsBack(): void {
		$this->config->method('getUserValue')->willReturnMap(
			[
				['anna', Application::APP_ID, SettingsService::DASHBOARD_ORDER_KEY, '[]', '["p-2","p-1"]'],
				['bram', Application::APP_ID, SettingsService::DASHBOARD_ORDER_KEY, '[]', 'not json'],
				['carl', Application::APP_ID, SettingsService::DASHBOARD_ORDER_KEY, '[]', '[]'],
			]
		);

		self::assertSame(expected: ['p-2', 'p-1'], actual: $this->service->getDashboardProjectOrder(userId: 'anna'));
		self::assertSame(expected: [], actual: $this->service->getDashboardProjectOrder(userId: 'bram'));
		self::assertSame(expected: [], actual: $this->service->getDashboardProjectOrder(userId: 'carl'));

	}//end testDashboardProjectOrderReadsBack()

	/**
	 * The user settings endpoint takes the order, as a list or as JSON text,
	 * and leaves it alone when the request does not carry it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portfolio-my-work-dashboard/tasks.md#task-3.1
	 */
	public function testUpdateUserSettingsTakesTheDashboardOrder(): void {
		$this->appManager->method('isInstalled')->willReturn(false);
		$stored = [];
		$this->config->method('setUserValue')->willReturnCallback(
			function (string $userId, string $app, string $key, string $value) use (&$stored): void {
				$stored[] = [$userId, $key, $value];
			}
		);

		$this->service->updateUserSettings(userId: 'anna', data: ['dashboard_project_order' => ['p-1']]);
		$this->service->updateUserSettings(userId: 'anna', data: ['dashboard_project_order' => '["p-4","p-3"]']);
		$this->service->updateUserSettings(userId: 'anna', data: []);

		self::assertSame(
			expected: [
				['anna', SettingsService::DASHBOARD_ORDER_KEY, '["p-1"]'],
				['anna', SettingsService::DASHBOARD_ORDER_KEY, '["p-4","p-3"]'],
			],
			actual: $stored
		);

	}//end testUpdateUserSettingsTakesTheDashboardOrder()

	/**
	 * The user settings endpoint stores a board view under the caller's own
	 * user value, and ignores one without a project (boards-card-display).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
	 */
	public function testUpdateUserSettingsStoresTheBoardViewPerUser(): void {
		$this->appManager->method('isInstalled')->willReturn(false);
		$stored = [];
		$this->config->method('getUserValue')->willReturnCallback(
			fn (string $userId, string $app, string $key, mixed $default = ''): string => (string) $default
		);
		$this->config->method('setUserValue')->willReturnCallback(
			function (string $userId, string $app, string $key, string $value) use (&$stored): void {
				$stored[] = [$userId, $key, $value];
			}
		);

		$this->service->updateUserSettings(userId: 'anna', data: ['board_view' => ['project' => 'p-verg', 'colour' => 'label', 'group' => 'priority']]);
		$this->service->updateUserSettings(userId: 'anna', data: ['board_view' => ['colour' => 'label']]);

		self::assertSame(
			expected: [['anna', BoardViewPreferenceService::KEY, '{"p-verg":{"colour":"label","group":"priority"}}']],
			actual: $stored
		);

	}//end testUpdateUserSettingsStoresTheBoardViewPerUser()

	/**
	 * Test getAdminSettings() returns defaults when no values are stored.
	 *
	 * @return void
	 */
	public function testGetAdminSettingsReturnsDefaults(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = '') use (&$args): string {
					return $default;
				}
			);

		$result = $this->service->getAdminSettings();

		self::assertArrayHasKey(key: 'default_columns', array: $result);
		self::assertArrayHasKey(key: 'allow_project_creation', array: $result);

		$columns = json_decode($result['default_columns'], true);
		self::assertIsArray(actual: $columns);
		self::assertContains(needle: 'To do', haystack: $columns);
		self::assertContains(needle: 'Done', haystack: $columns);
		self::assertSame(expected: 'all', actual: $result['allow_project_creation']);

	}//end testGetAdminSettingsReturnsDefaults()

	/**
	 * Test that updateSettings() stores the default column list exactly as the admin sent it.
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#scenario-configure-default-columns
	 *
	 * @return void
	 */
	public function testUpdateSettingsStoresTheDefaultColumnListAsSent(): void {
		$stored = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $value) use (&$stored): bool {
					$stored[$key] = $value;
					return true;
				}
			);
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = '') use (&$stored): string {
					return ($stored[$key] ?? $default);
				}
			);
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->userSession->method('getUser')->willReturn(null);

		$this->service->updateSettings(['default_columns' => '["Intake","Work","Closed"]']);

		self::assertSame(expected: '["Intake","Work","Closed"]', actual: $stored['default_columns']);
	}//end testUpdateSettingsStoresTheDefaultColumnListAsSent()

	/**
	 * Test that updateSettings() stores only known admin keys and ignores unknown ones.
	 *
	 * The private setAdminSettings() is exercised via the public updateSettings()
	 * entry point, which is the intended caller.
	 *
	 * @return void
	 */
	public function testSetAdminSettingsIgnoresUnknownKeys(): void {
		$stored = [];
		$this->appConfig->expects($this->exactly(count: 1))
			->method('setValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $value) use (&$stored): bool {
					$stored[$key] = $value;
					return true;
				}
			);

		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = '') use (&$stored): string {
					return ($stored[$key] ?? $default);
				}
			);

		$this->appManager->method('isInstalled')->willReturn(false);
		$this->userSession->method('getUser')->willReturn(null);

		$this->service->updateSettings(
			[
				'default_columns' => '["Sprint","Done"]',
				'unknown_key' => 'should be ignored',
			]
		);

		self::assertArrayHasKey(key: 'default_columns', array: $stored);
		self::assertArrayNotHasKey(key: 'unknown_key', array: $stored);

	}//end testSetAdminSettingsIgnoresUnknownKeys()

	/**
	 * Test that updateSettings() stores allow_project_creation value.
	 *
	 * The private setAdminSettings() is exercised via the public updateSettings()
	 * entry point, which is the intended caller.
	 *
	 * @return void
	 */
	public function testSetAdminSettingsStoresAllowProjectCreation(): void {
		$stored = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $value) use (&$stored): bool {
					$stored[$key] = $value;
					return true;
				}
			);

		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = '') use (&$stored): string {
					return ($stored[$key] ?? $default);
				}
			);

		$this->appManager->method('isInstalled')->willReturn(false);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->service->updateSettings(['allow_project_creation' => 'admins']);

		self::assertSame(expected: 'admins', actual: $stored['allow_project_creation']);
		self::assertSame(expected: 'admins', actual: $result['allow_project_creation']);

	}//end testSetAdminSettingsStoresAllowProjectCreation()

	/**
	 * Store the settings in memory and act as user $uid, member of $groups.
	 *
	 * @param array<string,string> $stored The stored values, by reference.
	 * @param string|null          $uid    The signed-in user, null for none.
	 * @param array<int,string>    $groups The user's groups.
	 * @param bool                 $admin  Whether the user is an admin.
	 *
	 * @return void
	 */
	private function actAs(array &$stored, ?string $uid, array $groups = [], bool $admin = false): void {
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $appId, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $appId, string $key, string $default = '') use (&$stored): string {
				return ($stored[$key] ?? $default);
			}
		);
		$this->appManager->method('isInstalled')->willReturn(false);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(type: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn($admin);
		$this->groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $who, string $group): bool => ($who === $uid && in_array($group, $groups, true) === true)
		);
		$this->groupManager->method('groupExists')->willReturnCallback(
			static fn (string $group): bool => in_array($group, ['projectleiders', 'staf'], true)
		);
	}//end actAs()

	/**
	 * Scenario "Only the chosen groups may create": a member of a listed group may, anyone else may not.
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-2.1
	 */
	public function testCreationByGroupAllowsMembersOfTheListedGroupsOnly(): void {
		$stored = ['allow_project_creation' => 'groups', SettingsService::CREATION_GROUPS_KEY => '["projectleiders"]'];
		$this->actAs(stored: $stored, uid: 'pieter', groups: ['projectleiders']);
		self::assertTrue($this->service->canCurrentUserCreateProject());
		self::assertTrue($this->service->getSettings()['canCreateProject']);
	}//end testCreationByGroupAllowsMembersOfTheListedGroupsOnly()

	/**
	 * A user in no listed group may not create; an admin always may.
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-2.1
	 */
	public function testCreationByGroupRefusesANonMember(): void {
		$stored = ['allow_project_creation' => 'groups', SettingsService::CREATION_GROUPS_KEY => '["projectleiders"]'];
		$this->actAs(stored: $stored, uid: 'nina', groups: ['staf']);
		self::assertFalse($this->service->canCurrentUserCreateProject());
		self::assertFalse($this->service->getSettings()['canCreateProject']);
	}//end testCreationByGroupRefusesANonMember()

	/**
	 * An admin may create under every policy.
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-2.1
	 */
	public function testAnAdminMayCreateUnderTheGroupPolicy(): void {
		$stored = ['allow_project_creation' => 'groups', SettingsService::CREATION_GROUPS_KEY => '[]'];
		$this->actAs(stored: $stored, uid: 'root', admin: true);
		self::assertTrue($this->service->canCurrentUserCreateProject());
	}//end testAnAdminMayCreateUnderTheGroupPolicy()

	/**
	 * Saving keeps known policies and existing groups only, and names a listed group that is gone.
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-2.1
	 */
	public function testSavingThePolicyDropsUnknownValuesAndGroups(): void {
		$stored = [];
		$this->actAs(stored: $stored, uid: 'root', admin: true);

		$this->service->updateSettings(['allow_project_creation' => 'groups', SettingsService::CREATION_GROUPS_KEY => '["projectleiders","deleted-group","projectleiders"]']);
		self::assertSame('groups', $stored['allow_project_creation']);
		self::assertSame('["projectleiders"]', $stored[SettingsService::CREATION_GROUPS_KEY]);

		$this->service->updateSettings(['allow_project_creation' => 'everyone']);
		self::assertSame('groups', $stored['allow_project_creation'], 'an unknown policy is refused');

		$this->service->updateSettings([SettingsService::CREATION_GROUPS_KEY => 'not json']);
		self::assertSame('["projectleiders"]', $stored[SettingsService::CREATION_GROUPS_KEY], 'a malformed list is refused');

		$stored[SettingsService::CREATION_GROUPS_KEY] = '["projectleiders","gone"]';
		self::assertSame(['gone'], $this->service->getSettings()['creationGroupsMissing']);
	}//end testSavingThePolicyDropsUnknownValuesAndGroups()

	/**
	 * The reporting period behind the portfolio overview's out-of-date marker:
	 * 30 days by default, a whole number of days from 1 to 365 when set, and
	 * anything else is refused without touching the stored value.
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-2.2
	 *
	 * @return void
	 */
	public function testStatusReportPeriodDefaultsToThirtyAndAcceptsWholeDays(): void {
		$stored = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $value) use (&$stored): bool {
					$stored[$key] = $value;
					return true;
				}
			);
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = '') use (&$stored): string {
					return ($stored[$key] ?? $default);
				}
			);
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->userSession->method('getUser')->willReturn(null);

		self::assertSame(expected: '30', actual: $this->service->getAdminSettings()['status_report_period_days']);

		foreach (['0', '366', 'abc', '7.5', ''] as $refused) {
			$this->service->updateSettings(['status_report_period_days' => $refused]);
			self::assertArrayNotHasKey(key: 'status_report_period_days', array: $stored, message: 'stored '.$refused);
		}

		$result = $this->service->updateSettings(['status_report_period_days' => ' 14 ']);
		self::assertSame(expected: '14', actual: $stored['status_report_period_days']);
		self::assertSame(expected: '14', actual: $result['status_report_period_days']);

	}//end testStatusReportPeriodDefaultsToThirtyAndAcceptsWholeDays()

	/**
	 * Task 1.2: the finance categories default to four and take any list of distinct names.
	 *
	 * @spec openspec/changes/portfolio-finance/tasks.md#task-1.2
	 *
	 * @return void
	 */
	public function testFinanceCategoriesDefaultToFourAndTakeAListOfNames(): void {
		$stored = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $value) use (&$stored): bool {
					$stored[$key] = $value;
					return true;
				}
			);
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = '') use (&$stored): string {
					return ($stored[$key] ?? $default);
				}
			);
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->userSession->method('getUser')->willReturn(null);

		self::assertSame(
			expected: ['Personnel', 'Hired staff', 'Materials', 'Other'],
			actual: json_decode($this->service->getAdminSettings()['finance_categories'], true)
		);

		foreach (['', '[]', 'Materials', '["Materials", ""]', '["Materials", "materials "]', '[1]'] as $refused) {
			$this->service->updateSettings(['finance_categories' => $refused]);
			self::assertArrayNotHasKey(key: 'finance_categories', array: $stored, message: 'stored ' . $refused);
		}

		$this->service->updateSettings(['finance_categories' => '[" Personeel ", "Inhuur", "Materiaal"]']);
		self::assertSame(expected: '["Personeel","Inhuur","Materiaal"]', actual: $stored['finance_categories']);

	}//end testFinanceCategoriesDefaultToFourAndTakeAListOfNames()

	/**
	 * The work types are empty by default; a list of names is stored trimmed,
	 * an empty list is accepted, and a repeated name (case and spaces ignored),
	 * an empty or over-long name, or a non-list is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-2.1
	 */
	public function testWorkTypesRejectsDuplicates(): void {
		$stored = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $value) use (&$stored): bool {
					$stored[$key] = $value;
					return true;
				}
			);
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = '') use (&$stored): string {
					return ($stored[$key] ?? $default);
				}
			);
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->userSession->method('getUser')->willReturn(null);

		self::assertSame(expected: '[]', actual: $this->service->getAdminSettings()['work_types']);

		$refused = ['', 'Meeting', '{"a":"Meeting"}', '["Meeting", "meeting "]', '["Meeting", ""]', '[1]', '["' . str_repeat('x', 101) . '"]'];
		foreach ($refused as $value) {
			$this->service->updateSettings(['work_types' => $value]);
			self::assertArrayNotHasKey(key: 'work_types', array: $stored, message: 'stored ' . $value);
		}

		$this->service->updateSettings(['work_types' => '[" Development ", "Meeting", "Support"]']);
		self::assertSame(expected: '["Development","Meeting","Support"]', actual: $stored['work_types']);

		$this->service->updateSettings(['work_types' => '[]']);
		self::assertSame(expected: '[]', actual: $stored['work_types']);

	}//end testWorkTypesRejectsDuplicates()

	/**
	 * A running timer saved through the user settings comes back from
	 * getSettings() for that user, and clearing it reads as no timer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-1.1
	 */
	public function testRunningTimerRoundTrips(): void {
		$values = $this->userValues();
		$user   = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->userSession->method('getUser')->willReturn($user);
		$this->appManager->method('isInstalled')->willReturn(false);

		self::assertNull(actual: $this->service->getSettings()['running_timer']);

		$timer    = ['task' => 'task-1', 'startedAt' => '2026-11-14T09:30:00+01:00'];
		$settings = $this->service->updateUserSettings(userId: 'anna', data: ['running_timer' => $timer]);
		self::assertSame(expected: $timer, actual: $settings['running_timer']);
		self::assertSame(expected: $timer, actual: $this->service->getSettings()['running_timer']);

		$settings = $this->service->updateUserSettings(userId: 'anna', data: ['running_timer' => null]);
		self::assertNull(actual: $settings['running_timer']);
		self::assertArrayNotHasKey(key: 'anna/running_timer', array: $values->stored);

	}//end testRunningTimerRoundTrips()

	/**
	 * The default project view saved through the user settings comes back from
	 * getSettings(); an unknown view leaves it as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	public function testDefaultViewRoundTrips(): void {
		$values = $this->userValues();
		$user   = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->userSession->method('getUser')->willReturn($user);
		$this->appManager->method('isInstalled')->willReturn(false);

		self::assertSame(expected: 'board', actual: $this->service->getSettings()['default_view']);

		$settings = $this->service->updateUserSettings(userId: 'anna', data: ['default_view' => 'list']);
		self::assertSame(expected: 'list', actual: $settings['default_view']);
		self::assertSame(expected: 'list', actual: $values->stored['anna/default_view']);

		$settings = $this->service->updateUserSettings(userId: 'anna', data: ['default_view' => 'kanban']);
		self::assertSame(expected: 'list', actual: $settings['default_view']);

	}//end testDefaultViewRoundTrips()

	/**
	 * A malformed running timer is refused and the running one is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-1.1
	 */
	public function testRunningTimerRejectsMalformedValue(): void {
		$values = $this->userValues();
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->service->updateUserSettings(userId: 'anna', data: ['running_timer' => ['task' => 'task-1', 'startedAt' => '2026-11-14T09:30:00Z']]);

		$malformed = [
			'{"task":"task-2"}',
			['task' => 'task-2', 'startedAt' => 'now'],
			['task' => '../x', 'startedAt' => '2026-11-14T09:30:00Z'],
			42,
		];
		foreach ($malformed as $value) {
			$this->service->updateUserSettings(userId: 'anna', data: ['running_timer' => $value]);
		}

		self::assertSame(expected: '{"task":"task-1","startedAt":"2026-11-14T09:30:00+00:00"}', actual: $values->stored['anna/running_timer']);

	}//end testRunningTimerRejectsMalformedValue()

	/**
	 * Back the mocked IConfig user values with an in-memory map.
	 *
	 * @return object An object whose `stored` holds the values by "user/key".
	 */
	private function userValues(): object {
		$values = new class {
			/**
			 * The stored values by "user/key".
			 *
			 * @var array<string,string>
			 */
			public array $stored = [];
		};
		$this->config->method('getUserValue')->willReturnCallback(
			function (string $user, string $app, string $key, mixed $default = '') use ($values): string {
				if (array_key_exists($user . '/' . $key, $values->stored) === true) {
					return $values->stored[$user . '/' . $key];
				}

				return (string)$default;
			}
		);
		$this->config->method('setUserValue')->willReturnCallback(
			function (string $user, string $app, string $key, string $value) use ($values): void {
				$values->stored[$user . '/' . $key] = $value;
			}
		);
		$this->config->method('deleteUserValue')->willReturnCallback(
			function (string $user, string $app, string $key) use ($values): void {
				unset($values->stored[$user . '/' . $key]);
			}
		);

		return $values;
	}//end userValues()

	/**
	 * Test isCurrentUserAdmin() returns true when user is in admin group.
	 *
	 * @return void
	 */
	public function testIsCurrentUserAdminReturnsTrueForAdmin(): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');

		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with('admin')->willReturn(true);

		self::assertTrue(condition: $this->service->isCurrentUserAdmin());

	}//end testIsCurrentUserAdminReturnsTrueForAdmin()

	/**
	 * Test isCurrentUserAdmin() returns false when no user is logged in.
	 *
	 * @return void
	 */
	public function testIsCurrentUserAdminReturnsFalseWithoutUser(): void {
		$this->userSession->method('getUser')->willReturn(null);

		self::assertFalse(condition: $this->service->isCurrentUserAdmin());

	}//end testIsCurrentUserAdminReturnsFalseWithoutUser()

	/**
	 * Test getSettings() merges admin settings into the full settings response.
	 *
	 * @return void
	 */
	public function testGetSettingsIncludesAdminKeys(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = ''): string {
					$values = [
						'register' => 'reg-123',
						'default_columns' => '["Sprint","Review","Done"]',
						'allow_project_creation' => 'admins',
					];
					return ($values[$key] ?? $default);
				}
			);

		$this->appManager->method('isInstalled')->with('openregister')->willReturn(true);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->service->getSettings();

		self::assertArrayHasKey(key: 'default_columns', array: $result);
		self::assertArrayHasKey(key: 'allow_project_creation', array: $result);
		self::assertSame(expected: 'admins', actual: $result['allow_project_creation']);
		self::assertTrue(condition: $result['openregisters']);

	}//end testGetSettingsIncludesAdminKeys()

	/**
	 * Test validateLeadHours() accepts in-range integers and rejects the rest.
	 *
	 * @return void
	 */
	public function testValidateLeadHoursBounds(): void {
		self::assertSame(expected: 1, actual: $this->service->validateLeadHours('1'));
		self::assertSame(expected: 24, actual: $this->service->validateLeadHours('24'));
		self::assertSame(expected: 336, actual: $this->service->validateLeadHours('336'));

		self::assertNull(actual: $this->service->validateLeadHours('0'));
		self::assertNull(actual: $this->service->validateLeadHours('337'));
		self::assertNull(actual: $this->service->validateLeadHours('1000'));
		self::assertNull(actual: $this->service->validateLeadHours('abc'));
		self::assertNull(actual: $this->service->validateLeadHours(''));
		self::assertNull(actual: $this->service->validateLeadHours('12.5'));
		self::assertNull(actual: $this->service->validateLeadHours('-5'));

	}//end testValidateLeadHoursBounds()

	/**
	 * Test getDueReminderLeadHours() returns the default 24 when unset.
	 *
	 * @return void
	 */
	public function testGetDueReminderLeadHoursDefault(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = ''): string {
					return $default;
				}
			);

		self::assertSame(expected: 24, actual: $this->service->getDueReminderLeadHours());

	}//end testGetDueReminderLeadHoursDefault()

	/**
	 * Test getDueReminderLeadHours() returns a stored, in-range value.
	 *
	 * @return void
	 */
	public function testGetDueReminderLeadHoursStored(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $default = ''): string {
					return ($key === 'due_reminder_lead_hours') ? '48' : $default;
				}
			);

		self::assertSame(expected: 48, actual: $this->service->getDueReminderLeadHours());

	}//end testGetDueReminderLeadHoursStored()

	/**
	 * Test leadHoursToDuration() formats the ISO-8601 window.
	 *
	 * @return void
	 */
	public function testLeadHoursToDuration(): void {
		// Moved to DueReminderWindowService alongside patch(); same assertions.
		$windowService = new DueReminderWindowService(
			appManager: $this->appManager,
			container: $this->container,
			logger: $this->logger,
		);

		self::assertSame(expected: 'PT24H', actual: $windowService->leadHoursToDuration(24));
		self::assertSame(expected: 'PT1H', actual: $windowService->leadHoursToDuration(1));
		self::assertSame(expected: 'PT336H', actual: $windowService->leadHoursToDuration(336));

	}//end testLeadHoursToDuration()

	/**
	 * Test setNotifyDueReminder(false) stores false AND writes the OR override.
	 *
	 * @return void
	 */
	public function testSetNotifyDueReminderOffWritesOverride(): void {
		$this->appManager->method('isInstalled')->with('openregister')->willReturn(true);

		$stored = [];
		$this->config->expects($this->once())
			->method('setUserValue')
			->willReturnCallback(
				function (string $userId, string $app, string $key, string $value) use (&$stored): void {
					$stored[$key] = $value;
				}
			);

		$prefService = new TestPreferenceServiceSpy();
		$this->container->method('get')->willReturn($prefService);

		$this->service->setNotifyDueReminder(userId: 'bob', enabled: false);

		self::assertSame(expected: 'false', actual: $stored['notify_due_reminder']);
		self::assertCount(expectedCount: 1, haystack: $prefService->calls);
		self::assertSame(expected: 'bob', actual: $prefService->calls[0]['userId']);
		self::assertSame(expected: 'task', actual: $prefService->calls[0]['schemaSlug']);
		self::assertSame(expected: 'taskDueSoon', actual: $prefService->calls[0]['notificationKey']);
		self::assertSame(expected: ['enabled' => false], actual: $prefService->calls[0]['override']);

	}//end testSetNotifyDueReminderOffWritesOverride()

	/**
	 * Test setNotifyDueReminder(true) stores true AND clears the OR override.
	 *
	 * @return void
	 */
	public function testSetNotifyDueReminderOnClearsOverride(): void {
		$this->appManager->method('isInstalled')->with('openregister')->willReturn(true);

		$this->config->expects($this->once())
			->method('setUserValue')
			->with('carol', Application::APP_ID, 'notify_due_reminder', 'true');

		$prefService = new TestPreferenceServiceSpy();
		$this->container->method('get')->willReturn($prefService);

		$this->service->setNotifyDueReminder(userId: 'carol', enabled: true);

		self::assertCount(expectedCount: 1, haystack: $prefService->calls);
		self::assertNull(actual: $prefService->calls[0]['override']);

	}//end testSetNotifyDueReminderOnClearsOverride()

	/**
	 * Test that the OR-unavailable path still stores the IConfig value and
	 * skips the override (no exception, returns false from the writer).
	 *
	 * @return void
	 */
	public function testSetNotifyDueReminderOpenRegisterUnavailable(): void {
		$this->appManager->method('isInstalled')->with('openregister')->willReturn(false);

		$this->config->expects($this->once())
			->method('setUserValue')
			->with('dave', Application::APP_ID, 'notify_due_reminder', 'false');

		// Container::get must never be reached when OR is unavailable.
		$this->container->expects($this->never())->method('get');

		$this->service->setNotifyDueReminder(userId: 'dave', enabled: false);

		self::assertFalse(condition: $this->service->writeDueReminderOverride('dave', ['enabled' => false]));

	}//end testSetNotifyDueReminderOpenRegisterUnavailable()

	/**
	 * Test isNotifyDueReminderEnabled() resolves the stored per-user value (default on).
	 *
	 * @return void
	 */
	public function testGetNotifyDueReminderDefaultsOn(): void {
		$this->config->method('getUserValue')
			->willReturnCallback(
				function (string $userId, string $app, string $key, string $default = ''): string {
					return $default;
				}
			);

		self::assertTrue(condition: $this->service->isNotifyDueReminderEnabled('eve'));

	}//end testGetNotifyDueReminderDefaultsOn()

	/**
	 * Test isNotifyDueReminderEnabled() returns false for a stored opt-out.
	 *
	 * @return void
	 */
	public function testGetNotifyDueReminderStoredOff(): void {
		$this->config->method('getUserValue')->willReturn('false');

		self::assertFalse(condition: $this->service->isNotifyDueReminderEnabled('frank'));

	}//end testGetNotifyDueReminderStoredOff()
	/**
	 * Saving admin settings: what is stored, in which order, and what each refused
	 * value logs, including the lead-hours path that also patches the reminder window.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 *
	 * @return void
	 */
	public function testSetAdminSettingsStoresValidValuesAndLogsRefusals(): void {
		$events = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(
				function (string $appId, string $key, string $value) use (&$events): bool {
					$events[] = ['store', $appId, $key, $value];
					return true;
				}
			);
		$this->appConfig->method('getValueString')->willReturnArgument(2);
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->userSession->method('getUser')->willReturn(null);
		foreach (['warning', 'info', 'error', 'debug'] as $level) {
			$this->logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use (&$events, $level): void {
					$events[] = [$level, $message, $context];
				}
			);
		}

		$this->service->updateSettings(
			[
				'due_reminder_lead_hours'   => 'abc',
				'status_report_period_days' => '400',
				'default_columns'           => '{not json',
			]
		);
		$this->service->updateSettings(['due_reminder_lead_hours' => '48', 'status_report_period_days' => '7']);

		self::assertSame(
			expected: [
				['warning', 'Planninq: invalid default_columns value rejected', ['raw' => '{not json']],
				['warning', 'Planninq: invalid due_reminder_lead_hours value rejected', ['raw' => 'abc']],
				['warning', 'Planninq: invalid status_report_period_days value rejected', ['raw' => '400']],
				['store', 'planninq', 'due_reminder_lead_hours', '48'],
				['info', 'Planninq: OpenRegister unavailable, lead-time window not patched on live schema', []],
				['store', 'planninq', 'status_report_period_days', '7'],
			],
			actual: $events
		);

	}//end testSetAdminSettingsStoresValidValuesAndLogsRefusals()

}//end class

/**
 * Test double recording NotificationPreferenceService::storeOverride calls.
 */
class TestPreferenceServiceSpy {

	/**
	 * Recorded storeOverride calls.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $calls = [];

	/**
	 * Record a storeOverride call.
	 *
	 * @param \OCA\OpenRegister\Kernel\Contracts\PreferenceWrite $write The write.
	 *
	 * @return void
	 */
	public function storeOverride(\OCA\OpenRegister\Kernel\Contracts\PreferenceWrite $write): void {
		$this->calls[] = [
			'userId' => $write->party,
			'schemaSlug' => $write->address->schemaSlug,
			'notificationKey' => $write->address->notificationKey,
			'override' => $write->value,
		];

	}//end storeOverride()
}//end class
