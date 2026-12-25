<?php

/**
 * The manifest declares the app's true EUPL-1.2 licence on a Nextcloud that accepts it.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/app-metadata/spec.md
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * info.xml, composer.json, publiccode.yml and LICENSE agree on EUPL-1.2.
 */
class InfoXmlLicenceTest extends TestCase {

	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The licence matches the shipped files, on a Nextcloud that accepts it, and no AGPL self-licence remains.
	 *
	 * @return void
	 */
	public function testTheManifestLicenceMatchesTheShippedFilesAndTheNextcloudRange(): void {
		$info = new SimpleXMLElement((string) file_get_contents(self::ROOT . '/appinfo/info.xml'));
		$this->assertSame('EUPL-1.2', (string) $info->licence);

		$composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true);
		$this->assertSame('EUPL-1.2', $composer['license']);

		$this->assertMatchesRegularExpression('/^\s*license:\s*EUPL-1\.2\s*$/m', (string) file_get_contents(self::ROOT . '/publiccode.yml'));
		$this->assertStringStartsWith('EUROPEAN UNION PUBLIC LICENCE v. 1.2', (string) file_get_contents(self::ROOT . '/LICENSE'));

		// The store's info.xsd accepts the EUPL value from Nextcloud 31 onward.
		$nextcloud = $info->dependencies->nextcloud;
		$this->assertGreaterThanOrEqual(31, (int) $nextcloud['min-version']);
		$this->assertGreaterThanOrEqual((int) $nextcloud['min-version'], (int) $nextcloud['max-version']);

		$this->assertStringNotContainsStringIgnoringCase('agpl', (string) file_get_contents(self::ROOT . '/appinfo/info.xml'));
	}//end testTheManifestLicenceMatchesTheShippedFilesAndTheNextcloudRange()
}//end class
