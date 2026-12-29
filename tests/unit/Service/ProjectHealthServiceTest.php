<?php

/**
 * Tests for ProjectHealthService: the health a project copies from its newest status report.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service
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

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\ProjectHealthService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class ProjectHealthServiceTest extends TestCase {
	/**
	 * The service over a membership double that serves the given stored reports and project.
	 *
	 * @param array<int,array{id:string,data:array<string,mixed>}> $reports The stored status reports.
	 * @param array<string,mixed>|null $project The stored project.
	 */
	private function service(array $reports = [], ?array $project = null, ?ContainerInterface $container = null, ?LoggerInterface $logger = null): ProjectHealthService {
		$membership = $this->createStub(ProjectMembershipServiceInterface::class);
		$membership->method('rows')->willReturn($reports);
		$membership->method('objectData')->willReturn($project);

		return new ProjectHealthService($membership, ($container ?? $this->createStub(ContainerInterface::class)), ($logger ?? $this->createStub(LoggerInterface::class)));
	}

	public function testTheHealthKeysAreTheSixAspectsThenOverallAndDate(): void {
		$this->assertSame(
			['healthMoney', 'healthOrganisation', 'healthTime', 'healthInformation', 'healthQuality', 'healthRisk', 'healthOverall', 'healthDate'],
			$this->service()->healthKeys()
		);
	}

	public function testAProjectsHealthKeepsOnlyNonEmptyStrings(): void {
		$health = $this->service()->healthOf(['healthMoney' => 'onTrack', 'healthTime' => '', 'healthRisk' => 5, 'title' => 'x']);

		$this->assertSame('onTrack', $health['healthMoney']);
		$this->assertNull($health['healthTime']);
		$this->assertNull($health['healthRisk']);
		$this->assertNull($health['healthOverall']);
		$this->assertArrayNotHasKey('title', $health);
	}

	public function testNoReportMeansNoHealth(): void {
		$health = $this->service()->healthFromReport(null);

		$this->assertSame(array_fill_keys($this->service()->healthKeys(), null), $health);
	}

	public function testTheOverallHealthIsTheWorstAspect(): void {
		$health = $this->service()->healthFromReport(['statusMoney' => 'onTrack', 'statusTime' => 'offTrack', 'statusRisk' => 'atRisk', 'statusQuality' => 'bogus', 'reportDate' => '2026-12-01T10:00:00+00:00']);

		$this->assertSame('onTrack', $health['healthMoney']);
		$this->assertSame('offTrack', $health['healthTime']);
		$this->assertNull($health['healthQuality']);
		$this->assertSame('offTrack', $health['healthOverall']);
		$this->assertSame('2026-12-01', $health['healthDate']);
	}

	public function testAReportWithoutAspectsLeavesOverallEmpty(): void {
		$health = $this->service()->healthFromReport(['reportDate' => '']);

		$this->assertNull($health['healthOverall']);
		$this->assertNull($health['healthDate']);
	}

	public function testTheNewestStoredReportWinsAndTheSavedOneIsSkippedByItsId(): void {
		$reports = [
			['id' => 'a', 'data' => ['reportDate' => '2026-11-01']],
			['id' => 'b', 'data' => ['reportDate' => '2026-12-01']],
			['id' => 'self', 'data' => ['reportDate' => '2027-01-01']],
		];

		$this->assertSame(['reportDate' => '2026-12-01'], $this->service($reports)->newestReport('p', 'self', null));
	}

	public function testASavingReportNewerThanTheStoredOnesWins(): void {
		$reports = [['id' => 'a', 'data' => ['reportDate' => '2026-11-01']]];
		$saving = ['reportDate' => '2026-12-05T08:00:00+00:00'];

		$this->assertSame($saving, $this->service($reports)->newestReport('p', 'new', $saving));
	}

	public function testASavingReportOlderThanAStoredOneLoses(): void {
		$reports = [['id' => 'a', 'data' => ['reportDate' => '2026-12-01']]];

		$this->assertSame(['reportDate' => '2026-12-01'], $this->service($reports)->newestReport('p', 'new', ['reportDate' => '2026-10-01']));
	}

	public function testNoReportsAtAllGivesNull(): void {
		$this->assertNull($this->service()->newestReport('p', 'r', null));
	}

	public function testRefreshDoesNothingForAProjectThatIsGone(): void {
		$this->assertFalse($this->service(project: null)->refresh('p', 'r', null));
	}

	public function testRefreshDoesNothingWhenTheProjectAlreadyHoldsTheHealth(): void {
		$project = ['healthTime' => 'atRisk', 'healthOverall' => 'atRisk', 'healthDate' => '2026-12-01'];
		$saving = ['statusTime' => 'atRisk', 'reportDate' => '2026-12-01'];

		$this->assertFalse($this->service(project: $project)->refresh('p', 'r', $saving));
	}

	public function testRefreshReportsAFailedWriteAndLogsIt(): void {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no object service'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('could not copy'), ['project' => 'p', 'exception' => 'no object service']);

		$this->assertFalse($this->service(project: ['title' => 'x'], container: $container, logger: $logger)->refresh('p', 'r', ['statusTime' => 'offTrack']));
	}
}
