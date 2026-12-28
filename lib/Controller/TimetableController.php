<?php

/**
 * Planninq Timetable Controller
 *
 * The HTTP doors onto the school timetable planninq holds (decision D10):
 * a signed-in user reads the sessions of a cohort, group or teacher that the
 * schema's read rule lets them see (planninq#711), and an admin can upsert a batch by hand, for example to load an export while the
 * rostering adapter is still dormant. Every rule lives in
 * {@see \OCA\Planninq\Service\TimetableSessionService}; this class only
 * translates HTTP into a service call and the service's exceptions into
 * status codes (ADR-105). Contract:
 * `openspec/changes/school-timetable-target/contract.md`.
 *
 * @category Controller
 * @package  OCA\Planninq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-signed-in-users-read-sessions-over-http-only-admins-upsert-req-006
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use InvalidArgumentException;
use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\SettingsService;
use OCA\Planninq\Service\TimetableSessionService;
use OCA\Planninq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * Reads and upserts timetable sessions over HTTP.
 *
 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-signed-in-users-read-sessions-over-http-only-admins-upsert-req-006
 * @spec openspec/specs/platform-baseline/spec.md#requirement-sign-in-is-the-nextcloud-sign-in-req-plb-005
 * @spec openspec/specs/platform-baseline/spec.md#requirement-the-second-factor-guards-every-planninq-route-req-plb-006
 */
