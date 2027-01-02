<?php

/**
 * A saved report is run over the projects the viewer may read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/specs/portfolio-flow-reports/spec.md#scenario-hidden-projects-are-counted
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\ReportRunService;
use PHPUnit\Framework\TestCase;

use OCA\Planninq\Service\FlowHistoryService;
use Psr\Container\ContainerInterface;

class ReportRunServiceTest extends TestCase
{
    private function rows(array $readable): FlowHistoryService
    {
        $rows = $this->createStub(FlowHistoryService::class);
        $rows->method('canRead')->willReturnCallback(static fn (object $o, string $schema, string $id): bool => in_array($id, $readable, true));
        $rows->method('plainRow')->willReturnCallback(static fn ($row): array => (array) $row);
        return $rows;
    }

    private function objects(?array $report): object
    {
        return new class($report) {
            public array $searched = [];

            public array $rbac = [];

            public function __construct(private ?array $report)
            {
            }

            public function find(string $id, object $options, bool $_rbac = true): ?array
            {
                return $this->report;
            }

            public function searchObjectsBySlug(object $target, array $filters, bool $_rbac = false): array
            {
                $this->rbac[] = $_rbac;
                $this->searched[] = $filters;
                return ['results' => [['status' => 'open'], ['status' => ($filters['project'] === 'p1' ? 'done' : 'open')]]];
            }
        };
    }

    public function testAnUnreadableReportIsNull(): void
    {
        $this->assertNull((new ReportRunService($this->rows([]), $this->createStub(ContainerInterface::class)))->checkReadAndRun($this->objects(null), ['id' => 'r1', 'user' => 'anna']));
    }

    public function testOnlyReadableProjectsAreCountedAndTheRestIsReported(): void
    {
        $report  = ['title' => 'Open work', 'owner' => 'anna', 'projects' => ['p1', 'p2', 'p3'], 'groupBy' => 'status', 'metric' => 'count', 'filters' => ['priority' => 'high']];
        $objects = $this->objects($report);
        $answer  = (new ReportRunService($this->rows(['p1', 'p2']), $this->createStub(ContainerInterface::class)))->checkReadAndRun($objects, ['id' => 'r1', 'user' => 'anna']);

        $this->assertEquals([['key' => 'open', 'value' => 3], ['key' => 'done', 'value' => 1]], $answer['buckets']);
        $this->assertSame(['hidden' => 1, 'total' => 3], $answer['visibility']);
        $this->assertTrue($answer['report']['isOwner']);
        $this->assertSame('Open work', $answer['report']['title']);
        $this->assertCount(2, $objects->searched);
        $this->assertSame([true, true], $objects->rbac);
        $this->assertSame('high', $objects->searched[0]['priority']);
        $this->assertSame('p1', $objects->searched[0]['project']);
    }

    public function testAnotherViewerIsNotTheOwner(): void
    {
        $answer = (new ReportRunService($this->rows([]), $this->createStub(ContainerInterface::class)))->checkReadAndRun($this->objects(['projects' => [], 'owner' => 'anna']), ['id' => 'r1', 'user' => 'bob']);
        $this->assertFalse($answer['report']['isOwner']);
        $this->assertSame([], $answer['buckets']);
    }

    public function testTheObjectServiceIsNullWithoutOpenRegister(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willThrowException(new \RuntimeException('missing'));

        $this->assertNull((new ReportRunService($this->rows([]), $container))->objects());
    }

    public function testTheObjectServiceIsClearedOfEarlierRegisters(): void
    {
        $service   = new class() {
            public bool $cleared = false;

            public function clearCurrents(): void
            {
                $this->cleared = true;
            }
        };
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturn($service);

        $this->assertSame($service, (new ReportRunService($this->rows([]), $container))->objects());
        $this->assertTrue($service->cleared);
    }
}
