<?php

/**
 * How the capacity report reads the caller's projects and tasks and narrows them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-counts-only-what-the-caller-may-read
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\Planninq\Service\CapacityReport;
use OCA\Planninq\Service\CapacityScope;
use OCA\Planninq\Service\CapacityTally;
use OCA\Planninq\Service\OpenRegisterObjects;
use OCP\IL10N;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class CapacityReportTest extends TestCase
{
    /**
     * A stand-in for OpenRegister's ObjectService that answers only what the caller may read.
     *
     * @var object
     */
    private object $service;

    protected function setUp(): void
    {
        $this->service = new class {
            /** @var array<int, array<string, mixed>> */
            public array $calls = [];

            public function searchObjectsBySlug(object $target, array $filters, bool $_rbac = false): array
            {
                $this->calls[] = [$target->schema, $filters];
                if ($_rbac !== true) {
                    throw new \LogicException('The report must read with the caller\'s rights.');
                }
                if ($target->schema === 'project') {
                    return ['results' => [
                        ['id' => 'p1', 'title' => 'Archive', 'portfolio' => 'f1', 'members' => ['anna']],
                        ['@self' => ['id' => 'p2'], 'title' => 'Website', 'portfolio' => ['id' => 'f2']],
                        ['id' => 'p3', 'title' => 'Intranet'],
                    ]];
                }

                $tasks = [
                    'p1' => [['project' => 'p1', 'status' => 'todo', 'assignedTo' => 'anna']],
                    'p2' => [['project' => ['id' => 'p2'], 'status' => 'todo', 'assignedTo' => 'anna'], ['project' => 'p2', 'status' => 'todo', 'assignedTo' => 'bram']],
                    'p3' => [['project' => 'p3', 'status' => 'todo', 'assignedTo' => 'cees']],
                ];
                $found = [];
                foreach ((array) $filters['project'] as $id) {
                    $found = array_merge($found, $tasks[$id] ?? []);
                }

                return ['results' => $found];
            }
        };
    }

    private function report(?object $service): CapacityReport
    {
        $objects = $this->createMock(OpenRegisterObjects::class);
        $objects->method('objectService')->willReturn($service);
        $users = $this->createStub(IUserManager::class);
        $users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => $uid === 'anna' ? 'Anna de Vries' : null);
        $l10n = $this->createStub(IL10N::class);
        $l10n->method('t')->willReturnArgument(0);
        return new CapacityReport($objects, new CapacityTally(), $users, $l10n);
    }

    public function testEveryReadableActiveProjectIsCounted(): void
    {
        $result = $this->report($this->service)->report(new CapacityScope(), new DateTimeImmutable('2027-01-11'));

        $this->assertSame(['p1', 'p2', 'p3'], array_column($result['projects'], 'id'));
        $this->assertSame(['anna', 'bram', 'cees'], array_column($result['people'], 'uid'));
        $this->assertSame(2, $result['people'][0]['open']);
        $this->assertSame(['Anna de Vries', 'bram', 'cees'], array_column($result['people'], 'name'));
        $this->assertSame(0, $result['people'][0]['hours']);
        $this->assertSame(['project', ['status' => 'active', '_limit' => 5000]], $this->service->calls[0]);
        $this->assertCount(2, $this->service->calls);
        $this->assertSame(['task', ['project' => ['p1', 'p2', 'p3'], '_limit' => 5000]], $this->service->calls[1]);
    }

    public function testThePortfolioAndTheChosenProjectsNarrowTheReport(): void
    {
        $now = new DateTimeImmutable('2027-01-11');
        $this->assertSame(['p2'], array_column($this->report($this->service)->report(new CapacityScope('f2'), $now)['projects'], 'id'));
        $this->assertSame(['p3'], array_column($this->report($this->service)->report(new CapacityScope('none'), $now)['projects'], 'id'));
        $this->assertSame(['p1', 'p3'], array_column($this->report($this->service)->report(new CapacityScope('', ['p1', 'p3']), $now)['projects'], 'id'));
    }

    public function testWithoutOpenRegisterTheReportIsEmpty(): void
    {
        $this->assertSame(['people' => [], 'projects' => []], $this->report(null)->report(new CapacityScope(), new DateTimeImmutable()));
    }
}
