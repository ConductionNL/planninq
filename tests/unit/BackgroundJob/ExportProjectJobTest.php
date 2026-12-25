<?php

/**
 * Tests for the queued project export (project-data-export, tasks 1.3, 3.2 and 3.3).
 *
 * The job, the export service and the archive writer are the real classes.
 * OpenRegister is the in-memory doubles of ProjectExportFixture plus an
 * ExportAuditRecorder double; the user's Files are a Folder mock that
 * creates File mocks and can be told to run out of space.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\BackgroundJob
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
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\BackgroundJob;

require_once __DIR__ . '/../Support/ProjectExportFixture.php';

use OCA\Planninq\BackgroundJob\ExportProjectJob;
use OCA\Planninq\Service\ProjectExportArchive;
use OCA\Planninq\Service\ProjectExportService;
use OCA\Planninq\Tests\Unit\Support\ProjectExportFixture;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotEnoughSpaceException;
use OCP\ITempManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ZipArchive;

#[CoversClass(\OCA\Planninq\BackgroundJob\ExportProjectJob::class)]
#[UsesClass(\OCA\Planninq\Service\ProjectExportService::class)]
#[UsesClass(\OCA\Planninq\Service\ProjectExportArchive::class)]
#[UsesClass(\OCA\Planninq\Exception\ProjectExportException::class)]
#[UsesClass(\OCA\Planninq\BackgroundJob\ExportRequest::class)]
class ExportProjectJobTest extends TestCase {
	use ProjectExportFixture;

	/**
	 * The audit recorder's calls: [method, named arguments].
	 *
	 * @var list<array{0:string,1:array<string,mixed>}>
	 */
	public array $audit = [];

	/**
	 * The notifications sent: [user, subject, parameters, object id].
	 *
	 * @var list<array{0:string,1:string,2:array<string,mixed>,3:string}>
	 */
	private array $sent = [];

	/**
	 * Files in the user's export folder: name => content.
	 *
	 * @var array<string,string>
	 */
	private array $exportFolder = [];

	/**
	 * Whether the export folder exists before the job runs.
	 *
	 * @var boolean
	 */
	private bool $folderExists = false;

	/**
	 * Whether writing a file runs out of space after creating it.
	 *
	 * @var boolean
	 */
	private bool $quotaFull = false;

	/**
	 * An unexpected error that writing a file throws after creating it, if any.
	 *
	 * @var \Throwable|null
	 */
	private ?\Throwable $writeError = null;

	/**
	 * Whether deleting a file fails.
	 *
	 * @var boolean
	 */
	private bool $deleteFails = false;

	/**
	 * Whether the audit recorder throws.
	 *
	 * @var boolean
	 */
	public bool $recorderFails = false;

	/**
	 * Whether sending a notification throws.
	 *
	 * @var boolean
	 */
	private bool $notifyFails = false;

	/**
	 * The warnings logged: [message, context].
	 *
	 * @var list<array{0:string,1:array<string,mixed>}>
	 */
	private array $warnings = [];

	/**
	 * The users set on the session, in order.
	 *
	 * @var list<string|null>
	 */
	private array $sessionUsers = [];

	/**
	 * Temporary files to remove.
	 *
	 * @var array<int,string>
	 */
	private array $temporary = [];

	/**
	 * Seed both projects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->seedTwoProjects();
	}//end setUp()

	/**
	 * Remove temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->temporary as $path) {
			@unlink($path);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A completed export lands in Files, is audited with its object count and notified as ready.
	 *
	 * @return void
	 */
	public function testACompletedExportIsWrittenAuditedAndNotified(): void {
		$path = $this->job()->export(projectId: self::PROJECT_A, userId: 'mia');

		$this->assertSame('Planninq exports/HM-2026-11-14-1030.zip', $path);
		$this->assertSame(['HM-2026-11-14-1030.zip'], array_keys($this->exportFolder));
		$zip   = $this->zipOf(content: $this->exportFolder['HM-2026-11-14-1030.zip']);
		$tasks = json_decode((string)$zip->getFromName('task.json'), true);
		$zip->close();
		$this->assertCount(3, $tasks);

		// project + 3 tasks + column + phase + risk + 1 board view + 1 dependency.
		$this->assertSame(
			[['recordCompleted', ['profile' => ProjectExportService::PROFILE, 'rowCount' => 9, 'format' => 'zip', 'valueMode' => 'stored', 'register' => 7, 'actorId' => 'mia']]],
			$this->audit
		);
		$this->assertSame(
			[['mia', 'project_export_ready', ['project' => 'Herinrichting Marktplein', 'path' => 'Planninq exports/HM-2026-11-14-1030.zip', 'fileId' => 42], self::PROJECT_A]],
			$this->sent
		);
		$this->assertSame(['mia', 'admin'], $this->sessionUsers, 'the export runs as the requester and the session is put back');
	}//end testACompletedExportIsWrittenAuditedAndNotified()

	/**
	 * Without OpenRegister there is no audit trail to write to: the zip is still delivered and nothing is recorded.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.2
	 */
	public function testWithoutOpenRegisterTheExportIsDeliveredUnrecorded(): void {
		$path = $this->job(openRegister: false)->export(projectId: self::PROJECT_A, userId: 'mia');

		$this->assertSame(expected: 'Planninq exports/HM-2026-11-14-1030.zip', actual: $path);
		$this->assertSame(expected: [], actual: $this->audit);
		$this->assertCount(expectedCount: 1, haystack: $this->sent);
	}//end testWithoutOpenRegisterTheExportIsDeliveredUnrecorded()

	/**
	 * The queued argument runs the same export, into an existing folder, beside an earlier zip.
	 *
	 * @return void
	 */
	public function testTheQueuedArgumentRunsTheExportBesideAnEarlierZip(): void {
		$this->folderExists                           = true;
		$this->exportFolder['HM-2026-11-14-1030.zip'] = 'earlier';

		$this->runJob(['projectId' => self::PROJECT_A, 'userId' => 'mia']);

		$this->assertSame(['HM-2026-11-14-1030.zip', 'HM-2026-11-14-1030 (1).zip'], array_keys($this->exportFolder));
		$this->assertSame('earlier', $this->exportFolder['HM-2026-11-14-1030.zip']);
		$this->assertSame('project_export_ready', $this->sent[0][1]);
	}//end testTheQueuedArgumentRunsTheExportBesideAnEarlierZip()

	/**
	 * A manager without the export verb gets no zip, the permission failure, and no second audit row.
	 *
	 * @return void
	 */
	public function testARefusedExportWritesNoZipAndSaysThePermissionIsMissing(): void {
		$this->refused = ['task'];

		$this->assertNull($this->job()->export(projectId: self::PROJECT_A, userId: 'mia'));

		$this->assertSame([], $this->exportFolder);
		$this->assertSame([], $this->audit, 'the gate records the refusal; planninq writes no row of its own');
		$this->assertSame(
			[['mia', 'project_export_failed', ['project' => 'Herinrichting Marktplein', 'reason' => ExportProjectJob::REASON_PERMISSION], self::PROJECT_A]],
			$this->sent
		);
	}//end testARefusedExportWritesNoZipAndSaysThePermissionIsMissing()

	/**
	 * A full quota leaves no partial zip and says there is not enough space.
	 *
	 * @return void
	 */
	public function testAFullQuotaLeavesNoPartialZip(): void {
		$this->quotaFull = true;

		$this->assertNull($this->job()->export(projectId: self::PROJECT_A, userId: 'mia'));

		$this->assertSame([], $this->exportFolder, 'the half-written zip is removed');
		$this->assertSame('project_export_failed', $this->sent[0][1]);
		$this->assertSame(['project' => 'Herinrichting Marktplein', 'reason' => ExportProjectJob::REASON_SPACE], $this->sent[0][2]);
		$this->assertSame('recordRefused', $this->audit[0][0]);
		$this->assertSame('planninq-export-space', $this->audit[0][1]['rule']);
		$this->assertSame('mia', $this->audit[0][1]['actorId']);
		$this->assertSame(['mia', 'admin'], $this->sessionUsers);
	}//end testAFullQuotaLeavesNoPartialZip()

	/**
	 * An argument without a known user does nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownUserDoesNothing(): void {
		$this->runJob(['projectId' => self::PROJECT_A, 'userId' => 'ghost']);
		$this->runJob('not an array');

		$this->assertSame([], $this->exportFolder);
		$this->assertSame([], $this->sent);
		$this->assertSame([], $this->sessionUsers);
	}//end testAnUnknownUserDoesNothing()

	/**
	 * The zip is named by the key, else the title, else "project", with unsafe characters replaced.
	 *
	 * @return void
	 */
	public function testTheZipName(): void {
		$at  = new \DateTimeImmutable('2026-01-02T03:04:00+00:00');
		$job = $this->job();

		$this->assertSame('HM-2026-01-02-0304.zip', $job->zipName(content: ['key' => 'HM', 'title' => 'X'], started: $at));
		$this->assertSame('Plan-B-2026-01-02-0304.zip', $job->zipName(content: ['key' => '', 'title' => 'Plan/B'], started: $at));
		$this->assertSame('project-2026-01-02-0304.zip', $job->zipName(content: ['key' => ' ', 'title' => '..'], started: $at));
	}//end testTheZipName()

	/**
	 * An unexpected write error is reported as a generic error, audited under
	 * its own rule, and a partial file that cannot be deleted is logged.
	 *
	 * @return void
	 */
	public function testAnUnexpectedWriteErrorIsAnErrorAndAnUndeletableFileIsLogged(): void {
		$this->writeError  = new \RuntimeException('storage went away');
		$this->deleteFails = true;

		$this->assertNull($this->job()->export(projectId: self::PROJECT_A, userId: 'mia'));

		$this->assertSame(['HM-2026-11-14-1030.zip'], array_keys($this->exportFolder), 'the file that could not be deleted stays');
		$this->assertSame(
			[['mia', 'project_export_failed', ['project' => 'Herinrichting Marktplein', 'reason' => ExportProjectJob::REASON_ERROR], self::PROJECT_A]],
			$this->sent
		);
		$this->assertSame(
			[['recordRefused', ['profile' => ProjectExportService::PROFILE, 'rule' => 'planninq-export-error', 'reason' => 'storage went away', 'actorId' => 'mia']]],
			$this->audit
		);
		$this->assertSame(
			[
				['Planninq: a partial project export could not be removed', ['exception' => 'cannot delete']],
				['Planninq: a project export failed', ['project' => self::PROJECT_A, 'reason' => ExportProjectJob::REASON_ERROR, 'exception' => 'storage went away']],
			],
			$this->warnings
		);
	}//end testAnUnexpectedWriteErrorIsAnErrorAndAnUndeletableFileIsLogged()

	/**
	 * A recorder and a notifier that throw are logged and never fail the job.
	 *
	 * @return void
	 */
	public function testAFailingRecorderAndNotifierAreLoggedAndNeverFailTheJob(): void {
		$this->quotaFull     = true;
		$this->recorderFails = true;
		$this->notifyFails   = true;

		$this->assertNull($this->job()->export(projectId: self::PROJECT_A, userId: 'mia'));

		$this->assertSame([], $this->exportFolder);
		$this->assertSame([], $this->sent);
		$this->assertSame([], $this->audit);
		$this->assertSame(
			[
				'Planninq: a project export failed',
				'Planninq: a failed project export was not recorded',
				'Planninq: the project export notification was not sent',
			],
			array_column($this->warnings, 0)
		);
		$this->assertSame(['project' => self::PROJECT_A, 'exception' => 'audit down'], $this->warnings[1][1]);
		$this->assertSame(['project' => self::PROJECT_A, 'exception' => 'notifications down'], $this->warnings[2][1]);
		$this->assertSame(['mia', 'admin'], $this->sessionUsers);
	}//end testAFailingRecorderAndNotifierAreLoggedAndNeverFailTheJob()

	/**
	 * Run the job's protected run() with a queued argument.
	 *
	 * @param mixed $argument The argument.
	 *
	 * @return void
	 */
	private function runJob(mixed $argument): void {
		$run = new \ReflectionMethod(ExportProjectJob::class, 'run');
		$run->invoke($this->job(), $argument);
	}//end runJob()

	/**
	 * The job over the doubles.
	 *
	 * @return ExportProjectJob
	 */
	private function job(bool $openRegister = true): ExportProjectJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-11-14T10:30:00+00:00'));
		$time->method('getTime')->willReturn(1789000000);

		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturnCallback(
			function (): string {
				$path              = (string)tempnam(sys_get_temp_dir(), 'pqj');
				$this->temporary[] = $path;
				return $path;
			}
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app !== 'openregister' || $openRegister);

		$mia = $this->createMock(IUser::class);
		$mia->method('getUID')->willReturn('mia');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'mia' ? $mia : null);

		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);
		$session->method('setUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->sessionUsers[] = $user?->getUID();
			}
		);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('mia')->willReturn($this->home());

		$services = [
			'OCA\\OpenRegister\\Service\\Export\\ExportAuditRecorder' => $this->recorder(),
			ProjectExportService::class => $this->exportService(),
			ProjectExportArchive::class => new ProjectExportArchive(tempManager: $temp, appManager: $apps),
			IAppManager::class => $apps,
			IUserManager::class => $users,
			IUserSession::class => $session,
			IRootFolder::class => $root,
			ITempManager::class => $temp,
			INotificationManager::class => $this->notifications(),
			LoggerInterface::class => $this->logger(),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		return new ExportProjectJob(time: $time, container: $container);
	}//end job()

	/**
	 * A logger mock that records each warning.
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->warnings[] = [$message, $context];
			}
		);

		return $logger;
	}//end logger()

	/**
	 * The ExportAuditRecorder double.
	 *
	 * @return object
	 */
	private function recorder(): object {
		$test = $this;
		return new class($test) {
			// phpcs:disable
			public function __construct(private object $test) {
			}
			public function recordCompleted(string $profile, int $rowCount, string $format, ?string $valueMode = null, ?int $register = null, ?int $schema = null, ?string $actorId = null): void {
				$this->test->audit[] = ['recordCompleted', compact('profile', 'rowCount', 'format', 'valueMode', 'register', 'actorId')];
			}
			public function recordRefused(string $profile, string $rule, string $reason, ?int $register = null, ?int $schema = null, ?string $actorId = null): void {
				if ($this->test->recorderFails === true) {
					throw new \RuntimeException('audit down');
				}
				$this->test->audit[] = ['recordRefused', compact('profile', 'rule', 'reason', 'actorId')];
			}
			// phpcs:enable
		};
	}//end recorder()

	/**
	 * The notification manager mock that records each notification.
	 *
	 * @return INotificationManager
	 */
	private function notifications(): INotificationManager {
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function (): INotification {
				$state        = new \ArrayObject();
				$notification = $this->createMock(INotification::class);
				foreach (['setApp', 'setUser', 'setDateTime'] as $setter) {
					$notification->method($setter)->willReturnCallback(
						static function (mixed $value) use ($state, $setter, $notification): INotification {
							$state[$setter] = $value;
							return $notification;
						}
					);
				}

				$notification->method('setObject')->willReturnCallback(
					static function (string $type, string $id) use ($state, $notification): INotification {
						$state['object'] = $id;
						return $notification;
					}
				);
				$notification->method('setSubject')->willReturnCallback(
					static function (string $subject, array $parameters) use ($state, $notification): INotification {
						$state['subject']    = $subject;
						$state['parameters'] = $parameters;
						return $notification;
					}
				);
				$notification->method('getUser')->willReturnCallback(static fn (): string => (string)$state['setUser']);
				$notification->method('getSubject')->willReturnCallback(static fn (): string => (string)$state['subject']);
				$notification->method('getSubjectParameters')->willReturnCallback(static fn (): array => (array)$state['parameters']);
				$notification->method('getObjectId')->willReturnCallback(static fn (): string => (string)$state['object']);
				$notification->method('getApp')->willReturnCallback(static fn (): string => (string)$state['setApp']);
				return $notification;
			}
		);
		$manager->method('notify')->willReturnCallback(
			function (INotification $notification): void {
				if ($this->notifyFails === true) {
					throw new \RuntimeException('notifications down');
				}

				$this->assertSame('planninq', $notification->getApp());
				$this->sent[] = [$notification->getUser(), $notification->getSubject(), $notification->getSubjectParameters(), $notification->getObjectId()];
			}
		);

		return $manager;
	}//end notifications()

	/**
	 * The user's home folder mock.
	 *
	 * @return Folder
	 */
	private function home(): Folder {
		$home = $this->createMock(Folder::class);
		$home->method('nodeExists')->willReturnCallback(fn (string $name): bool => $name === ExportProjectJob::FOLDER && $this->folderExists);
		$home->method('get')->willReturnCallback(fn (): Folder => $this->exportFolderMock());
		$home->method('newFolder')->willReturnCallback(
			function (string $name): Folder {
				$this->assertSame(ExportProjectJob::FOLDER, $name);
				$this->folderExists = true;
				return $this->exportFolderMock();
			}
		);

		return $home;
	}//end home()

	/**
	 * The export folder mock over `$this->exportFolder`.
	 *
	 * @return Folder
	 */
	private function exportFolderMock(): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(fn (string $name): bool => array_key_exists($name, $this->exportFolder));
		$folder->method('newFile')->willReturnCallback(
			function (string $name): File {
				$this->exportFolder[$name] = '';
				$file = $this->createMock(File::class);
				$file->method('getName')->willReturn($name);
				$file->method('getId')->willReturn(42);
				$file->method('putContent')->willReturnCallback(
					function ($stream) use ($name): void {
						$this->exportFolder[$name] = (string)stream_get_contents($stream);
						if ($this->quotaFull === true) {
							throw new NotEnoughSpaceException('Not enough free space');
						}

						if ($this->writeError !== null) {
							throw $this->writeError;
						}
					}
				);
				$file->method('delete')->willReturnCallback(
					function () use ($name): void {
						if ($this->deleteFails === true) {
							throw new \RuntimeException('cannot delete');
						}

						unset($this->exportFolder[$name]);
					}
				);
				return $file;
			}
		);

		return $folder;
	}//end exportFolderMock()

	/**
	 * Open zip bytes.
	 *
	 * @param string $content The zip bytes.
	 *
	 * @return ZipArchive
	 */
	private function zipOf(string $content): ZipArchive {
		$path              = (string)tempnam(sys_get_temp_dir(), 'pqz');
		$this->temporary[] = $path;
		file_put_contents($path, $content);
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		return $zip;
	}//end zipOf()
}//end class