class TimetableController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request         The request.
	 * @param IUserSession            $userSession     The current user session.
	 * @param TimetableSessionService $sessions        The timetable rules.
	 * @param SettingsService         $settingsService Answers whether the caller is an admin.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly TimetableSessionService $sessions,
		private readonly SettingsService $settingsService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List the sessions of a cohort, group or teacher, optionally in a window.
	 *
	 * @param string|null $cohortId         Fleet cohort id.
	 * @param string|null $groupReference   The school's group code.
	 * @param string|null $teacherUserId    The teacher's Nextcloud user id.
	 * @param string|null $teacherReference The school's teacher code.
	 * @param string|null $from             ISO 8601 window start.
	 * @param string|null $to               ISO 8601 window end.
	 * @param int|null    $limit            Maximum rows (default 500, capped at 1,000).
	 * @param bool|null   $includeDrafts    Include draft lessons the caller may read (default false).
	 *
	 * @return JSONResponse 200 with results; 400 on bad criteria; 401 without a user; 503 without OpenRegister.
	 *
	 * @no-admin-idor-exempt TimetableSessionService::list() reads through OpenRegister with RBAC on,
	 *   so the timetableSession read rule answers the per-row question for this caller: admins read
	 *   every lesson, the planninq-timetable group every published one, a teacher reads the lessons whose
	 *   teacherUserId is their own, and any other signed-in user gets an empty list (planninq#711).
	 *   The mandatory identity filter bounds the read.
	 *
	 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-signed-in-users-read-sessions-over-http-only-admins-upsert-req-006
	 * @spec openspec/changes/timetable-draft-review/specs/timetable-draft-review/spec.md#requirement-drafts-are-returned-only-when-the-caller-asks-for-them
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function sessions(
		?string $cohortId = null,
		?string $groupReference = null,
		?string $teacherUserId = null,
		?string $teacherReference = null,
		?string $from = null,
		?string $to = null,
		?int $limit = null,
		?bool $includeDrafts = null,
	): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		$criteria = self::givenCriteria(
			criteria: [
				'cohortId' => $cohortId,
				'groupReference' => $groupReference,
				'teacherUserId' => $teacherUserId,
				'teacherReference' => $teacherReference,
				'from' => $from,
				'to' => $to,
				'limit' => $limit,
				'includeDrafts' => $includeDrafts,
			]
		);

		return $this->sessionsResponse(criteria: $criteria, window: ['from' => $from, 'to' => $to]);
	}//end sessions()

	/**
	 * The criteria the caller gave: neither null nor empty.
	 *
	 * @param array<string, mixed> $criteria Every criterion, given or not.
	 *
	 * @return array<string, mixed> The given ones.
	 */
	private static function givenCriteria(array $criteria): array {
		return array_filter($criteria, static fn (mixed $value): bool => $value !== null && $value !== '');
	}//end givenCriteria()

	/**
	 * The sessions matching the criteria, with their count and the window
	 * asked for; 400 for bad criteria, 503 without OpenRegister.
	 *
	 * @param array<string, mixed>                       $criteria The criteria that were given.
	 * @param array{from: string|null, to: string|null} $window   The window asked for.
	 *
	 * @return JSONResponse The response.
	 */
	private function sessionsResponse(array $criteria, array $window): JSONResponse {
		return $this->answer(
			call: function () use ($criteria, $window): array {
				$results = $this->sessions->list(criteria: $criteria);
				return [
					'results' => $results,
					'total' => count($results),
					'window' => $window,
				];
			}
		);
	}//end sessionsResponse()

	/**
	 * Upsert one batch of sessions from one source. Admins only.
	 *
	 * Nextcloud's admin middleware refuses everyone else before this runs; the
	 * explicit check below is defence in depth, as in LabelController.
	 *
	 * @return JSONResponse 200 with the upsert result; 400 on a bad body; 403 for a non-admin; 503 without OpenRegister.
	 *
	 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-signed-in-users-read-sessions-over-http-only-admins-upsert-req-006
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function upsert(): JSONResponse {
		$sourceSystem = $this->request->getParam('sourceSystem');
		$rows         = $this->request->getParam('sessions');
		$refusal      = $this->adminRefusal(message: 'Only an admin can load a timetable by hand.')
			?? self::upsertBodyRefusal(sourceSystem: $sourceSystem, rows: $rows);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->answer(call: fn (): array => $this->sessions->upsert(sourceSystem: $sourceSystem, sessions: $rows));
	}//end upsert()

	/**
	 * Why an upsert body is refused, or null when it names a source and lists the lessons.
	 *
	 * @param mixed $sourceSystem The posted source system.
	 * @param mixed $rows         The posted lessons.
	 *
	 * @return JSONResponse|null 400 with the reason, or null.
	 */
	private static function upsertBodyRefusal(mixed $sourceSystem, mixed $rows): ?JSONResponse {
		if (self::isNamed(value: $sourceSystem) === false) {
			return new JSONResponse(['error' => 'Name the source system of this delivery.'], Http::STATUS_BAD_REQUEST);
		}

		if (is_array($rows) === false || array_is_list($rows) === false) {
			return new JSONResponse(['error' => 'Send the lessons as a list under sessions.'], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end upsertBodyRefusal()

	/**
	 * Whether a posted value is a string with more than whitespace in it.
	 *
	 * @param mixed $value The posted value.
	 *
	 * @return bool
	 */
	private static function isNamed(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isNamed()

	/**
	 * Publish the drafts of one source in a window. Admins only.
	 *
	 * Nextcloud's admin middleware refuses everyone else before this runs; the
	 * explicit check below is defence in depth, as in upsert().
	 *
	 * @return JSONResponse 200 with contractVersion, published and failed; 400 on a bad body; 403 for a non-admin; 503 without OpenRegister.
	 *
	 * @spec openspec/changes/timetable-draft-review/specs/timetable-draft-review/spec.md#requirement-an-admin-publishes-the-drafts-of-one-source-in-a-date-window
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function publish(): JSONResponse {
		$refusal = $this->adminRefusal(message: 'Only an admin can publish a timetable.');
		if ($refusal !== null) {
			return $refusal;
		}

		$sourceSystem = $this->request->getParam('sourceSystem');
		$from         = $this->request->getParam('from');
		$to           = $this->request->getParam('to');
		if (is_string($sourceSystem) === false || is_string($from) === false || is_string($to) === false) {
			return new JSONResponse(['error' => 'Send sourceSystem, from and to.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->answer(call: fn (): array => $this->sessions->publish(sourceSystem: $sourceSystem, from: $from, to: $to));
	}//end publish()

	/**
	 * 403 with the message when the caller is not an admin, else null.
	 *
	 * @param string $message Why a non-admin is refused.
	 *
	 * @return JSONResponse|null
	 */
	private function adminRefusal(string $message): ?JSONResponse {
		if ($this->settingsService->isCurrentUserAdmin() === true) {
			return null;
		}

		return new JSONResponse(['error' => $message], Http::STATUS_FORBIDDEN);
	}//end adminRefusal()

	/**
	 * Run a timetable call: 200 with its answer, 400 for bad input, 503 without OpenRegister.
	 *
	 * @param callable(): array $call The service call.
	 *
	 * @return JSONResponse
	 */
	private function answer(callable $call): JSONResponse {
		try {
			return new JSONResponse($call());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end answer()
}//end class
