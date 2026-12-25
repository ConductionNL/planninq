<?php
/**
 * Planninq setup-status initial-state listener.
 *
 * @category Listener
 * @package  OCA\Planninq\Listener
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

namespace OCA\Planninq\Listener;

use OCA\Planninq\Controller\SetupStatusReport;
use OCA\Planninq\Kernel\AppIdentity;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;
use Throwable;

/**
 * Puts the setup status into an administrator's SPA page. Without it the app shell
 * (nextcloud-vue useSetupStatus) asks GET /api/setup/status on every page open; it
 * reads `setup_status` instead when the page carries it, and asks as before when the
 * value is null or absent (everyone but a full administrator, delegated admins included).
 *
 * @template-implements IEventListener<BeforeTemplateRenderedEvent>
 *
 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
 */
class SetupStatusStateListener implements IEventListener {
	/**
	 * Initial-state key the shell reads.
	 *
	 * @var string
	 */
	public const STATE_KEY = 'setup_status';

	/**
	 * Constructor.
	 *
	 * @param IInitialState     $initialState This app's initial state.
	 * @param IUserSession      $userSession  The current session.
	 * @param IGroupManager     $groupManager Group manager, for the admin test.
	 * @param SetupStatusReport $setupStatus  The document GET /api/setup/status answers.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly SetupStatusReport $setupStatus,
	) {

	}//end __construct()

	/**
	 * Provide the setup status, lazily, for this app's SPA `index` page of a full administrator.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
	 */
	public function handle(Event $event): void {
		if ($this->isOwnIndexPage(event: $event) === false || $this->isAdmin() === false) {
			return;
		}

		$this->initialState->provideLazyInitialState(self::STATE_KEY, fn (): ?array => $this->status());

	}//end handle()

	/**
	 * Whether the event renders this app's SPA `index` page for a signed-in user.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool True for this app's index page.
	 *
	 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
	 */
	private function isOwnIndexPage(Event $event): bool {
		if (($event instanceof BeforeTemplateRenderedEvent) === false || $event->isLoggedIn() === false) {
			return false;
		}

		$response = $event->getResponse();
		return $response->getApp() === AppIdentity::APP_ID && $response->getTemplateName() === 'index';

	}//end isOwnIndexPage()

	/**
	 * Whether the current user is a full administrator.
	 *
	 * @return bool True for an administrator.
	 *
	 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
	 */
	private function isAdmin(): bool {
		$user = $this->userSession->getUser();
		return $user !== null && $this->groupManager->isAdmin($user->getUID()) === true;

	}//end isAdmin()

	/**
	 * The status document, or null when the report fails, so the shell asks the endpoint.
	 *
	 * @return array<string, mixed>|null The setup status, or null.
	 *
	 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
	 */
	public function status(): ?array {
		try {
			return $this->setupStatus->payload();
		} catch (Throwable) {
			return null;
		}

	}//end status()
}//end class
