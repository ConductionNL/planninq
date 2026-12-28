<?php

/**
 * Planninq Settings Service
 *
 * Service for managing Planninq application configuration and settings.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-1
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-2
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-3
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;
use OCA\OpenRegister\Kernel\Contracts\PreferenceWrite;
use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\MailIntake\MailIntakeSettings;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing Planninq application configuration and settings.
 *
 * @spec openspec/specs/admin-user-settings/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The two classes past the
 * threshold are openregister's PreferenceWrite and PreferenceAddress: value
 * objects the due-reminder override write must build to call
 * storeOverride(). They carry data and add no dependency to inject or mock.
 */
class SettingsService {

	/**
	 * Legacy configuration keys (register setup keys).
	 *
	 * @var array<string>
	 */
	private const CONFIG_KEYS = [
		'register',
	];

	/**
	 * Admin configuration keys with their default values.
	 *
	 * @var array<string,string>
	 */
	private const ADMIN_CONFIG_DEFAULTS = [
		'default_columns' => '["To do","In progress","Review","Done"]',
		'allow_project_creation' => 'all',
		'due_reminder_lead_hours' => '24',
		RiskScaleService::CONFIG_KEY => RiskScaleService::DEFAULT_SCALE,
		self::REPORT_PERIOD_KEY => '30',
		self::FINANCE_CATEGORIES_KEY => '["Personnel","Hired staff","Materials","Other"]',
		self::CREATION_GROUPS_KEY => '[]',
		self::REQUESTS_KEY => 'off',
		self::WORK_TYPES_KEY => '[]',
	];

	/**
	 * The kinds of work a time entry can record, a JSON list of names; empty means no work type field.
	 *
	 * @var string
	 */
	public const WORK_TYPES_KEY = 'work_types';

	/**
	 * Whether people who may not create a project may request one: `on` or `off`.
	 *
	 * @var string
	 */
	public const REQUESTS_KEY = 'project_requests';

	/**
	 * The groups whose members may create projects under the `groups` policy, a JSON list of group ids.
	 *
	 * @var string
	 */
	public const CREATION_GROUPS_KEY = 'project_creation_groups';

	/**
	 * The values of `allow_project_creation`.
	 *
	 * @var array<int,string>
	 */
	public const CREATION_POLICIES = ['all', 'admins', 'groups'];

	/**
	 * The user value holding a user's own order of pinned projects on the
	 * dashboard, a JSON list of project ids (portfolio-my-work-dashboard).
	 *
	 * @var string
	 */
	public const DASHBOARD_ORDER_KEY = 'dashboard_project_order';

	/**
	 * The most projects a user can pin on the dashboard.
	 *
	 * @var integer
	 */
	public const DASHBOARD_ORDER_MAX = 50;

	/**
	 * Days after which a project's latest status report counts as out of date.
	 *
	 * @var string
	 */
	public const REPORT_PERIOD_KEY = 'status_report_period_days';

	/**
	 * The cost categories every project's money is split into (portfolio-finance).
	 *
	 * @var string
	 */
	public const FINANCE_CATEGORIES_KEY = 'finance_categories';

	/**
	 * Slug of the OpenRegister schema carrying the due-soon reminder rule.
	 *
	 * @var string
	 */
	public const TASK_SCHEMA_SLUG = 'task';

	/**
	 * Notification rule key for the due-date reminder (paired with the
	 * `task_due_soon` subject key referenced by the user-settings spec).
	 *
	 * @var string
	 */
	public const DUE_REMINDER_RULE_KEY = 'taskDueSoon';

	/**
	 * Lower bound (inclusive) for the due-reminder lead time, in hours.
	 *
	 * @var int
	 */
	public const LEAD_HOURS_MIN = 1;

	/**
	 * Upper bound (inclusive) for the due-reminder lead time, in hours (2 weeks).
	 *
	 * @var int
	 */
	public const LEAD_HOURS_MAX = 336;

	/**
	 * The shape rules for submitted values.
	 *
	 * @var SettingValueValidator
	 */
	private SettingValueValidator $values;

