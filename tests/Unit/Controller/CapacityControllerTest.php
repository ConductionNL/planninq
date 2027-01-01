<?php

/**
 * How the capacity endpoint answers a signed-in caller and refuses an anonymous one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\Planninq\Controller\CapacityController;
use OCA\Planninq\Service\CapacityReport;
use OCA\Planninq\Service\CapacityScope;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class CapacityControllerTest extends TestCase
{
    public function testAnAnonymousCallerIsRefused(): void
    {
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn(null);
        $report = $this->createMock(CapacityReport::class);
        $report->expects($this->never())->method('report');

        $response = (new CapacityController($this->createStub(IRequest::class), $session, $report))->index();
        $this->assertSame(401, $response->getStatus());
    }

    public function testTheReportIsAnsweredForThePortfolioAndTheChosenProjects(): void
    {
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($this->createStub(IUser::class));
        $report = $this->createMock(CapacityReport::class);
        $report->expects($this->once())->method('report')
            ->with(new CapacityScope('f1', ['p1', 'p2']), $this->anything())
            ->willReturn(['people' => [['uid' => 'anna']], 'projects' => []]);

        $response = (new CapacityController($this->createStub(IRequest::class), $session, $report))->index('f1', ' p1, p2,,p1 ');
        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['people' => [['uid' => 'anna']], 'projects' => []], $response->getData());
    }

    public function testAReportThatCannotBeReadIsAnsweredAsAJsonError(): void
    {
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($this->createStub(IUser::class));
        $report = $this->createMock(CapacityReport::class);
        $report->method('report')->willThrowException(new \RuntimeException('Register not found'));

        $response = (new CapacityController($this->createStub(IRequest::class), $session, $report))->index();
        $this->assertSame(500, $response->getStatus());
        $this->assertSame(['error' => 'The capacity report could not be read.'], $response->getData());
    }
}
