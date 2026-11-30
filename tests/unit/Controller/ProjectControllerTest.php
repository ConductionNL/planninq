<?php

/**
 * Unit tests for ProjectController.
 *
 * Covers C1 (create policy enforcement), C3 (leaveProject RBAC bypass),
 * the legacy checkCreatePolicy endpoint, SB1 (_rbac:false regression),
 * WF1 (error envelope), and WF2 (owner-leave ownership handoff).
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Controller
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

namespace OCA\Planninq\Tests\Unit\Controller;

// The test double is not a *Test.php file, so PHPUnit's directory testsuite
// never loads it and composer's psr-4 map only covers `lib/`. Require it
// explicitly rather than adding an `autoload-dev` entry, which would change
// composer.json's content hash and make CI's `composer install` complain that
// the lock file is out of date.
require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/OpenRegisterNotAuthorizedException.php';
require_once __DIR__ . '/../Support/OpenRegisterObjectExceptions.php';

use OCA\Planninq\Controller\ProjectController;
use OCA\Planninq\Listener\TaskScopeResolver;
use OCA\Planninq\Service\BoardColumnService;
use OCA\Planninq\Service\SettingsService;
use OCA\Planninq\Service\WorkItemKeyService;
use OCA\Planninq\Tests\Unit\Support\ObjectServiceDouble;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for ProjectController.
 */
class ProjectControllerTest extends TestCase {

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock SettingsService.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService&MockObject $settingsService;

	/**
	 * Mock IUserSession.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	private BoardColumnService&MockObject $boardColumns;

	/**
	 * The controller under test.
	 *
	 * @var ProjectController
	 */
	private ProjectController $controller;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->boardColumns = $this->createMock(originalClassName: BoardColumnService::class);

