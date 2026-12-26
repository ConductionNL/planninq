<?php

/**
 * Unit tests for MoveTaskReportsToTemplates: each saved task report becomes exactly one template.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Repair
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Repair;

use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Repair\MoveTaskReportsToTemplates;
use OCA\Planninq\Service\ObjectRows;
use OCA\Planninq\Service\TaskReportTemplate;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(MoveTaskReportsToTemplates::class)]
#[UsesClass(TaskReportTemplate::class)]
#[UsesClass(ObjectRows::class)]
class MoveTaskReportsToTemplatesTest extends TestCase {

	/**
	 * The templates the fake register holds, as rows with a uuid and data.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $templates = [];

	/**
	 * The saves made: data, register, schema and owner.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * Whether the next save throws.
	 *
	 * @var bool
	 */
	public bool $failSave = false;

	/**
	 * A repair step over a fake ObjectService and the given reports.
	 *
	 * @param array<int, array{id:string,data:array<string,mixed>}> $reports   The taskReport rows.
	 * @param bool                                                   $available Whether OpenRegister is installed.
	 *
	 * @return MoveTaskReportsToTemplates
	 */
	private function step(array $reports, bool $available=true): MoveTaskReportsToTemplates {
		$test          = $this;
		$objectService = new class($test) {
			public function __construct(private MoveTaskReportsToTemplatesTest $test) {
			}

			public function searchObjectsBySlug(mixed $target, array $filters, bool $_rbac, bool $_multitenancy): array {
				if ($target->register !== 'report-templates' || $target->schema !== 'report-templates' || ($filters['app'] ?? null) !== 'planninq') {
					return [];
				}

				return ['results' => $this->test->templates];
			}

			public function saveObject(array $object, mixed $options, bool $_rbac, bool $_multitenancy): array {
				if ($this->test->failSave === true) {
					$this->test->failSave = false;
					throw new \RuntimeException('refused');
				}

				$this->test->saved[]     = ['data' => $object, 'register' => $options->target->register, 'schema' => $options->target->schema, 'owner' => $options->actor->owner, 'rbac' => $_rbac];
				$this->test->templates[] = ['id' => 't-' . count($this->test->templates), 'slug' => $object['slug']] + $object;
				return $object;
			}
		};

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$membership = $this->createMock(ProjectMembershipServiceInterface::class);
		$membership->method('isAvailable')->willReturn($available);
		$membership->method('rows')->willReturnCallback(
			static fn (string $schema, array $filters): array => ($schema === 'taskReport' ? $reports : [])
		);

		return new MoveTaskReportsToTemplates(container: $container, membership: $membership, mapping: new TaskReportTemplate(), logger: $this->createStub(LoggerInterface::class));
	}//end step()

	/**
	 * Two saved reports.
	 *
	 * @return array<int, array{id:string,data:array<string,mixed>}>
	 */
	private function reports(): array {
		return [
			['id' => 'r-1', 'data' => ['title' => 'Open work', 'owner' => 'olga', 'shared' => 'private', 'projects' => ['p-1'], 'filters' => ['status' => 'open'], 'groupBy' => 'priority', 'metric' => 'count', 'password' => 'hunter2']],
			['id' => 'r-2', 'data' => ['title' => 'Points', 'owner' => 'otto', 'shared' => 'readers', 'readers' => ['mia'], 'readerGroups' => ['board'], 'groupBy' => 'assignedTo', 'metric' => 'sum', 'sumField' => 'storyPoints', 'token' => 'abc']],
		];
	}//end reports()

	/**
	 * Every report becomes one template in report-templates, owned by its owner, with no secret copied.
	 *
	 * @return void
	 */
	public function testEveryReportBecomesOneTemplate(): void {
		$this->step(reports: $this->reports())->run($this->createStub(IOutput::class));

		self::assertCount(2, $this->saved);
		self::assertSame(['report-templates', 'report-templates', 'olga'], [$this->saved[0]['register'], $this->saved[0]['schema'], $this->saved[0]['owner']]);
		self::assertSame('otto', $this->saved[1]['owner']);
		self::assertFalse($this->saved[0]['rbac']);
		self::assertSame((new TaskReportTemplate())->fromReport(id: 'r-1', report: $this->reports()[0]['data']), $this->saved[0]['data']);
		self::assertSame(['status' => 'open', 'project' => ['p-1']], $this->saved[0]['data']['dataSource']['filters']);
		self::assertSame('priority', $this->saved[0]['data']['sections'][0]['groupBy']);
		self::assertSame(['mia'], $this->saved[1]['data']['readers']);
		self::assertSame(['board'], $this->saved[1]['data']['readerGroups']);
		$flat = json_encode($this->saved);
		self::assertStringNotContainsString('hunter2', (string)$flat);
		self::assertStringNotContainsString('"abc"', (string)$flat);
	}//end testEveryReportBecomesOneTemplate()

	/**
	 * A second run finds the templates it made and writes nothing.
	 *
	 * @return void
	 */
	public function testSecondRunWritesNothing(): void {
		$this->step(reports: $this->reports())->run($this->createStub(IOutput::class));
		$this->step(reports: $this->reports())->run($this->createStub(IOutput::class));

		self::assertCount(2, $this->saved);
		self::assertSame(['task-report-r-1', 'task-report-r-2'], array_column(array_column($this->saved, 'data'), 'slug'));
	}//end testSecondRunWritesNothing()

	/**
	 * One refused save does not stop the others, and the next run writes the missing one.
	 *
	 * @return void
	 */
	public function testRefusedSaveIsRetriedOnTheNextRun(): void {
		$this->failSave = true;
		$this->step(reports: $this->reports())->run($this->createStub(IOutput::class));
		self::assertSame(['task-report-r-2'], array_column(array_column($this->saved, 'data'), 'slug'));

		$this->step(reports: $this->reports())->run($this->createStub(IOutput::class));
		self::assertSame(['task-report-r-2', 'task-report-r-1'], array_column(array_column($this->saved, 'data'), 'slug'));
	}//end testRefusedSaveIsRetriedOnTheNextRun()

	/**
	 * Without OpenRegister the step warns and writes nothing.
	 *
	 * @return void
	 */
	public function testSkipsWithoutOpenRegister(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('warning');
		$this->step(reports: $this->reports(), available: false)->run($output);

		self::assertSame([], $this->saved);
	}//end testSkipsWithoutOpenRegister()
}//end class
