<?php

/**
 * What a case handover copies into the case, under which names, and how it records a file it could not copy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the handover copy path, no requirement of its own.
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Planninq\Service\CaseHandoverService;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The copy path of CaseHandoverService, over fake object and file services.
 */
class CaseHandoverCopyTest extends TestCase {

	/**
	 * The object rows a fake store answers with.
	 *
	 * @param array<string, mixed> $data The object data.
	 * @param string               $uuid The object's uuid.
	 *
	 * @return object The entity.
	 */
	private function entity(array $data, string $uuid): object {
		return new class ($data, $uuid) extends ObjectEntity {

			public function __construct(private array $standInData, private string $standInUuid) {
			}

			public function getObject(): array {
				return $this->standInData;
			}

			public function getUuid(): string {
				return $this->standInUuid;
			}
		};
	}//end entity()

	/**
	 * A document of an object's folder.
	 *
	 * @param string $name    The file name.
	 * @param string $content The file content.
	 *
	 * @return File The file.
	 */
	private function file(string $name, string $content): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getContent')->willReturn($content);

		return $file;
	}//end file()

	/**
	 * A service over a project with a task, each holding documents, and a case that may already hold files.
	 *
	 * @param array<int, string>   $existing The names already in the case.
	 * @param array<int, string>   $failing  Names whose write throws.
	 * @param array<int, string>   $corrupt  Names that read back different from what was written.
	 * @param array<string, mixed> $saved    Filled with the object the project was saved as.
	 * @param array<string, mixed> $written  Filled with the written name => content.
	 *
	 * @return CaseHandoverService The service.
	 */
	private function service(array $existing, array $failing, array $corrupt, array &$saved, array &$written): CaseHandoverService {
		$project = $this->entity(['caseReference' => 'c-1', 'name' => 'Launch', 'caseHandovers' => [['case' => 'c-0']], 'portfolioReaders' => ['x']], 'p-1');
		$case    = $this->entity(['title' => 'Case'], 'c-1');
		$task    = $this->entity(['key' => 'T-1', 'title' => 'Draft/Plan', 'status' => 'open'], 't-1');

		$files = [
			spl_object_id($project) => [$this->file('plan.pdf', 'project plan'), new \stdClass()],
			spl_object_id($task)    => [$this->file('a.txt', 'task note')],
		];

		$objects = new class ($project, $case, $task, $saved) {

			public function __construct(private object $project, private object $case, private object $task, private array &$saved) {
			}

			public function find(string $id, object $options): ?object {
				return match ((string)$options->schema) {
					'project' => $this->project,
					'case'    => $this->case,
					default   => null,
				};
			}

			public function searchObjectsBySlug(object $target, array $filters): array {
				return ['results' => [$this->task, 'not an object']];
			}

			public function saveObject(array $object, object $options): void {
				$this->saved = $object;
			}
		};

		$store = new class ($files, $case, $existing, $failing, $corrupt, $written) {

			public function __construct(
				private array $files,
				private object $case,
				private array $existing,
				private array $failing,
				private array $corrupt,
				private array &$written,
			) {
			}

			public function getFiles(object $entity): array {
				return ($this->files[spl_object_id($entity)] ?? []);
			}

			public function getFile(object $case, string $name): ?object {
				if (in_array($name, $this->existing, true) === true || isset($this->written[$name]) === true) {
					return new \stdClass();
				}

				return null;
			}

			public function addFile(FileTarget $target, FileUpload $upload): object {
				$fileName = $upload->fileName;
				$content  = (string)$upload->content;
				if (in_array($fileName, $this->failing, true) === true) {
					throw new RuntimeException('disk full');
				}

				$this->written[$fileName] = $content;
				$stored = (in_array($fileName, $this->corrupt, true) === true) ? ($content . '!') : $content;

				return new class ($stored) {

					public function __construct(private string $content) {
					}

					public function getContent(): string {
						return $this->content;
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => (str_ends_with($id, 'FileService') === true) ? $store : $objects
		);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new CaseHandoverService($container, $apps, $session, $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * The project's documents, each task's documents under the task's label, and the metadata are copied and recorded.
	 *
	 * @return void
	 */
	public function testTheDocumentsAndTheMetadataAreCopiedAndRecorded(): void {
		$saved   = [];
		$written = [];
		$record  = $this->service([], [], [], $saved, $written)->handOver('p-1');

		$this->assertSame(['plan.pdf', 'T-1 Draft-Plan - a.txt', 'project-metadata.json'], array_keys($written));
		$this->assertSame('c-1', $record['case']);
		$this->assertSame('alice', $record['by']);
		$this->assertSame([], $record['failures']);
		$this->assertSame(
			['name' => 'plan.pdf', 'sha256' => hash('sha256', 'project plan'), 'size' => 12],
			$record['files'][0]
		);
		$this->assertSame('T-1 Draft-Plan - a.txt', $record['files'][1]['name']);

		$metadata = json_decode($written['project-metadata.json'], true);
		$this->assertSame('planninq', $metadata['source']);
		$this->assertSame(['caseReference' => 'c-1', 'name' => 'Launch'], $metadata['project']);
		$this->assertSame('T-1', $metadata['tasks'][0]['key']);
		$this->assertSame('t-1', $metadata['tasks'][0]['id']);
	}//end testTheDocumentsAndTheMetadataAreCopiedAndRecorded()

	/**
	 * The record is appended to the project's earlier handovers and saved without its internal keys.
	 *
	 * @return void
	 */
	public function testTheRecordIsAppendedToTheProjectsHandovers(): void {
		$saved   = [];
		$written = [];
		$record  = $this->service([], [], [], $saved, $written)->handOver('p-1');

		$this->assertSame([['case' => 'c-0'], $record], $saved['caseHandovers']);
		$this->assertSame('Launch', $saved['name']);
		$this->assertArrayNotHasKey('@self', $saved);
	}//end testTheRecordIsAppendedToTheProjectsHandovers()

	/**
	 * A name already in the case gets the next free numbered suffix, before the extension.
	 *
	 * @return void
	 */
	public function testANameAlreadyInTheCaseGetsANumberedSuffix(): void {
		$saved   = [];
		$written = [];
		$record  = $this->service(['plan.pdf', 'plan (1).pdf'], [], [], $saved, $written)->handOver('p-1');

		$this->assertArrayHasKey('plan (2).pdf', $written);
		$this->assertArrayNotHasKey('plan.pdf', $written);
		$this->assertSame('plan (2).pdf', $record['files'][0]['name']);
	}//end testANameAlreadyInTheCaseGetsANumberedSuffix()

	/**
	 * A file that cannot be written is recorded as a write failure and the others are still copied.
	 *
	 * @return void
	 */
	public function testAFileThatCannotBeWrittenIsRecordedAndTheRestIsStillCopied(): void {
		$saved   = [];
		$written = [];
		$record  = $this->service([], ['plan.pdf'], [], $saved, $written)->handOver('p-1');

		$this->assertSame([['name' => 'plan.pdf', 'reason' => 'write']], $record['failures']);
		$this->assertSame(['T-1 Draft-Plan - a.txt', 'project-metadata.json'], array_column($record['files'], 'name'));
	}//end testAFileThatCannotBeWrittenIsRecordedAndTheRestIsStillCopied()

	/**
	 * A file that reads back different from what was written is a checksum failure, not a copied file.
	 *
	 * @return void
	 */
	public function testAFileThatReadsBackDifferentlyIsAChecksumFailure(): void {
		$saved   = [];
		$written = [];
		$record  = $this->service([], [], ['T-1 Draft-Plan - a.txt'], $saved, $written)->handOver('p-1');

		$this->assertSame([['name' => 'T-1 Draft-Plan - a.txt', 'reason' => 'checksum']], $record['failures']);
		$this->assertSame(['plan.pdf', 'project-metadata.json'], array_column($record['files'], 'name'));
	}//end testAFileThatReadsBackDifferentlyIsAChecksumFailure()
}//end class
