<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Service\MailIntake;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\Planninq\Service\MailIntake\TaskAttachments;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A mailed attachment is written to the task through OpenRegister's file service, unshared.
 */
class TaskAttachmentsTest extends TestCase {

	/**
	 * The file is added to the task named by the uuid, with its name and content, and is not shared.
	 *
	 * @return void
	 */
	public function testTheFileIsAddedToTheTaskUnshared(): void {
		$files = $this->createMock(FileService::class);
		$files->expects($this->once())->method('addFile')->with(
			$this->callback(static fn (FileTarget $target): bool => $target->object === 'task-uuid-1'),
			$this->callback(static fn (FileUpload $upload): bool => (
				$upload->fileName === 'offer.pdf' && $upload->content === 'PDF-BYTES' && $upload->share === false
			))
		);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnMap([[FileService::class, $files]]);

		(new TaskAttachments($container))->attach('task-uuid-1', 'offer.pdf', 'PDF-BYTES');
	}//end testTheFileIsAddedToTheTaskUnshared()

	/**
	 * A refusal from OpenRegister reaches the caller, so the intake can report the failed attachment.
	 *
	 * @return void
	 */
	public function testARefusedFileSurfacesToTheCaller(): void {
		$files = $this->createStub(FileService::class);
		$files->method('addFile')->willThrowException(new \RuntimeException('quota exceeded'));
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($files);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('quota exceeded');

		(new TaskAttachments($container))->attach('task-uuid-1', 'offer.pdf', 'PDF-BYTES');
	}//end testARefusedFileSurfacesToTheCaller()
}//end class
