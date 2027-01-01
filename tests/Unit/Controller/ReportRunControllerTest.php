<?php

/**
 * The report run endpoint answers 401, 404 and the run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/specs/portfolio-flow-reports/spec.md#scenario-a-missing-report-shows-the-not-found-state
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\Planninq\Controller\ReportRunController;
use OCA\Planninq\Service\ReportRunService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class ReportRunControllerTest extends TestCase
{
    private function controller(?string $uid, ?array $answer, bool $orAvailable = true): ReportRunController
    {
        $session = $this->createStub(IUserSession::class);
        $user    = null;
        if ($uid !== null) {
            $user = $this->createStub(IUser::class);
            $user->method('getUID')->willReturn($uid);
        }

        $session->method('getUser')->willReturn($user);
        $container = $this->createStub(ContainerInterface::class);
        if ($orAvailable === true) {
            $container->method('get')->willReturn(new \stdClass());
        } else {
            $container->method('get')->willThrowException(new \RuntimeException('missing'));
        }

        $reports = $this->createStub(ReportRunService::class);
        $reports->method('run')->willReturn($answer);

        return new ReportRunController($this->createStub(IRequest::class), $session, $container, $reports, $this->createStub(LoggerInterface::class));
    }

    public function testSignedOutIs401(): void
    {
        $this->assertSame(401, $this->controller(null, [])->run('r1')->getStatus());
    }

    public function testWithoutOpenRegisterIs503(): void
    {
        $this->assertSame(503, $this->controller('anna', [], false)->run('r1')->getStatus());
    }

    public function testAnUnreadableReportIs404(): void
    {
        $this->assertSame(404, $this->controller('anna', null)->run('r1')->getStatus());
    }

    public function testAReadableReportIsAnswered(): void
    {
        $response = $this->controller('anna', ['buckets' => []])->run('r1');
        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['buckets' => []], $response->getData());
    }
}