	/**
	 * Constructor for the SettingsService.
	 *
	 * @param IAppConfig $appConfig The app config interface
	 * @param IConfig $config The user config interface
	 * @param IAppManager $appManager The app manager
	 * @param ContainerInterface $container The container
	 * @param IUserSession $userSession The user session
	 * @param LoggerInterface $logger The logger
	 * @param DueReminderWindowService $dueReminderWindow The live-schema due-reminder window patcher
	 * @param ProjectPolicySchemaService $policySchema Writes the reviewers of project requests into the live schema.
	 * @param CreationPolicyService $creationPolicy Who may create and who may request a project.
	 * @param MailIntakeSettings|null $mailIntake The mailbox that turns mail into tasks (tasks-create-by-email).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IConfig $config,
		private IAppManager $appManager,
		private ContainerInterface $container,
		private IUserSession $userSession,
		private LoggerInterface $logger,
		private DueReminderWindowService $dueReminderWindow,
		private ProjectPolicySchemaService $policySchema,
		private CreationPolicyService $creationPolicy,
		private ?MailIntakeSettings $mailIntake = null,
	) {
		$this->values = new SettingValueValidator();
	}//end __construct()

	/**
	 * Check whether OpenRegister is installed and available.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-5
	 */
	public function isOpenRegisterAvailable(): bool {
		return $this->appManager->isInstalled('openregister');
	}//end isOpenRegisterAvailable()

	/**
	 * Check whether the current user has Nextcloud admin privileges.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	public function isCurrentUserAdmin(): bool {
		return $this->creationPolicy->isAdmin();
	}//end isCurrentUserAdmin()

	/**
	 * Check whether the current user is allowed to create a project.
	 *
	 * Enforces the `allow_project_creation` admin setting server-side.
	 * 'all' (default) — any authenticated user may create a project.
	 * 'admins' — only Nextcloud admins may create a project.
	 *
	 * This is the server-side enforcement for the client-side `canCreateProject`
	 * computed property in ProjectList.vue (closes #H2).
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	public function canCurrentUserCreateProject(): bool {
		return $this->creationPolicy->canCreate();
	}//end canCurrentUserCreateProject()

	/**
	 * Whether the current user may request a project: requests are on and the user may not create one.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.1
	 */
	public function canCurrentUserRequestProject(): bool {
		return $this->creationPolicy->canRequest();
	}//end canCurrentUserRequestProject()

	/**
	 * A submitted setting as it is stored: name lists and creation policy checked; null to refuse it.
	 *
	 * @param string $key   The setting key.
	 * @param string $value The submitted value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-2.1
	 */
	private function normalisedValue(string $key, string $value): ?string {
		$listed = $this->validatedNameList(key: $key, raw: $value);
		if ($listed === false) {
			return null;
		}

		if ($listed !== null) {
			$value = $listed;
		}

		return $this->creationPolicy->normalise(key: $key, value: $value);
	}//end normalisedValue()

