<?php

/**
 * How the OpenProject link endpoints answer a signed-in and an anonymous caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-no-integration-openproject
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\Planninq\Controller\OpenProjectController;
use OCA\Planninq\Service\OpenProjectLinkService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class OpenProjectControllerTest extends TestCase
{
    public function testAnAnonymousCallerIsRefused(): void
    {
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn(null);
        $link = $this->createMock(OpenProjectLinkService::class);
        $link->expects($this->never())->method('status');
        $link->expects($this->never())->method('portfolios');
        $controller = new OpenProjectController($this->createStub(IRequest::class), $link, $session);

        $this->assertSame(401, $controller->status()->getStatus());
        $this->assertSame(401, $controller->portfolios()->getStatus());
    }

    public function testTheStatusAndThePortfoliosAreAnsweredForTheCaller(): void
    {
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('admin');
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $link = $this->createMock(OpenProjectLinkService::class);
        $link->method('status')->with('admin')->willReturn(['available' => false, 'connected' => false, 'reason' => 'not-installed']);
        $link->method('portfolios')->with('admin')->willReturn([['projectId' => 1, 'name' => 'Digital services', 'type' => 'portfolio']]);
        $controller = new OpenProjectController($this->createStub(IRequest::class), $link, $session);

        $this->assertSame(['available' => false, 'connected' => false, 'reason' => 'not-installed'], $controller->status()->getData());
        $this->assertSame(
            ['portfolios' => [['projectId' => 1, 'name' => 'Digital services', 'type' => 'portfolio']]],
            $controller->portfolios()->getData()
        );
    }

    public function testAnAdminLinksAndUnlinksAPortfolio(): void
    {
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('admin');
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $link = $this->createMock(OpenProjectLinkService::class);
        $stored = ['projectId' => 1, 'name' => 'Digital services', 'linkedBy' => 'admin', 'state' => 'linked'];
        $link->method('link')->willReturnMap([
            ['ruimte', ['projectId' => 1, 'userId' => 'admin'], $stored],
            ['ruimte', ['projectId' => 99, 'userId' => 'admin'], null],
        ]);
        $link->method('unlink')->willReturnMap([['ruimte', true], ['gone', false]]);
        $controller = new OpenProjectController($this->createStub(IRequest::class), $link, $session);

        $this->assertSame(['openproject' => $stored], $controller->link(id: 'ruimte', projectId: 1)->getData());
        $this->assertSame(404, $controller->link(id: 'ruimte', projectId: 99)->getStatus());
        $this->assertSame(['openproject' => null], $controller->unlink(id: 'ruimte')->getData());
        $this->assertSame(404, $controller->unlink(id: 'gone')->getStatus());
    }

    public function testAnAnonymousCallerCannotLink(): void
    {
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn(null);
        $link = $this->createMock(OpenProjectLinkService::class);
        $link->expects($this->never())->method('link');
        $controller = new OpenProjectController($this->createStub(IRequest::class), $link, $session);

        $this->assertSame(401, $controller->link(id: 'ruimte', projectId: 1)->getStatus());
    }
}
