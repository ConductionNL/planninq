<?php

/**
 * Tests for TaskReferenceRun: reads the task payload and uuid once.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Listener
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

namespace OCA\Planninq\Tests\Unit\Listener;

use OCA\Planninq\Listener\TaskReferenceRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Listener\TaskReferenceRun::class)]
final class TaskReferenceRunTest extends TestCase {

	private function task(array $data, ?string $uuid): object {
		return new class($data, $uuid) {

			public function __construct(private array $data, private ?string $uuid) {
			}

			public function getObject(): array {
				return $this->data;
			}

			public function getUuid(): ?string {
				return $this->uuid;
			}
		};
	}//end task()

	public function testCopiesPayloadAndUuid(): void {
		$task = $this->task(['title' => 'Write tests'], 'abc-123');
		$run  = new TaskReferenceRun($task, ['x' => 1]);

		$this->assertSame(['title' => 'Write tests'], $run->data);
		$this->assertSame('abc-123', $run->ownId);
		$this->assertSame($task, $run->task);
		$this->assertSame(['x' => 1], $run->stored);
		$this->assertSame('', $run->projectId);
		$this->assertSame([], $run->project);
	}//end testCopiesPayloadAndUuid()

	public function testMissingUuidBecomesEmptyString(): void {
		$run = new TaskReferenceRun($this->task([], null), []);

		$this->assertSame('', $run->ownId);
		$this->assertSame([], $run->data);
	}//end testMissingUuidBecomesEmptyString()
}//end class