	/**
	 * Retrieve all admin settings with defaults applied.
	 *
	 * Reads each key in ADMIN_CONFIG_DEFAULTS from IAppConfig, falling back to
	 * the defined default when no value has been stored yet.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	public function getAdminSettings(): array {
		$settings = [];
		foreach (self::ADMIN_CONFIG_DEFAULTS as $key => $default) {
			$settings[$key] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, $default);
		}

		return $settings;
	}//end getAdminSettings()

	/**
	 * The normalised value of a setting that holds a list of names, false when
	 * the list is refused, null when the key holds no list of names.
	 *
	 * @param string $key The setting key.
	 * @param string $raw The submitted value.
	 *
	 * @return string|false|null
	 *
	 * @spec openspec/changes/portfolio-finance/tasks.md#task-1.2
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	private function validatedNameList(string $key, string $raw): string|false|null {
		$validated = match ($key) {
			'default_columns' => $this->values->nonEmptyNames(raw: $raw),
			self::FINANCE_CATEGORIES_KEY => $this->values->distinctNames(raw: $raw),
			self::WORK_TYPES_KEY => $this->values->optionalNames(raw: $raw, maxLength: WorkTypeService::MAX_NAME_LENGTH),
			default => '',
		};
		if ($validated === '') {
			return null;
		}

		return ($validated ?? false);
	}//end validatedNameList()

	/**
	 * Store admin settings. Unknown keys are silently ignored.
	 * Validates default_columns JSON shape before persisting; rejects malformed values.
	 *
	 * Internal use only — callers outside this class must go through updateSettings(),
	 * which enforces the admin authorization check at the controller layer.
	 *
	 * @param array<string,mixed> $settings Settings to persist
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	private function setAdminSettings(array $settings): void {
		foreach (array_keys(self::ADMIN_CONFIG_DEFAULTS) as $key) {
			if (array_key_exists($key, $settings) === true) {
				$this->storeAdminSetting(key: $key, value: (string)$settings[$key]);
			}
		}

	}//end setAdminSettings()

	/**
	 * Store one submitted admin setting, or log and skip it when it is invalid.
	 *
	 * @param string $key   The setting key.
	 * @param string $value The submitted value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	private function storeAdminSetting(string $key, string $value): void {
		$accepted = $this->acceptedAdminValue(key: $key, value: $value);
		if ($accepted === null) {
			return;
		}

		if ($key === 'due_reminder_lead_hours') {
			$this->storeLeadHours(value: $accepted);
			return;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $accepted);
	}//end storeAdminSetting()

	/**
	 * The value to store for an admin setting, or null (logged) when it is invalid.
	 *
	 * @param string $key   The setting key.
	 * @param string $value The submitted value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	private function acceptedAdminValue(string $key, string $value): ?string {
		$normalised = $this->normalisedValue(key: $key, value: $value);
		if ($normalised === null) {
			$this->logger->warning('Planninq: invalid ' . $key . ' value rejected', ['raw' => $value]);
			return null;
		}

		if ($key !== self::REPORT_PERIOD_KEY) {
			return $normalised;
		}

		return $this->acceptedReportPeriod(value: $normalised);
	}//end acceptedAdminValue()

	/**
	 * The status report period as whole days from 1 to 365, or null (logged) when it is out of range.
	 *
	 * @param string $value The normalised value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	private function acceptedReportPeriod(string $value): ?string {
		$days = $this->values->wholeNumber(raw: $value, min: 1, max: 365);
		if ($days === null) {
			$this->logger->warning('Planninq: invalid status_report_period_days value rejected', ['raw' => $value]);
			return null;
		}

		return (string)$days;
	}//end acceptedReportPeriod()

	/**
	 * Store the due reminder lead time and patch the live task schema rule, or log and skip an invalid one.
	 *
	 * @param string $value The normalised value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	private function storeLeadHours(string $value): void {
		$validated = $this->validateLeadHours(raw: $value);
		if ($validated === null) {
			$this->logger->warning(
				'Planninq: invalid due_reminder_lead_hours value rejected',
				['raw' => $value]
			);
			return;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, 'due_reminder_lead_hours', (string)$validated);
		// Reflect the new lead window on the live task schema rule.
		$this->dueReminderWindow->patch(hours: $validated);
	}//end storeLeadHours()

	/**
	 * Validate the due_reminder_lead_hours value before persisting.
	 *
	 * Must be a numeric integer string within the accepted range
	 * (LEAD_HOURS_MIN..LEAD_HOURS_MAX). Returns the validated integer on
	 * success or null when validation fails (caller should reject).
	 *
	 * @param string $raw Raw value submitted by the client
	 *
	 * @return int|null Validated lead hours, or null on validation failure
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#3
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function validateLeadHours(string $raw): ?int {
		return $this->values->wholeNumber(raw: $raw, min: self::LEAD_HOURS_MIN, max: self::LEAD_HOURS_MAX);
	}//end validateLeadHours()

	/**
	 * Resolve the effective due-reminder lead time in hours.
	 *
	 * @return int The configured lead time, or the default (24) when unset.
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#3
	 */
	public function getDueReminderLeadHours(): int {
		$stored = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'due_reminder_lead_hours',
			self::ADMIN_CONFIG_DEFAULTS['due_reminder_lead_hours']
		);

		$validated = $this->validateLeadHours(raw: $stored);
		if ($validated === null) {
			return (int)self::ADMIN_CONFIG_DEFAULTS['due_reminder_lead_hours'];
		}