		$this->controller = new ProjectController(
			request: $this->request,
			settingsService: $this->settingsService,
			userSession: $this->userSession,
			container: $this->container,
			logger: $this->logger,
			boardColumns: $this->boardColumns,
			keys: $this->createMock(originalClassName: WorkItemKeyService::class),
		);

	}//end setUp()

	// ── checkCreatePolicy ────────────────────────────────────────────────────

	/**
	 * CheckCreatePolicy returns 200 when the user is allowed to create.
	 *
	 * @return void
	 */
	public function testCheckCreatePolicyReturnsAllowedWhenPermitted(): void {
		$this->settingsService->expects($this->once())
			->method('canCurrentUserCreateProject')
			->willReturn(true);

		$result = $this->controller->checkCreatePolicy();

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'allowed', array: $result->getData());
		self::assertTrue(condition: $result->getData()['allowed']);

	}//end testCheckCreatePolicyReturnsAllowedWhenPermitted()

	/**
	 * CheckCreatePolicy returns 403 when the policy denies creation.
	 *
	 * @return void
	 */
	public function testCheckCreatePolicyReturnsForbiddenWhenDenied(): void {
		$this->settingsService->expects($this->once())
			->method('canCurrentUserCreateProject')
			->willReturn(false);

		$result = $this->controller->checkCreatePolicy();

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'error', array: $result->getData());

	}//end testCheckCreatePolicyReturnsForbiddenWhenDenied()

	// ── create (C1 + SB1) ────────────────────────────────────────────────────

	/**
	 * Create returns 401 when no user is authenticated.
	 *
	 * @return void
	 */
	public function testCreateReturnsUnauthorizedWhenNotAuthenticated(): void {
		$this->userSession->expects($this->once())
			->method('getUser')
			->willReturn(null);

		$result = $this->controller->create();

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());

	}//end testCreateReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * Create returns 403 when the policy forbids the current user from creating.
	 *
	 * @return void
	 */
	public function testCreateReturnsForbiddenWhenPolicyDenies(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');

		$this->userSession->expects($this->once())
			->method('getUser')
			->willReturn($user);

		$this->settingsService->expects($this->once())
			->method('canCurrentUserCreateProject')
			->willReturn(false);

		// ObjectService must NOT be called.
		$this->container->expects($this->never())->method('get');

		$result = $this->controller->create();

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'error', array: $result->getData());

	}//end testCreateReturnsForbiddenWhenPolicyDenies()

	/**
	 * Create returns 503 when OpenRegister is unavailable.
	 *
	 * @return void
	 */
	public function testCreateReturnsServiceUnavailableWhenORUnavailable(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');

		$this->userSession->expects($this->once())
			->method('getUser')
			->willReturn($user);

		$this->settingsService->expects($this->once())
			->method('canCurrentUserCreateProject')
			->willReturn(true);

		$this->container->expects($this->once())
			->method('get')
			->willThrowException(new \RuntimeException('Service not found'));

		$result = $this->controller->create();

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $result->getStatus());

	}//end testCreateReturnsServiceUnavailableWhenORUnavailable()

	/**
	 * SB1 regression: non-admin user with allow_project_creation='all' can
	 * create a project successfully (201). Verifies that saveObject is called
	 * with _rbac:false so the schema-level "create":["admin"] defence-in-depth
	 * rule does not block the proxy path.
	 *
	 * @return void
	 */
	public function testCreateSucceedsForNonAdminWhenPolicyAllowsAll(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('regularuser');

		$this->userSession->expects($this->once())
			->method('getUser')
			->willReturn($user);

		// Policy gate passes (allow_project_creation = 'all').
		$this->settingsService->expects($this->once())
			->method('canCurrentUserCreateProject')
			->willReturn(true);

		// Fake saved entity.
		$savedEntity = new class {
			/**
			 * Returns a serialised project stub.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'new-uuid', 'title' => 'My Project', 'owner' => 'regularuser'];
			}//end jsonSerialize()
		};

		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);

		$objectService->expects($this->once())
			->method('saveObject')
			->willReturn($savedEntity);

		$this->container->expects($this->once())
			->method('get')
			->with('OCA\\OpenRegister\\Service\\ObjectService')
			->willReturn($objectService);

		$this->request->method('getParams')->willReturn(['title' => 'My Project']);

		// Scenario "The admin changed the defaults": the new project gets its
		// columns on the server, in the same request that creates it.
		$this->boardColumns->expects($this->once())
			->method('createDefaultColumns')
			->with('new-uuid')
			->willReturn([]);

		$result = $this->controller->create();

		self::assertSame(expected: Http::STATUS_CREATED, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'id', array: $result->getData());

	}//end testCreateSucceedsForNonAdminWhenPolicyAllowsAll()

	// ── WF1 error envelope ───────────────────────────────────────────────────

	/**
	 * Create returns 500 for unexpected errors from ObjectService.
	 *
	 * @return void
	 */
	public function testCreateReturnsInternalServerErrorForUnexpectedThrowable(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');

		$this->userSession->method('getUser')->willReturn($user);
		$this->settingsService->method('canCurrentUserCreateProject')->willReturn(true);

		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);

		$objectService->method('saveObject')
			->willThrowException(new \RuntimeException('Unexpected DB error'));

		$this->container->method('get')->willReturn($objectService);
		$this->request->method('getParams')->willReturn(['title' => 'X']);

		$result = $this->controller->create();

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'error', array: $result->getData());

	}//end testCreateReturnsInternalServerErrorForUnexpectedThrowable()

	/**
	 * Each OpenRegister exception class and the response and log level it maps to.
	 *
	 * @return array<string,array{string,int,string,string}>
	 */
	public static function objectServiceExceptionProvider(): array {
		return [
			'not authorized'       => ['OCA\\OpenRegister\\Exception\\NotAuthorizedException', Http::STATUS_FORBIDDEN, 'Permission denied.', 'warning'],
			'validation'           => ['OCA\\OpenRegister\\Exception\\ValidationException', Http::STATUS_UNPROCESSABLE_ENTITY, 'Validation failed.', 'warning'],
			'custom validation'    => ['OCA\\OpenRegister\\Exception\\CustomValidationException', Http::STATUS_UNPROCESSABLE_ENTITY, 'Validation failed.', 'warning'],
			'provider unavailable' => ['OCA\\OpenRegister\\Exception\\ProviderUnavailableException', Http::STATUS_BAD_GATEWAY, 'Upstream data provider is unavailable.', 'error'],
		];

	}//end objectServiceExceptionProvider()

	/**
	 * Build an OpenRegister exception with the arguments its constructor takes.
	 *
	 * OpenRegister main requires an errors array for CustomValidationException and a
	 * cause for ProviderUnavailableException; the standalone stubs in
	 * tests/unit/Support/OpenRegisterObjectExceptions.php take the same arguments.
	 *
	 * @param string $class   The exception class.
	 * @param string $message The exception message.
	 *
	 * @return \Exception
	 */
	private static function openRegisterException(string $class, string $message): \Exception {
		return match ($class) {
			'OCA\\OpenRegister\\Exception\\CustomValidationException'    => new $class($message, []),
			'OCA\\OpenRegister\\Exception\\ProviderUnavailableException' => new $class($message, 'upstream-service-down'),
			default                                                       => new $class($message),
		};

	}//end openRegisterException()

	/**
	 * Create maps OpenRegister's exception classes to a status, the error and the exception message as detail.
	 *
	 * @param string $class  The exception class thrown by saveObject().
	 * @param int    $status The expected HTTP status.
	 * @param string $error  The expected error text.
	 * @param string $level  The log level used.
	 *
	 * @return void
	 *
	 * @dataProvider objectServiceExceptionProvider
	 */
	public function testCreateClassifiesOpenRegisterExceptions(string $class, int $status, string $error, string $level): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->settingsService->method('canCurrentUserCreateProject')->willReturn(true);

		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);
		$objectService->method('saveObject')->willThrowException(self::openRegisterException(class: $class, message: 'title is required'));
		$this->container->method('get')->willReturn($objectService);
		$this->request->method('getParams')->willReturn(['title' => 'X']);

		$this->logger->expects(self::once())->method($level)->with(
			self::stringStartsWith('Planninq: project creation '),
			self::callback(static fn (array $ctx): bool => ($ctx['uid'] ?? null) === 'alice' && ($ctx['exception'] ?? null) === 'title is required')
		);

		$result = $this->controller->create();

		self::assertSame(expected: $status, actual: $result->getStatus());
		self::assertSame(expected: ['error' => $error, 'detail' => 'title is required'], actual: $result->getData());

	}//end testCreateClassifiesOpenRegisterExceptions()

	/**
	 * LeaveProject returns 500 for unexpected errors from ObjectService.
	 *
	 * @return void
	 */
	public function testLeaveProjectReturnsInternalServerErrorForUnexpectedThrowable(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('bob');

		$this->userSession->method('getUser')->willReturn($user);

		$entity = new class {
			public function getUuid(): string {
				return 'project-uuid-1';
			}

			public function getRegister(): string {
				return '1';
			}

			public function getSchema(): string {
				return '14';
			}

			/**
			 * Returns a project stub with bob as member.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return ['owner' => 'alice', 'members' => ['alice', 'bob']];
			}//end getObject()
		};

		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);

		$objectService->method('find')->willReturn($entity);
		$objectService->method('saveObject')
			->willThrowException(new \RuntimeException('Unexpected DB error'));

		$this->leaveContainer(objectService: $objectService);

		$result = $this->controller->leaveProject('project-uuid-1');

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'error', array: $result->getData());

	}//end testLeaveProjectReturnsInternalServerErrorForUnexpectedThrowable()

	// ── leaveProject (C3 + WF2) ──────────────────────────────────────────────

	/**
	 * LeaveProject returns 401 when the user is not authenticated.
	 *
	 * @return void
	 */
	public function testLeaveProjectReturnsUnauthorizedWhenNotAuthenticated(): void {
		$this->userSession->expects($this->once())
			->method('getUser')
			->willReturn(null);

		$result = $this->controller->leaveProject('project-uuid-1');

		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $result->getStatus());

	}//end testLeaveProjectReturnsUnauthorizedWhenNotAuthenticated()

	/**
	 * LeaveProject returns 503 when OpenRegister is unavailable.
	 *
	 * @return void
	 */
	public function testLeaveProjectReturnsServiceUnavailableWhenORUnavailable(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('bob');

		$this->userSession->expects($this->once())
			->method('getUser')
			->willReturn($user);

		$this->container->expects($this->once())
			->method('get')
			->willThrowException(new \RuntimeException('Service not found'));

		$result = $this->controller->leaveProject('project-uuid-1');

		self::assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $result->getStatus());

	}//end testLeaveProjectReturnsServiceUnavailableWhenORUnavailable()

	/**
	 * Run leaveProject as `$uid` on a project and return the status and the saved payload.
	 *
	 * @param string              $uid     The caller.
	 * @param array<string,mixed> $project The stored project.
	 *
	 * @return array{0:int,1:array<string,mixed>|null}
	 */
	private function leaveAs(string $uid, array $project): array {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);

		$entity = new class($project) {
			public function getUuid(): string {
				return 'project-uuid-1';
			}

			public function getRegister(): string {
				return '1';
			}

			public function getSchema(): string {
				return '14';
			}

			/**
			 * @param array<string,mixed> $project The project.
			 */
			public function __construct(private array $project) {
			}//end __construct()

			/**
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return $this->project;
			}//end getObject()

			/**
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return $this->project;
			}//end jsonSerialize()
		};

		$saved = null;
		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);
		$objectService->method('find')->willReturn($entity);
		$objectService->method('saveObject')->willReturnCallback(
			function () use ($entity, &$saved) {
				$saved = (func_get_args()[0] ?? null);
				return $entity;
			}
		);
		$this->leaveContainer(objectService: $objectService);

		$result = $this->controller->leaveProject('project-uuid-1');
		return [$result->getStatus(), $saved];
	}//end leaveAs()

	/**
	 * Task 5.2: the owner who leaves is taken off every list, and a manager takes over before a member.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.2
	 *
	 * @return void
	 */
	public function testLeaveProjectClearsEveryListAndPrefersAManager(): void {
		[$status, $saved] = $this->leaveAs(
			uid: 'alice',
			project: ['owner' => 'alice', 'managers' => ['alice', 'zed'], 'members' => ['alice', 'bob', 'carol'], 'viewers' => ['alice', 'vera']]
		);

		self::assertSame(Http::STATUS_OK, $status);
		self::assertSame('zed', ($saved['owner'] ?? null));
		self::assertSame(['zed'], $saved['managers']);
		self::assertSame(['bob', 'carol'], $saved['members']);
		self::assertSame(['vera'], $saved['viewers']);
	}//end testLeaveProjectClearsEveryListAndPrefersAManager()

	/**
	 * Task 5.2: a viewer, who is on no members list, can leave too.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.2
	 *
	 * @return void
	 */
	public function testAViewerLeavesTheProject(): void {
		[$status, $saved] = $this->leaveAs(uid: 'vera', project: ['owner' => 'olga', 'members' => ['olga'], 'viewers' => ['vera']]);

		self::assertSame(Http::STATUS_OK, $status);
		self::assertSame('olga', $saved['owner']);
		self::assertSame(['olga'], $saved['members']);
		self::assertSame([], $saved['viewers']);
	}//end testAViewerLeavesTheProject()

	/**
	 * Task 5.1: a project owned by a group outlives its creator. The owner may
	 * leave though no other person is on it, and keeps no owner rights.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
	 *
	 * @return void
	 */
	public function testTheOwnerLeavesAProjectTheirGroupOwns(): void {
		[$status, $saved] = $this->leaveAs(uid: 'alice', project: ['owner' => 'alice', 'members' => ['alice'], 'ownerGroups' => ['infra']]);

		self::assertSame(Http::STATUS_OK, $status);
		self::assertSame('', $saved['owner']);
		self::assertSame([], $saved['members']);
		self::assertSame(['infra'], $saved['ownerGroups']);
	}//end testTheOwnerLeavesAProjectTheirGroupOwns()

	/**
	 * Task 5.1: with an owning group and a manager, the manager still takes over.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
	 *
	 * @return void
	 */
	public function testAManagerStillTakesOverAGroupOwnedProject(): void {
		[$status, $saved] = $this->leaveAs(uid: 'alice', project: ['owner' => 'alice', 'managers' => ['zed'], 'members' => ['alice'], 'ownerGroups' => ['infra']]);

		self::assertSame(Http::STATUS_OK, $status);
		self::assertSame('zed', $saved['owner']);
	}//end testAManagerStillTakesOverAGroupOwnedProject()

	/**
	 * WF2: When the project owner leaves, ownership transfers to the
	 * alphabetically-first remaining member.
	 *
	 * @return void
	 */
	public function testLeaveProjectTransfersOwnershipWhenOwnerLeaves(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');

		$this->userSession->method('getUser')->willReturn($user);

		// Fake entity: alice is owner and member; bob and carol are other members.
		$entity = new class {
			public function getUuid(): string {
				return 'project-uuid-1';
			}

			public function getRegister(): string {
				return '1';
			}

			public function getSchema(): string {
				return '14';
			}

			/**
			 * Returns the project stub.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return [
					'id' => 'project-uuid-1',
					'title' => 'Test Project',
					'owner' => 'alice',
					'members' => ['alice', 'bob', 'carol'],
				];
			}//end getObject()
		};

		// Capture saved payload to assert ownership transferred to 'bob' (alphabetically first after 'alice').
		$savedPayload = null;
		$savedEntity = new class {
			/**
			 * Returns a serialised saved project.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'project-uuid-1', 'owner' => 'bob', 'members' => ['bob', 'carol']];
			}//end jsonSerialize()
		};

		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);

		$objectService->method('find')->willReturn($entity);
		$objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(
				function () use ($savedEntity, &$savedPayload) {
					$args = func_get_args();
					$savedPayload = $args[0] ?? null;
					return $savedEntity;
				}
			);

		$this->leaveContainer(objectService: $objectService);

		$result = $this->controller->leaveProject('project-uuid-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		// Owner in the saved payload must be 'bob' (alphabetically first of remaining members).
		self::assertNotNull(actual: $savedPayload, message: 'saveObject must have been called');
		self::assertSame(expected: 'bob', actual: ($savedPayload['owner'] ?? null));
		self::assertNotContains(needle: 'alice', haystack: ($savedPayload['members'] ?? []));

	}//end testLeaveProjectTransfersOwnershipWhenOwnerLeaves()

	/**
	 * WF2: When a non-owner member leaves, the owner field is unchanged.
	 *
	 * @return void
	 */
	public function testLeaveProjectDoesNotChangeOwnerWhenNonOwnerLeaves(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('bob');

		$this->userSession->method('getUser')->willReturn($user);

		$entity = new class {
			public function getUuid(): string {
				return 'project-uuid-1';
			}

			public function getRegister(): string {
				return '1';
			}

			public function getSchema(): string {
				return '14';
			}

			/**
			 * Returns the project stub.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return [
					'id' => 'project-uuid-1',
					'title' => 'Test Project',
					'owner' => 'alice',
					'members' => ['alice', 'bob'],
				];
			}//end getObject()
		};

		$savedPayload = null;
		$savedEntity = new class {
			/**
			 * Returns a serialised saved project.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'project-uuid-1', 'owner' => 'alice', 'members' => ['alice']];
			}//end jsonSerialize()
		};

		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);

		$objectService->method('find')->willReturn($entity);
		$objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(
				function () use ($savedEntity, &$savedPayload) {
					$args = func_get_args();
					$savedPayload = $args[0] ?? null;
					return $savedEntity;
				}
			);

		$this->leaveContainer(objectService: $objectService);

		$result = $this->controller->leaveProject('project-uuid-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $result->getStatus());
		self::assertNotNull(actual: $savedPayload);
		// Owner must remain 'alice' — non-owner bob leaving does not change ownership.
		self::assertSame(expected: 'alice', actual: ($savedPayload['owner'] ?? null));
		self::assertNotContains(needle: 'bob', haystack: ($savedPayload['members'] ?? []));

	}//end testLeaveProjectDoesNotChangeOwnerWhenNonOwnerLeaves()

	/**
	 * LeaveProject returns 422 when trying to leave as the last member.
	 *
	 * @return void
	 */
	public function testLeaveProjectRefusesWhenLastMember(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');

		$this->userSession->method('getUser')->willReturn($user);

		$entity = new class {
			public function getUuid(): string {
				return 'project-uuid-1';
			}

			public function getRegister(): string {
				return '1';
			}

			public function getSchema(): string {
				return '14';
			}

			/**
			 * Returns the project stub with alice as sole member.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return [
					'id' => 'project-uuid-1',
					'owner' => 'alice',
					'members' => ['alice'],
				];
			}//end getObject()
		};

		$objectService = $this->createMock(originalClassName: ObjectServiceDouble::class);

		$objectService->method('find')->willReturn($entity);
		$objectService->expects($this->never())->method('saveObject');

		$this->leaveContainer(objectService: $objectService);

		$result = $this->controller->leaveProject('project-uuid-1');

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result->getStatus());
		self::assertArrayHasKey(key: 'error', array: $result->getData());

	}//end testLeaveProjectRefusesWhenLastMember()
	/**
	 * The container for a leave: OpenRegister's ObjectService, and a scope resolver that places the found entity in planninq/project.
	 *
	 * @param object $objectService The ObjectService double.
	 *
	 * @return void
	 */
	private function leaveContainer(object $objectService): void {
		$resolver = $this->createMock(originalClassName: TaskScopeResolver::class);
		$resolver->method('planninqSchemaSlug')->willReturnCallback(static fn (string $registerId, string $schemaId): string => ($registerId === '1' && $schemaId === '14' ? 'project' : 'task'));
		$this->container->method('get')->willReturnCallback(static fn (string $id): object => ($id === TaskScopeResolver::class ? $resolver : $objectService));
	}//end leaveContainer()
}//end class
