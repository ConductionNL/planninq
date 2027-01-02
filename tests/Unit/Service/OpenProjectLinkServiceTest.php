<?php

/**
 * What the OpenProject link offers a person, with a fake integration_openproject.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-no-integration-openproject
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\OpenProjectLinkService;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

class OpenProjectLinkServiceTest extends TestCase
{
    public function testWithoutTheIntegrationTheLinkIsNotAvailable(): void
    {
        $service = $this->service(api: null, token: 'x');

        $this->assertSame(['available' => false, 'connected' => false, 'reason' => 'not-installed'], $service->status('admin'));
        $this->assertSame([], $service->portfolios('admin'));
    }

    public function testAPersonWithoutAnOpenProjectAccountIsNotConnected(): void
    {
        $service = $this->service(api: $this->fakeApi([]), token: '');

        $this->assertSame(['available' => true, 'connected' => false, 'reason' => 'not-connected'], $service->status('admin'));
        $this->assertSame([], $service->portfolios('admin'));
    }

    public function testAConnectedPersonSeesOnlyPortfoliosAndProgrammes(): void
    {
        $answer = ['_embedded' => ['elements' => [
            ['id' => 1, 'name' => 'Digital services', 'workspaceType' => 'portfolio'],
            ['id' => 2, 'name' => 'Ruimte', 'workspaceType' => 'program'],
            ['id' => 3, 'name' => 'A project', 'workspaceType' => 'project'],
        ]]];
        $service = $this->service(api: $this->fakeApi($answer), token: 'secret');

        $this->assertSame(['available' => true, 'connected' => true, 'reason' => ''], $service->status('admin'));
        $this->assertSame(
            [
                ['projectId' => 1, 'name' => 'Digital services', 'type' => 'portfolio'],
                ['projectId' => 2, 'name' => 'Ruimte', 'type' => 'program'],
            ],
            $service->portfolios('admin')
        );
    }

    public function testAFailingOpenProjectGivesNoPortfolios(): void
    {
        $api = new class {
            public function request(): array {
                throw new \RuntimeException('down');
            }
        };

        $this->assertSame([], $this->service(api: $api, token: 'secret')->portfolios('admin'));
    }

    public function testAPortfolioTheAdminDoesNotSeeIsNotLinked(): void
    {
        $answer = ['_embedded' => ['elements' => [['id' => 1, 'name' => 'Digital services', 'workspaceType' => 'portfolio']]]];
        $service = $this->service(api: $this->fakeApi($answer), token: 'secret');

        $this->assertNull($service->link(portfolioId: 'p1', pick: ['projectId' => 99, 'userId' => 'admin']));
        $this->assertNull($this->service(api: null, token: '')->link(portfolioId: 'p1', pick: ['projectId' => 1, 'userId' => 'admin']));
    }

    private function fakeApi(array $answer): object
    {
        return new class($answer) {
            public function __construct(private array $answer) {
            }

            public function request(string $userId, string $endPoint, array $params, string $method): array {
                return $this->answer;
            }
        };
    }

    private function service(?object $api, string $token): OpenProjectLinkService
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturn($api !== null);
        $container->method('get')->willReturn($api);
        $config = $this->createStub(IConfig::class);
        $config->method('getUserValue')->willReturn($token);

        return new OpenProjectLinkService($container, $config, new NullLogger());
    }
}
