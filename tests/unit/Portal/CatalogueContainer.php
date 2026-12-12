<?php

/**
 * A container that hands out planninq's translator for one language, read from
 * the app's own l10n/<language>.json, as Nextcloud would.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Portal;

use OCP\IL10N;
use OCP\L10N\IFactory;
use Psr\Container\ContainerInterface;

/**
 * For a TestCase: builds the container mock.
 */
trait CatalogueContainer {
	/**
	 * A container whose IFactory answers planninq's catalogue in `$language`.
	 *
	 * @param string $language The catalogue to read, e.g. `nl` or `en`.
	 *
	 * @return ContainerInterface The container.
	 */
	private function catalogueContainer(string $language): ContainerInterface {
		$path  = __DIR__ . '/../../../l10n/' . $language . '.json';
		$words = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['translations'];

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text): string => (is_string($words[$text] ?? null) === true ? $words[$text] : $text)
		);

		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturnCallback(
			static fn (string $app): IL10N => ($app === 'planninq' ? $l10n : throw new \RuntimeException('not planninq'))
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === IFactory::class ? $factory : throw new \RuntimeException('not served: ' . $id))
		);

		return $container;
	}//end catalogueContainer()
}//end class
