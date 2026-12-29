<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\ProjectExportArchive;
use OCA\Planninq\Service\ProjectExportService;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\ITempManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/**
 * The zip of a project export: its entries, manifest, skipped documents and failures.
 */
class ProjectExportArchiveTest extends TestCase {
	private string $dir;
	private ITempManager $tempManager;
	private IAppManager $appManager;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/pq-archive-' . uniqid();
		mkdir($this->dir, 0777, true);

		$this->tempManager = $this->createMock(ITempManager::class);
		$this->tempManager->method('getTemporaryFile')->willReturnCallback(
			fn (): string => $this->dir . '/copy-' . uniqid()
		);

		$this->appManager = $this->createMock(IAppManager::class);
		$this->appManager->method('getAppVersion')->willReturnCallback(
			static fn (string $app): string => $app === 'planninq' ? '1.2.3' : '9.8.7'
		);
	}

	protected function tearDown(): void {
		foreach ((array)glob($this->dir . '/*') as $file) {
			unlink((string)$file);
		}

		rmdir($this->dir);
	}

	private function archive(): ProjectExportArchive {
		return new ProjectExportArchive($this->tempManager, $this->appManager);
	}

	private function started(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-26T10:00:00+00:00');
	}

	/**
	 * @return array<string, mixed>
	 */
	private function content(): array {
		return [
			'key'        => 'PRJ',
			'title'      => 'Launch',
			'registerId' => 7,
			'project'    => ['@self' => ['id' => 'p-1'], 'name' => 'Launch'],
			'schemas'    => [
				'task'  => ['a' => ['id' => 't1'], 'b' => ['id' => 't2']],
				'label' => [['id' => 'l1']],
			],
			'csv'        => [['id', 'title'], ['t1', 'Say "hi", then go'], ['t2', 'Two']],
			'comments'   => ['t1' => ['c1', 'c2'], 't2' => ['c3']],
		];
	}

	private function readable(string $contents): File {
		$stream = fopen('php://temp', 'w+');
		fwrite($stream, $contents);
		rewind($stream);
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn($stream);

		return $file;
	}

	private function entry(ZipArchive $zip, string $name): string {
		return (string)$zip->getFromName($name);
	}

	public function testWritesRecordsAndManifest(): void {
		$path     = $this->dir . '/export.zip';
		$manifest = $this->archive()->write($this->content(), $path, $this->started());

		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$this->assertEquals(['name' => 'Launch', '@self' => ['id' => 'p-1']], json_decode($this->entry($zip, 'project.json'), true));
		$this->assertCount(2, json_decode($this->entry($zip, 'task.json'), true));
		$this->assertSame([['id' => 't1'], ['id' => 't2']], json_decode($this->entry($zip, 'task.json'), true));
		$this->assertSame([['id' => 'l1']], json_decode($this->entry($zip, 'label.json'), true));
		$this->assertSame(['t1' => ['c1', 'c2'], 't2' => ['c3']], json_decode($this->entry($zip, 'comments.json'), true));
		$this->assertSame($manifest, json_decode($this->entry($zip, 'manifest.json'), true));
		$zip->close();

		$this->assertSame(['id' => 'p-1', 'key' => 'PRJ', 'title' => 'Launch'], $manifest['project']);
		$this->assertSame(ProjectExportService::PROFILE, $manifest['profile']);
		$this->assertSame('2026-12-26T10:00:00+00:00', $manifest['startedAt']);
		$this->assertSame(['planninq' => '1.2.3', 'openregister' => '9.8.7'], $manifest['versions']);
		$this->assertSame(7, $manifest['registerId']);
		$this->assertSame([], $manifest['skipped']);
	}

	public function testManifestCountsRowsPerEntry(): void {
		$manifest = $this->archive()->write($this->content(), $this->dir . '/export.zip', $this->started());

		$this->assertSame(['valueMode' => 'stored', 'rows' => 1], $manifest['files']['project.json']);
		$this->assertSame(['valueMode' => 'stored', 'rows' => 2], $manifest['files']['task.json']);
		$this->assertSame(['valueMode' => 'stored', 'rows' => 1], $manifest['files']['label.json']);
		$this->assertSame(['valueMode' => 'rendered', 'rows' => 2], $manifest['files']['tasks.csv']);
		$this->assertSame(['valueMode' => 'stored', 'rows' => 3], $manifest['files']['comments.json']);
	}

	public function testCsvQuotesFieldsWithCommasAndQuotes(): void {
		$path = $this->dir . '/export.zip';
		$this->archive()->write($this->content(), $path, $this->started());

		$zip = new ZipArchive();
		$zip->open($path);
		$csv = $this->entry($zip, 'tasks.csv');
		$zip->close();

		$this->assertSame("id,title\nt1,\"Say \"\"hi\"\", then go\"\nt2,Two\n", $csv);
	}

	public function testAnEmptyExportStillWritesAnEmptyCsvAndCommentsObject(): void {
		$path     = $this->dir . '/empty.zip';
		$manifest = $this->archive()->write([], $path, $this->started());

		$zip = new ZipArchive();
		$zip->open($path);
		$this->assertSame('', $this->entry($zip, 'tasks.csv'));
		$this->assertSame('{}', $this->entry($zip, 'comments.json'));
		$zip->close();

		$this->assertSame(0, $manifest['files']['tasks.csv']['rows']);
		$this->assertSame(0, $manifest['files']['comments.json']['rows']);
		$this->assertSame(['id' => '', 'key' => '', 'title' => ''], $manifest['project']);
		$this->assertNull($manifest['registerId']);
	}

	public function testProjectIdFallsBackToTheTopLevelId(): void {
		$manifest = $this->archive()->write(['project' => ['id' => 'plain-9']], $this->dir . '/x.zip', $this->started());

		$this->assertSame('plain-9', $manifest['project']['id']);
	}

	public function testDocumentsAreAddedAndTheirLocalCopiesRemoved(): void {
		$content          = $this->content();
		$content['files'] = [['path' => 'docs/plan.pdf', 'file' => $this->readable('PDFDATA')]];

		$path     = $this->dir . '/export.zip';
		$manifest = $this->archive()->write($content, $path, $this->started());

		$zip = new ZipArchive();
		$zip->open($path);
		$this->assertSame('PDFDATA', $this->entry($zip, 'docs/plan.pdf'));
		$zip->close();

		$this->assertSame(['valueMode' => 'file', 'rows' => 1], $manifest['files']['docs/plan.pdf']);
		$this->assertSame([], glob($this->dir . '/copy-*'));
	}

	public function testDocumentsWithTheSameNameGetANumberedName(): void {
		$content          = $this->content();
		$content['files'] = [
			['path' => 'docs/plan.pdf', 'file' => $this->readable('ONE')],
			['path' => 'docs/plan.pdf', 'file' => $this->readable('TWO')],
			['path' => 'docs/plan.pdf', 'file' => $this->readable('THREE')],
			['path' => 'README', 'file' => $this->readable('R1')],
			['path' => 'README', 'file' => $this->readable('R2')],
			['path' => '.hidden', 'file' => $this->readable('H1')],
			['path' => '.hidden', 'file' => $this->readable('H2')],
		];

		$path = $this->dir . '/export.zip';
		$this->archive()->write($content, $path, $this->started());

		$zip = new ZipArchive();
		$zip->open($path);
		$this->assertSame('ONE', $this->entry($zip, 'docs/plan.pdf'));
		$this->assertSame('TWO', $this->entry($zip, 'docs/plan (1).pdf'));
		$this->assertSame('THREE', $this->entry($zip, 'docs/plan (2).pdf'));
		$this->assertSame('R2', $this->entry($zip, 'README (1)'));
		$this->assertSame('H2', $this->entry($zip, '.hidden (1)'));
		$zip->close();
	}

	public function testAnUnreadableDocumentIsListedAsSkipped(): void {
		$unreadable = $this->createMock(File::class);
		$unreadable->method('fopen')->willThrowException(new \Exception('forbidden'));
		$notAStream = $this->createMock(File::class);
		$notAStream->method('fopen')->willReturn(false);

		$content            = $this->content();
		$content['skipped'] = [['item' => 'earlier', 'reason' => 'too big']];
		$content['files']   = [
			['path' => 'a.txt', 'file' => $unreadable],
			['path' => 'b.txt', 'file' => $notAStream],
			['path' => 'c.txt', 'file' => $this->readable('C')],
		];

		$path     = $this->dir . '/export.zip';
		$manifest = $this->archive()->write($content, $path, $this->started());

		$this->assertSame([
			['item' => 'earlier', 'reason' => 'too big'],
			['item' => 'a.txt', 'reason' => 'no read access'],
			['item' => 'b.txt', 'reason' => 'no read access'],
		], $manifest['skipped']);
		$this->assertArrayNotHasKey('a.txt', $manifest['files']);
		$this->assertArrayHasKey('c.txt', $manifest['files']);
	}

	public function testNoTemporaryFileForAnAttachmentThrows(): void {
		$tempManager = $this->createMock(ITempManager::class);
		$tempManager->method('getTemporaryFile')->willReturn(false);
		$archive = new ProjectExportArchive($tempManager, $this->appManager);

		$content          = $this->content();
		$content['files'] = [['path' => 'a.txt', 'file' => $this->readable('A')]];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No temporary file for an export attachment.');
		$archive->write($content, $this->dir . '/export.zip', $this->started());
	}

	public function testAZipPathThatIsADirectoryCannotBeOpened(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The export zip could not be opened for writing.');
		$this->archive()->write($this->content(), $this->dir, $this->started());
	}

	public function testAZipThatCannotBeWrittenThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The export zip could not be written.');
		set_error_handler(static fn (): bool => true);
		try {
			$this->archive()->write($this->content(), $this->dir . '/missing-dir/export.zip', $this->started());
		} finally {
			restore_error_handler();
		}
	}

	public function testObjectCountIsTheProjectPlusEverySchemaRow(): void {
		$this->assertSame(4, $this->archive()->objectCount($this->content()));
		$this->assertSame(1, $this->archive()->objectCount([]));
	}
}
