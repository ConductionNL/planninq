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

use OCP\IConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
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
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IConfig $config,
		private readonly LoggerInterface $logger,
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
