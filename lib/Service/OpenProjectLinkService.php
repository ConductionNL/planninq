<?php

/**
 * Planninq OpenProjectLinkService
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads what integration_openproject offers a person: whether the link can
 * work for them and which OpenProject portfolios and programmes they see. The
 * app is resolved by class name because it may be absent.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/openproject-portfoliq-link/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The OpenProject side of the portfolio link, through integration_openproject.
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md
 */
class OpenProjectLinkService {

	/**
	 * The integration's API service, resolved by name.
	 *
	 * @var string
	 */
	public const API_SERVICE = 'OCA\\OpenProject\\Service\\OpenProjectAPIService';

	/**
	 * The app id of the integration.
	 *
	 * @var string
	 */
	private const INTEGRATION_APP = 'integration_openproject';

	/**
	 * OpenProject workspace types a planninq portfolio can link to.
	 *
	 * @var array<int,string>
	 */
	private const WORKSPACE_TYPES = ['portfolio', 'program'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the integration's API service.
	 * @param IConfig            $config    Tells whether the person connected their account.
	 * @param LoggerInterface    $logger    The logger.
	 * @param OpenRegisterSystemScope $systemScope OpenRegister's system-operation scope, which the link actions write under.
	 * @param IAppManager|null        $appManager  Tells whether OpenRegister is installed before its ObjectService is looked up.
	 * @param IAppConfig|null         $appConfig   Reads the OpenProject address integration_openproject is configured with.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IConfig $config,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterSystemScope $systemScope = new OpenRegisterSystemScope(),
		private readonly ?IAppManager $appManager = null,
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * Whether the link can work for a person.
	 *
	 * @param string $userId The person.
	 *
	 * @return array{available:bool,connected:bool,reason:string} `reason` is empty, `not-installed` or `not-connected`.
	 *
	 * @spec openspec/changes/openproject-portfoliq-link/tasks.md#task-2.1
	 */
	public function status(string $userId): array {
		if ($this->apiService() === null) {
			return ['available' => false, 'connected' => false, 'reason' => 'not-installed'];
		}

		$token = $this->config->getUserValue($userId, self::INTEGRATION_APP, 'token', '');
		if ($token === '') {
			return ['available' => true, 'connected' => false, 'reason' => 'not-connected'];
		}

		return ['available' => true, 'connected' => true, 'reason' => ''];
	}//end status()

	/**
	 * The portfolios and programmes the person sees in OpenProject.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int,array{projectId:int,name:string,type:string}> Empty when the link cannot work or OpenProject fails.
	 *
	 * @spec openspec/changes/openproject-portfoliq-link/tasks.md#task-2.1
	 */
	public function portfolios(string $userId): array {
		$api = $this->apiService();
		if ($api === null || $this->status(userId: $userId)['connected'] === false) {
			return [];
		}

		try {
			$answer = $api->request($userId, 'projects', ['pageSize' => 200], 'GET');
		} catch (Throwable $error) {
			$this->logger->warning('Planninq: OpenProject portfolios could not be read', ['exception' => $error]);
			return [];
		}

		return $this->workspaces(answer: (array)$answer);
	}//end portfolios()

	/**
	 * Link a planninq portfolio to one of the portfolios the admin sees in OpenProject. The name comes from
	 * OpenProject's own list, never from the request.
	 *
	 * @param string                             $portfolioId The planninq portfolio.
	 * @param array{projectId: int, userId: string} $pick        The OpenProject portfolio or programme, and the admin who picks it.
	 *
	 * @return array<string,mixed>|null The stored link, or null when the admin does not see that portfolio or the save failed.
	 *
	 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
	 */
	public function link(string $portfolioId, array $pick): ?array {
		['projectId' => $projectId, 'userId' => $userId] = $pick;
		foreach ($this->portfolios(userId: $userId) as $portfolio) {
			if ($portfolio['projectId'] === $projectId) {
				$portfolio['href'] = $this->projectHref(projectId: $projectId);

				return $this->store(portfolioId: $portfolioId, link: self::linkFor(portfolio: $portfolio, userId: $userId));
			}
		}

		return null;
	}//end link()

	/**
	 * The link to store for an OpenProject portfolio the admin picked.
	 *
	 * @param array{projectId: int, name: string, href: string} $portfolio The OpenProject portfolio, from OpenProject's own list, with its address.
	 * @param string                                           $userId    The admin.
	 *
	 * @return array<string,mixed>
	 */
	private static function linkFor(array $portfolio, string $userId): array {
		return [
			'projectId' => $portfolio['projectId'],
			'name'      => $portfolio['name'],
			'href'      => $portfolio['href'],
			'linkedBy'  => $userId,
			'syncedAt'  => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'state'     => 'linked',
		];
	}//end linkFor()

	/**
	 * The address of an OpenProject portfolio, on the instance integration_openproject is configured with.
	 *
	 * @param int $projectId The OpenProject portfolio or programme.
	 *
	 * @return string The address, or an empty string when no instance address is configured.
	 */
	private function projectHref(int $projectId): string {
		$base = '';
		if ($this->appConfig !== null) {
			$base = $this->appConfig->getValueString(self::INTEGRATION_APP, 'openproject_instance_url', '');
		}

		if ($base === '') {
			return '';
		}

		return rtrim($base, '/').'/projects/'.$projectId;
	}//end projectHref()

	/**
	 * Remove the link of a planninq portfolio.
	 *
	 * @param string $portfolioId The planninq portfolio.
	 *
	 * @return bool Whether the portfolio now has no link.
	 *
	 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
	 */
	public function unlink(string $portfolioId): bool {
		return $this->store(portfolioId: $portfolioId, link: []) !== null;
	}//end unlink()

	/**
	 * Write the link into the portfolio as the system, so the guard that keeps a person's save off it lets it pass.
	 *
	 * @param string              $portfolioId The planninq portfolio.
	 * @param array<string,mixed> $link        The link, or an empty array to remove it.
	 *
	 * @return array<string,mixed>|null The link now stored, or null when the portfolio is not found or the save failed.
	 */
	private function store(string $portfolioId, array $link): ?array {
		if ($this->systemScope->available() === false) {
			return null;
		}

		try {
			return $this->storeInRow(portfolioId: $portfolioId, link: $link);
		} catch (Throwable $error) {
			$this->logger->warning('Planninq: could not store the OpenProject link', ['portfolio' => $portfolioId, 'exception' => $error]);
			return null;
		}
	}//end store()

	/**
	 * Read the portfolio and save it with the link.
	 *
	 * @param string              $portfolioId The planninq portfolio.
	 * @param array<string,mixed> $link        The link, or an empty array to remove it.
	 *
	 * @return array<string,mixed>|null The link now stored, or null when the portfolio is not found.
	 */
	private function storeInRow(string $portfolioId, array $link): ?array {
		$row = (new SystemObjectReader(container: $this->container, logger: $this->logger))->row(schema: 'projectPortfolio', id: $portfolioId);
		if ($row === null) {
			return null;
		}

		$this->save(uuid: $row['id'], data: self::withLink(data: $row['data'], link: $link));

		return $link;
	}//end storeInRow()

	/**
	 * The portfolio data to save: the read metadata dropped and the link set, or cleared for an empty link.
	 *
	 * @param array<string,mixed> $data The portfolio data as read.
	 * @param array<string,mixed> $link The link, or an empty array to remove it.
	 *
	 * @return array<string,mixed>
	 */
	private static function withLink(array $data, array $link): array {
		unset($data['@self'], $data['id']);
		$data['openproject'] = null;
		if ($link !== []) {
			$data['openproject'] = $link;
		}

		return $data;
	}//end withLink()

	/**
	 * Save the portfolio under OpenRegister's system scope, without events.
	 *
	 * @param string              $uuid The portfolio uuid.
	 * @param array<string,mixed> $data The whole portfolio data.
	 *
	 * @return void
	 */
	private function save(string $uuid, array $data): void {
		if ($this->appManager === null || $this->appManager->isInstalled('openregister') === false) {
			throw new RuntimeException('OpenRegister is not installed.');
		}

		$objects = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: 'planninq', schema: 'projectPortfolio'),
			uuid: $uuid,
			policy: new SavePolicy(silent: true)
		);
		$this->systemScope->run(
			static fn () => $objects->saveObject(object: $data, options: $options, _rbac: false, _multitenancy: false)
		);
	}//end save()

	/**
	 * Keep the portfolio and programme workspaces of a core API answer.
	 *
	 * @param array<string,mixed> $answer The HAL answer of `projects`.
	 *
	 * @return array<int,array{projectId:int,name:string,type:string}>
	 */
	private function workspaces(array $answer): array {
		$found = [];
		foreach ((array)($answer['_embedded']['elements'] ?? []) as $element) {
			$type = (string)($element['workspaceType'] ?? '');
			if (in_array($type, self::WORKSPACE_TYPES, true) === false || isset($element['id']) === false) {
				continue;
			}

			$found[] = ['projectId' => (int)$element['id'], 'name' => (string)($element['name'] ?? ''), 'type' => $type];
		}

		return $found;
	}//end workspaces()

	/**
	 * The integration's API service, or null when the app is absent.
	 *
	 * @return object|null
	 */
	private function apiService(): ?object {
		if ($this->container->has(self::API_SERVICE) === false) {
			return null;
		}

		try {
			return $this->container->get(self::API_SERVICE);
		} catch (Throwable $error) {
			$this->logger->warning('Planninq: integration_openproject could not be resolved', ['exception' => $error]);
			return null;
		}
	}//end apiService()
}//end class