		return $validated;
	}//end getDueReminderLeadHours()

	/**
	 * Retrieve all current settings (admin + metadata).
	 *
	 * Returns a flat array containing all app config values plus metadata
	 * fields (openregisters, isAdmin) consumed by the frontend.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	public function getSettings(): array {
		$settings = [];
		foreach (self::CONFIG_KEYS as $key) {
			$settings[$key] = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
		}

		return array_merge(
			$settings,
			$this->getAdminSettings(),
			$this->currentUserSettings(),
			[
				'openregisters' => $this->isOpenRegisterAvailable(),
				'isAdmin' => $this->isCurrentUserAdmin(),
				'canCreateProject' => $this->canCurrentUserCreateProject(),
				'canRequestProject' => $this->canCurrentUserRequestProject(),
			],
			$this->creationPolicy->missingGroups(),
			$this->mailIntakeSettings()
		);
	}//end getSettings()

	/**
	 * The signed-in user's personal settings, or none when nobody is signed in.
	 *
	 * @return array<string,mixed>
	 */
	private function currentUserSettings(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}

		$userId = $user->getUID();
		return [
			'notify_due_reminder'                  => $this->isNotifyDueReminderEnabled(userId: $userId),
			self::DASHBOARD_ORDER_KEY              => $this->getDashboardProjectOrder(userId: $userId),
			BoardViewPreferenceService::KEY        => $this->boardViews()->views(userId: $userId),
			RunningTimerPreferenceService::KEY     => $this->runningTimer()->get(userId: $userId),
			DefaultViewPreferenceService::KEY      => $this->defaultView()->get(userId: $userId),
		];
	}//end currentUserSettings()

	/**
	 * The mail intake settings for the current user: every key for an admin,
	 * whether intake is on and its address for everyone else, who needs those
	 * to show a project's task address. There is never a password among them.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/specs/task-mail-intake/spec.md#requirement-an-admin-connects-a-mailbox-for-task-intake
	 */
	private function mailIntakeSettings(): array {
		if ($this->mailIntake === null) {
			return [];
		}

		$settings = $this->mailIntake->get();
		if ($this->isCurrentUserAdmin() === true) {
			return $settings;
		}

		return [
			MailIntakeSettings::ENABLED => $settings[MailIntakeSettings::ENABLED],
			MailIntakeSettings::ADDRESS => $settings[MailIntakeSettings::ADDRESS],
		];
	}//end mailIntakeSettings()

	/**
	 * Update the current user's personal settings (notification toggles).
	 *
	 * Distinct from updateSettings() (admin-only IAppConfig). This path is
	 * available to any authenticated user for their own per-user preferences.
	 *
	 * @param string $userId The user UID.
	 * @param array<string,mixed> $data The data to update.
	 *
	 * @return array<string,mixed> The updated settings.
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#1
	 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
	 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-1.1
	 */
	public function updateUserSettings(string $userId, array $data): array {
		if (array_key_exists('notify_due_reminder', $data) === true) {
			$enabled = filter_var($data['notify_due_reminder'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
			$this->setNotifyDueReminder(userId: $userId, enabled: ($enabled !== false));
		}

		if (array_key_exists(self::DASHBOARD_ORDER_KEY, $data) === true) {
			$this->saveDashboardOrder(userId: $userId, order: $data[self::DASHBOARD_ORDER_KEY]);
		}

		if (array_key_exists(RunningTimerPreferenceService::KEY, $data) === true) {
			$this->runningTimer()->save(userId: $userId, value: $data[RunningTimerPreferenceService::KEY]);
		}

		if (array_key_exists(DefaultViewPreferenceService::KEY, $data) === true) {
			$this->defaultView()->save(userId: $userId, value: $data[DefaultViewPreferenceService::KEY]);
		}

		$view = ($data['board_view'] ?? null);
		if (is_array($view) === true && is_string($view['project'] ?? null) === true) {
			$this->boardViews()->save(userId: $userId, projectId: $view['project'], view: $view);
		}

		return $this->getSettings();
	}//end updateUserSettings()

	/**
	 * Store a dashboard project order given as a list or as its JSON; anything else is ignored.
	 *
	 * @param string $userId The user UID.
	 * @param mixed  $order  The order, a list of project ids or its JSON.
	 *
	 * @return void
	 */
	private function saveDashboardOrder(string $userId, mixed $order): void {
		if (is_string($order) === true) {
			$order = json_decode($order, true);
		}

		if (is_array($order) === true) {
			$this->setDashboardProjectOrder(userId: $userId, order: $order);
		}
	}//end saveDashboardOrder()

	/**
	 * The per-person default project view store, on this service's IConfig.
	 *
	 * @return DefaultViewPreferenceService
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	private function defaultView(): DefaultViewPreferenceService {
		return new DefaultViewPreferenceService(config: $this->config);
	}//end defaultView()

	/**
	 * The per-person board view store, on this service's IConfig.
	 *
	 * @return BoardViewPreferenceService
	 *
	 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
	 */
	private function boardViews(): BoardViewPreferenceService {
		return new BoardViewPreferenceService(config: $this->config);
	}//end boardViews()

	/**
	 * The per-person running timer store, on this service's IConfig.
	 *
	 * @return RunningTimerPreferenceService
	 *
	 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-1.1
	 */
	private function runningTimer(): RunningTimerPreferenceService {
		return new RunningTimerPreferenceService(config: $this->config);
	}//end runningTimer()

	/**
	 * A user's own order of pinned dashboard projects.
	 *
	 * @param string $userId The user UID.
	 *
	 * @return array<int,string> Project ids, pinned first to last.
	 *
	 * @spec openspec/changes/portfolio-my-work-dashboard/tasks.md#task-3.1
	 */
	public function getDashboardProjectOrder(string $userId): array {
		$raw     = $this->config->getUserValue($userId, AppIdentity::APP_ID, self::DASHBOARD_ORDER_KEY, '[]');
		$decoded = json_decode((string) $raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return $this->cleanProjectOrder(order: $decoded);
	}//end getDashboardProjectOrder()

	/**
	 * Store a user's own order of pinned dashboard projects.
	 *
	 * @param string            $userId The user UID.
	 * @param array<mixed,mixed> $order  Project ids, pinned first to last.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portfolio-my-work-dashboard/tasks.md#task-3.1
	 */
	public function setDashboardProjectOrder(string $userId, array $order): void {
		$this->config->setUserValue(
			$userId,
			AppIdentity::APP_ID,
			self::DASHBOARD_ORDER_KEY,
			(string) json_encode($this->cleanProjectOrder(order: $order))
		);
	}//end setDashboardProjectOrder()

	/**
	 * Non-empty string ids, first occurrence kept, at most DASHBOARD_ORDER_MAX.
	 *
	 * @param array<mixed,mixed> $order The ids as given.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/changes/portfolio-my-work-dashboard/tasks.md#task-3.1
	 */
	private function cleanProjectOrder(array $order): array {
		$clean = [];
		foreach ($order as $id) {
			if (is_string($id) === true && $id !== '' && in_array($id, $clean, true) === false) {
				$clean[] = $id;
			}
		}

		return array_slice($clean, 0, self::DASHBOARD_ORDER_MAX);
	}//end cleanProjectOrder()

	/**
	 * Update settings with the provided data.
	 *
	 * @param array<string,mixed> $data The data to update
	 *
	 * @return array<string,mixed> The updated settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-4
	 */
	public function updateSettings(array $data): array {
		foreach (self::CONFIG_KEYS as $key) {
			if (isset($data[$key]) === true) {
				$this->appConfig->setValueString(AppIdentity::APP_ID, $key, (string)$data[$key]);
			}
		}

		$this->setAdminSettings(settings: $data);
		$this->mailIntake?->update(data: $data);

		// The reviewers of project requests follow the creation policy.
		if (array_key_exists('allow_project_creation', $data) === true || array_key_exists(self::CREATION_GROUPS_KEY, $data) === true) {
			$this->policySchema->apply(groups: $this->creationPolicy->reviewerGroups());
		}

		return $this->getSettings();
	}//end updateSettings()

	/**
	 * Read the current user's notify_due_reminder preference.
	 *
	 * Backed by OCP\IConfig per-user value; defaults to enabled.
	 *
	 * @param string $userId The user UID.
	 *
	 * @return bool True when the user wants due-date reminders (default), false when opted out.
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#1
	 */
	public function isNotifyDueReminderEnabled(string $userId): bool {
		$value = $this->config->getUserValue($userId, AppIdentity::APP_ID, 'notify_due_reminder', 'true');
		return ($value !== 'false');
	}//end isNotifyDueReminderEnabled()

	/**
	 * Persist a user's notify_due_reminder preference and write it through to
	 * the OpenRegister notification engine's override-only per-(schema, rule)
	 * user preference for (task, taskDueSoon).
	 *
	 * Toggling OFF stores `false` AND writes the OR override `{"enabled": false}`.
	 * Toggling ON stores `true` AND clears the OR override (null) so the user
	 * falls through to the schema default rather than pinning a stale value.
	 *
	 * The OR override write is best-effort: when OpenRegister is unavailable the
	 * IConfig value is still stored, the failure is logged, and the override is
	 * skipped (reconciled later by the repair step / next toggle).
	 *
	 * @param string $userId The user UID.
	 * @param bool $enabled Whether due-date reminders are enabled for this user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#1
	 */
	public function setNotifyDueReminder(string $userId, bool $enabled): void {
		$storedValue = 'false';
		if ($enabled === true) {
			$storedValue = 'true';
		}

		$this->config->setUserValue(
			$userId,
			AppIdentity::APP_ID,
			'notify_due_reminder',
			$storedValue
		);

		// ON clears the override (null → schema default); OFF writes {"enabled": false}.
		$override = ['enabled' => false];
		if ($enabled === true) {
			$override = null;
		}

		$this->writeDueReminderOverride(userId: $userId, override: $override);

	}//end setNotifyDueReminder()

	/**
	 * Resolve the OpenRegister NotificationPreferenceService from the container,
	 * or null when OpenRegister is unavailable / the class cannot be resolved.
	 *
	 * @return object|null The OR preference service, or null.
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#1
	 */
	public function getNotificationPreferenceService(): ?object {
		if ($this->isOpenRegisterAvailable() === false) {
			return null;
		}

		try {
			return $this->container->get('OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceService');
		} catch (\Throwable $e) {
			$this->logger->info('Planninq: NotificationPreferenceService unavailable', ['exception' => $e->getMessage()]);
			return null;
		}

	}//end getNotificationPreferenceService()

	/**
	 * Write (or clear) the OpenRegister per-user notification override for
	 * (task, taskDueSoon). Guarded gracefully when OpenRegister is unavailable.
	 *
	 * @param string $userId The user UID.
	 * @param array<string, mixed>|null $override Override body, or null to clear.
	 *
	 * @return bool True when the override was written/cleared, false when skipped.
	 *
	 * @spec openspec/changes/due-date-reminder-dispatch/tasks.md#1
	 */
	public function writeDueReminderOverride(string $userId, ?array $override): bool {
		$preferenceService = $this->getNotificationPreferenceService();
		if ($preferenceService === null) {
			return $this->noteOverrideSkipped(userId: $userId);
		}

		try {
			$preferenceService->storeOverride(write: $this->dueReminderWrite(userId: $userId, override: $override));
			return true;
		} catch (\Throwable $e) {
			return $this->warnOverrideFailed(userId: $userId, error: $e);
		}
	}//end writeDueReminderOverride()

	/**
	 * Log that a due-reminder override was skipped because OpenRegister is unavailable.
	 *
	 * @param string $userId The user.
	 *
	 * @return bool Always false: the override was not stored.
	 */
	private function noteOverrideSkipped(string $userId): bool {
		$this->logger->info(
			'Planninq: OpenRegister unavailable, notify_due_reminder override skipped',
			['user' => $userId]
		);

		return false;
	}//end noteOverrideSkipped()

	/**
	 * Log a failed due-reminder override write.
	 *
	 * @param string     $userId The user.
	 * @param \Throwable $error  What went wrong.
	 *
	 * @return bool Always false: the override was not stored.
	 */
	private function warnOverrideFailed(string $userId, \Throwable $error): bool {
		$this->logger->warning(
			'Planninq: failed to write notify_due_reminder OR override',
			['user' => $userId, 'exception' => $error->getMessage()]
		);

		return false;
	}//end warnOverrideFailed()

	/**
	 * The preference write that stores a user's due-reminder override.
	 *
	 * @param string                    $userId   The user.
	 * @param array<string,mixed>|null $override The override, or null to clear it.
	 *
	 * @return PreferenceWrite
	 */
	private function dueReminderWrite(string $userId, ?array $override): PreferenceWrite {
		$address = new PreferenceAddress(
			schemaSlug: self::TASK_SCHEMA_SLUG,
			notificationKey: self::DUE_REMINDER_RULE_KEY
		);

		return new PreferenceWrite(party: $userId, address: $address, value: $override);
	}//end dueReminderWrite()
}//end class
