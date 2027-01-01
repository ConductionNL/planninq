<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use InvalidArgumentException;
use OCA\Planninq\Controller\TimetableController;
use OCA\Planninq\Service\SettingsService;
use OCA\Planninq\Service\TimetableSessionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the timetable routes answer: the admin check, the body checks, and the
 * status each service outcome maps to.
 */
#[AllowMockObjectsWithoutExpectations]
class TimetableControllerCasesTest extends TestCase {
	private IRequest $request;
	private IUserSession $userSession;
	private TimetableSessionService $sessions;
	private SettingsService $settings;
	private TimetableController $controller;

	protected function setUp(): void {
		$this->request     = $this->createMock(IRequest::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->sessions    = $this->createMock(TimetableSessionService::class);
		$this->settings    = $this->createMock(SettingsService::class);
		$this->controller  = new TimetableController($this->request, $this->userSession, $this->sessions, $this->settings);
	}

	/**
	 * Answer request parameters from a map.
	 *
	 * @param array<string, mixed> $params The posted parameters.
	 */
	private function posting(array $params): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => $params[$key] ?? null);
	}

	private function asAdmin(bool $admin): void {
		$this->settings->method('isCurrentUserAdmin')->willReturn($admin);
	}

	public function testANonAdminCannotUpsert(): void {
		$this->asAdmin(false);
		$this->posting(['sourceSystem' => 'zermelo', 'sessions' => []]);
		$this->sessions->expects($this->never())->method('upsert');

		$response = $this->controller->upsert();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Only an admin can load a timetable by hand.'], $response->getData());
	}

	public function testAnUpsertWithoutASourceIsRefused(): void {
		$this->asAdmin(true);
		$this->posting(['sourceSystem' => '  ', 'sessions' => []]);
		$this->sessions->expects($this->never())->method('upsert');

		$response = $this->controller->upsert();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Name the source system of this delivery.'], $response->getData());
	}

	public function testAnUpsertWhoseLessonsAreNoListIsRefused(): void {
		$this->asAdmin(true);
		$this->posting(['sourceSystem' => 'zermelo', 'sessions' => ['a' => 1]]);
		$this->sessions->expects($this->never())->method('upsert');

		$response = $this->controller->upsert();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Send the lessons as a list under sessions.'], $response->getData());
	}

	public function testAnAdminUpsertAnswersTheServiceResult(): void {
		$this->asAdmin(true);
		$this->posting(['sourceSystem' => 'zermelo', 'sessions' => [['id' => 'l1']]]);
		$this->sessions->expects($this->once())->method('upsert')
			->with('zermelo', [['id' => 'l1']])
			->willReturn(['created' => 1]);

		$response = $this->controller->upsert();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['created' => 1], $response->getData());
	}

	public function testAnUpsertTheServiceRefusesIsA400(): void {
		$this->asAdmin(true);
		$this->posting(['sourceSystem' => 'zermelo', 'sessions' => []]);
		$this->sessions->method('upsert')->willThrowException(new InvalidArgumentException('Lesson 1 has no start.'));

		$response = $this->controller->upsert();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Lesson 1 has no start.'], $response->getData());
	}

	public function testAnUpsertWithoutOpenRegisterIsA503(): void {
		$this->asAdmin(true);
		$this->posting(['sourceSystem' => 'zermelo', 'sessions' => []]);
		$this->sessions->method('upsert')->willThrowException(new RuntimeException('OpenRegister is not available.'));

		$response = $this->controller->upsert();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
	}

	public function testANonAdminCannotPublish(): void {
		$this->asAdmin(false);
		$this->sessions->expects($this->never())->method('publish');

		$response = $this->controller->publish();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Only an admin can publish a timetable.'], $response->getData());
	}

	public function testAPublishWithoutAWindowIsRefused(): void {
		$this->asAdmin(true);
		$this->posting(['sourceSystem' => 'zermelo', 'from' => '2026-01-05']);
		$this->sessions->expects($this->never())->method('publish');

		$response = $this->controller->publish();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Send sourceSystem, from and to.'], $response->getData());
	}

	public function testAnAdminPublishAnswersTheServiceResult(): void {
		$this->asAdmin(true);
		$this->posting(['sourceSystem' => 'zermelo', 'from' => '2026-01-05', 'to' => '2026-01-09']);
		$this->sessions->expects($this->once())->method('publish')
			->with('zermelo', '2026-01-05', '2026-01-09')
			->willReturn(['published' => 3, 'failed' => 0]);

		$response = $this->controller->publish();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['published' => 3, 'failed' => 0], $response->getData());
	}

	public function testSessionsNeedASignedInUser(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->sessions(cohortId: 'c1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testSessionsAnswerTheRowsTheirCountAndTheWindow(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->sessions->expects($this->once())->method('list')
			->with(['cohortId' => 'c1', 'from' => '2026-01-05'])
			->willReturn([['id' => 'l1'], ['id' => 'l2']]);

		$response = $this->controller->sessions(cohortId: 'c1', teacherReference: '', from: '2026-01-05');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['results' => [['id' => 'l1'], ['id' => 'l2']], 'total' => 2, 'window' => ['from' => '2026-01-05', 'to' => null]],
			$response->getData()
		);
	}

	public function testSessionsWithBadCriteriaAreA400(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->sessions->method('list')->willThrowException(new InvalidArgumentException('Name a cohort, group or teacher.'));

		$response = $this->controller->sessions();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Name a cohort, group or teacher.'], $response->getData());
	}
}
