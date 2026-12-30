<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\BoardViewPreferenceService;
use OCA\Planninq\Service\DefaultViewPreferenceService;
use OCA\Planninq\Service\PersonalPreferenceWriter;
use OCA\Planninq\Service\RunningTimerPreferenceService;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PersonalPreferenceWriter: each preference is written only when the
 * update carries it, through its own store.
 */
#[CoversClass(PersonalPreferenceWriter::class)]
#[UsesClass(BoardViewPreferenceService::class)]
#[UsesClass(DefaultViewPreferenceService::class)]
#[UsesClass(RunningTimerPreferenceService::class)]
final class PersonalPreferenceWriterTest extends TestCase {

	/**
	 * User values written so far, keyed "<user>/<key>".
	 *
	 * @var array<string,string>
	 */
	private array $stored = [];

	/**
	 * The writer under test, on an in-memory IConfig.
	 *
	 * @var PersonalPreferenceWriter
	 */
	private PersonalPreferenceWriter $writer;

	/**
	 * Build the writer on an IConfig that keeps user values in $stored.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$config = $this->createMock(type: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $userId, string $app, string $key, mixed $default = ''): string => ($this->stored[$userId.'/'.$key] ?? (string) $default)
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $userId, string $app, string $key, string $value): void {
				$this->stored[$userId.'/'.$key] = $value;
			}
		);
		$config->method('deleteUserValue')->willReturnCallback(
			function (string $userId, string $app, string $key): void {
				unset($this->stored[$userId.'/'.$key]);
			}
		);

		$this->writer = new PersonalPreferenceWriter(config: $config);
	}//end setUp()

	/**
	 * An update without any view preference writes nothing.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutPreferencesWritesNothing(): void {
		$this->writer->save(userId: 'anna', data: ['notify_due_reminder' => 'true', 'unrelated' => 'x']);

		self::assertSame(expected: [], actual: $this->stored);
	}//end testAnUpdateWithoutPreferencesWritesNothing()

	/**
	 * The default view and the board view land under their own keys for the given user.
	 *
	 * @return void
	 */
	public function testTheDefaultViewAndABoardViewAreWrittenForTheUser(): void {
		$this->writer->save(
			userId: 'anna',
			data: [
				DefaultViewPreferenceService::KEY      => 'list',
				PersonalPreferenceWriter::BOARD_VIEW_KEY => ['project' => 'p-1', 'colour' => 'label', 'group' => 'priority'],
			]
		);

		self::assertSame(expected: 'list', actual: $this->stored['anna/'.DefaultViewPreferenceService::KEY]);
		self::assertSame(
			expected: '{"p-1":{"colour":"label","group":"priority"}}',
			actual: $this->stored['anna/'.BoardViewPreferenceService::KEY]
		);
		self::assertCount(expectedCount: 2, haystack: $this->stored);
	}//end testTheDefaultViewAndABoardViewAreWrittenForTheUser()

	/**
	 * A board view that names no project, or a non-string project, is ignored.
	 *
	 * @return void
	 */
	public function testABoardViewWithoutAProjectIsIgnored(): void {
		$this->writer->save(userId: 'anna', data: [PersonalPreferenceWriter::BOARD_VIEW_KEY => ['colour' => 'label']]);
		$this->writer->save(userId: 'anna', data: [PersonalPreferenceWriter::BOARD_VIEW_KEY => ['project' => 7]]);
		$this->writer->save(userId: 'anna', data: [PersonalPreferenceWriter::BOARD_VIEW_KEY => 'p-1']);

		self::assertSame(expected: [], actual: $this->stored);
	}//end testABoardViewWithoutAProjectIsIgnored()

	/**
	 * A running timer is written when the update carries one.
	 *
	 * @return void
	 */
	public function testARunningTimerIsWritten(): void {
		$timer = ['task' => 'task-1', 'startedAt' => '2026-11-14T09:30:00+01:00'];

		$this->writer->save(userId: 'ben', data: [RunningTimerPreferenceService::KEY => $timer]);

		self::assertArrayHasKey(key: 'ben/'.RunningTimerPreferenceService::KEY, array: $this->stored);
		self::assertSame(
			expected: $timer,
			actual: json_decode($this->stored['ben/'.RunningTimerPreferenceService::KEY], true)
		);
	}//end testARunningTimerIsWritten()
}//end class
