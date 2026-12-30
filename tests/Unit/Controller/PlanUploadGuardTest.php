<?php

/**
 * PlanUploadGuard: which uploads the plan import refuses before reading them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\Planninq\Controller\PlanUploadGuard;
use OCA\Planninq\Exception\MsProjectImportException;
use OCA\Planninq\Service\MsProjectPlanParser;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The upload check of the Microsoft Project import.
 */
#[CoversClass(PlanUploadGuard::class)]
#[UsesClass(MsProjectPlanParser::class)]
#[UsesClass(MsProjectImportException::class)]
final class PlanUploadGuardTest extends TestCase {

	/**
	 * A temp file the test removes afterwards.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * Create a readable temp file.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->path = (string) tempnam(sys_get_temp_dir(), 'plan');
		file_put_contents($this->path, '<Project/>');
	}

	/**
	 * Remove the temp file.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		@unlink($this->path);
	}

	/**
	 * No file, a failed upload and an unreadable path are all "no file".
	 *
	 * @return void
	 */
	public function testAnUnreadableUploadIsRefusedAsNoFile(): void {
		$cases = [
			null,
			['error' => UPLOAD_ERR_PARTIAL, 'tmp_name' => $this->path, 'size' => 10],
			['error' => UPLOAD_ERR_OK, 'tmp_name' => $this->path . '.missing', 'size' => 10],
			['tmp_name' => $this->path],
		];

		foreach ($cases as $file) {
			$response = (new PlanUploadGuard())->refusal($file);
			$this->assertNotNull($response);
			$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
			$this->assertSame('noFile', $response->getData()['reason']);
		}
	}

	/**
	 * A file above the size limit is refused with the too-large reason.
	 *
	 * @return void
	 */
	public function testAFileAboveTheLimitIsRefused(): void {
		$response = (new PlanUploadGuard())->refusal(
			['error' => UPLOAD_ERR_OK, 'tmp_name' => $this->path, 'size' => MsProjectPlanParser::MAX_BYTES + 1]
		);

		$this->assertNotNull($response);
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(MsProjectImportException::TOO_LARGE, $response->getData()['reason']);
	}

	/**
	 * A readable file at exactly the limit is accepted.
	 *
	 * @return void
	 */
	public function testAReadableFileWithinTheLimitIsAccepted(): void {
		$this->assertNull(
			(new PlanUploadGuard())->refusal(['error' => UPLOAD_ERR_OK, 'tmp_name' => $this->path, 'size' => MsProjectPlanParser::MAX_BYTES])
		);
	}
}
