<?php

/**
 * Tests for OpenProjectLinkService writing a portfolio's link as the system.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';
require_once __DIR__ . '/../Support/MembershipFixture.php';

use OCA\Planninq\Service\OpenProjectLinkService;
use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Link and unlink over an in-memory OpenRegister and a fake OpenProject.
 */
#[CoversClass(OpenProjectLinkService::class)]
#[UsesClass(\OCA\Planninq\Service\SystemObjectReader::class)]
#[UsesClass(\OCA\Planninq\Service\OpenRegisterSystemScope::class)]
#[UsesClass(\OCA\Planninq\Service\ObjectRows::class)]
#[UsesClass(\OCA\Planninq\Listener\TaskScopeResolver::class)]
class OpenProjectLinkStoreTest extends TestCase {
	use MembershipFixture;

	private const PORTFOLIO = '22222222-2222-4222-8222-222222222222';

	/**
	 * The service over the fixture's OpenRegister and a fake OpenProject that lists one portfolio.
	 *
	 * @param bool $installed Whether the app manager reports OpenRegister installed.
	 *
	 * @return OpenProjectLinkService
	 */
	private function service(bool $installed = true): OpenProjectLinkService {
		$inner = $this->container();
		$api   = new class {
			/**
			 * The integration's request.
			 *
			 * @param string               $userId   The person.
			 * @param string               $endPoint The end point.
			 * @param array<string,mixed>  $params   The parameters.
			 * @param string               $method   The HTTP method.
			 *
			 * @return array<string,mixed>
			 */
			public function request(string $userId, string $endPoint, array $params, string $method): array {
				return ['_embedded' => ['elements' => [['id' => 1, 'name' => 'Digital services', 'workspaceType' => 'portfolio']]]];
			}
		};
		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => ($id === OpenProjectLinkService::API_SERVICE ? $api : $inner->get($id))
		);
		$config = $this->createStub(type: IConfig::class);
		$config->method('getUserValue')->willReturn('token');
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('isInstalled')->willReturn($installed);
		$appConfig = $this->createStub(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnMap(
			[['integration_openproject', 'openproject_instance_url', '', false, 'https://op.example/']]
		);
		$service = new OpenProjectLinkService($container, $config, new NullLogger(), appManager: $apps, appConfig: $appConfig);
		$this->objects->seed(schema: 'projectPortfolio', uuid: self::PORTFOLIO, data: ['title' => 'Ruimte', 'managers' => ['anna']]);

		return $service;
	}//end service()

	/**
	 * Scenario: An admin links "Ruimte". The link holds the name OpenProject gave and the admin's id, and the rest of the portfolio stays.
	 *
	 * @return void
	 */
	public function testLinkingStoresTheLinkAsTheSystem(): void {
		$service = $this->service();

		$link = $service->link(portfolioId: self::PORTFOLIO, pick: ['projectId' => 1, 'userId' => 'admin']);

		self::assertSame(expected: ['projectId', 'name', 'href', 'linkedBy', 'syncedAt', 'state'], actual: array_keys((array)$link));
		self::assertSame(expected: 'https://op.example/projects/1', actual: $link['href'], message: 'the link carries its OpenProject address');
		self::assertSame(expected: ['Digital services', 'admin', 'linked'], actual: [$link['name'], $link['linkedBy'], $link['state']]);
		$save = $this->objects->saves[0];
		self::assertSame(expected: [self::PORTFOLIO, 'projectPortfolio', false, false, true], actual: [$save['uuid'], $save['schema'], $save['_rbac'], $save['_multitenancy'], $save['silent']]);
		self::assertSame(expected: ['Ruimte', ['anna']], actual: [$save['object']['title'], $save['object']['managers']]);
		self::assertSame(expected: $link, actual: $save['object']['openproject']);
	}//end testLinkingStoresTheLinkAsTheSystem()

	/**
	 * Unlinking stores no link, and a portfolio that is gone is not unlinked.
	 *
	 * @return void
	 */
	public function testUnlinkingClearsTheLink(): void {
		$service = $this->service();

		self::assertTrue($service->unlink(portfolioId: self::PORTFOLIO));
		self::assertNull(actual: $this->objects->saves[0]['object']['openproject']);
		self::assertFalse($service->unlink(portfolioId: '33333333-3333-4333-8333-333333333333'));
		self::assertCount(expectedCount: 1, haystack: $this->objects->saves);
	}//end testUnlinkingClearsTheLink()

	/**
	 * Without OpenRegister installed nothing is looked up or saved, and the link answers null.
	 *
	 * @return void
	 */
	public function testNoSaveWithoutOpenRegister(): void {
		$service = $this->service(installed: false);

		self::assertNull($service->link(portfolioId: self::PORTFOLIO, pick: ['projectId' => 1, 'userId' => 'admin']));
		self::assertSame(expected: [], actual: $this->objects->saves);
	}//end testNoSaveWithoutOpenRegister()
}//end class
