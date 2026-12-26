<?php

/**
 * Planninq Admin Settings
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One-line AppHost leaf class. Nextcloud instantiates the admin-settings panel
 * by the class name in info.xml `<settings><admin>`, and the
 * `#[AuthorizedAdminSetting(settings: AdminSettings::class)]` attribute on
 * LabelController is typed `class-string<IDelegatedSettings>` — a contract only
 * a real class can satisfy. So unlike the other AppHost leaf names (which stay
 * plain DI service-id strings in AppHostRegistration), this one
 * physically exists.
 *
 * Form rendering, the version initial-state and the IDelegatedSettings (#299)
 * fail-closed admin gating live in the engine base class; this class only adds
 * the settings payload to the initial state (admin-settings-tabs 3.3). AppHostRegistration::registerSettings() constructs it inside
 * a lazy factory closure, so the OpenRegister parent is still never autoloaded
 * at Nextcloud bootstrap — the lazy-by-construction invariant of ADR-040.
 *
 * @category Settings
 * @package  OCA\Planninq\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Planninq\Settings;

use OCA\OpenRegister\AppHost\Settings\AdminFormServices;
use OCA\OpenRegister\AppHost\Settings\GenericAdminSettings;
use OCA\OpenRegister\AppHost\Settings\SettingsPlacement;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;

/**
 * AppHost-backed admin settings panel for Planninq (ADR-040).
 *
 * @spec openspec/specs/admin-user-settings/spec.md
 * @spec openspec/specs/platform-baseline/spec.md#requirement-security-risks-show-in-the-nextcloud-administration-overview-req-plb-007
 */
class AdminSettings extends GenericAdminSettings {

	/**
	 * Where the settings payload goes: the initial state of this page.
	 *
	 * @var IInitialState
	 */
	private readonly IInitialState $pageState;

	/**
	 * Build the panel.
	 *
	 * @param SettingsPlacement  $placement       Where the panel sits.
	 * @param AdminFormServices  $services        The engine's form services.
	 * @param (\Closure():mixed)|null $settingsPayload Answers what GET /api/settings answers, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.3
	 */
	public function __construct(
		SettingsPlacement $placement,
		AdminFormServices $services,
		private readonly ?\Closure $settingsPayload=null
	) {
		parent::__construct(placement: $placement, services: $services);
		$this->pageState = $services->initialState;
	}//end __construct()

	/**
	 * The engine's form, with the settings the page would otherwise read first
	 * carried in the initial state (`settings`), so the open tab draws without
	 * waiting for that read behind the page's other requests.
	 *
	 * @return TemplateResponse
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.3
	 */
	public function getForm(): TemplateResponse {
		$response = parent::getForm();
		$payload  = $this->preloadedSettings();
		if ($payload !== null) {
			$this->pageState->provideInitialState('settings', $payload);
		}

		return $response;
	}//end getForm()

	/**
	 * The GET /api/settings answer when it is a 200 with an object, else null
	 * (the page then reads it itself, as before).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.3
	 */
	private function preloadedSettings(): ?array {
		if ($this->settingsPayload === null) {
			return null;
		}

		try {
			$response = ($this->settingsPayload)();
		} catch (\Throwable) {
			return null;
		}

		return $this->okData(response: $response);
	}//end preloadedSettings()

	/**
	 * The data of a 200 response that carries an object, else null.
	 *
	 * @param mixed $response What the settings endpoint answered.
	 *
	 * @return array<string, mixed>|null
	 */
	private function okData(mixed $response): ?array {
		if ($response instanceof JSONResponse === false || $response->getStatus() !== Http::STATUS_OK) {
			return null;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return null;
		}

		return $data;
	}//end okData()
}//end class
