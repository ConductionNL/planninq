<?php

/**
 * Golden test for the portal manifest: what getAudiences(), getAudience()
 * and getContribution() return for a set of subjects, compared with a
 * recorded fixture. Set PLANNINQ_GOLDEN_RECORD=1 to rewrite the fixture.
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
 * @spec openspec/changes/portal-contribution/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Portal;

use OCA\Planninq\Portal\PortalContributionProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/CatalogueContainer.php';

#[CoversClass(\OCA\Planninq\Portal\PortalContributionProvider::class)]
#[UsesClass(\OCA\Planninq\Portal\PortalManifestWords::class)]
final class PortalContributionGoldenTest extends TestCase {
	use CatalogueContainer;

	private const FIXTURE = __DIR__ . '/../../fixtures/portalContribution.golden.json';

	/**
	 * The audiences and the manifest per subject match the recording.
	 *
	 * Recorded as a Dutch portal reads it: planninq's own nl catalogue
	 * translates the words, so a word without a Dutch entry shows up here in
	 * English.
	 *
	 * @return void
	 */
	public function testManifestMatchesTheRecording(): void {
		$provider = new PortalContributionProvider(container: $this->catalogueContainer(language: 'nl'));
		$subjects = [
			'external employee' => ['audience' => 'external-employee', 'subjectRef' => '00000000-0000-0000-0000-000000000001'],
			'external employee, high' => ['audience' => 'external-employee', 'trustLevel' => 'high'],
			'client' => ['audience' => 'client', 'subjectRef' => '00000000-0000-0000-0000-000000000002'],
			'customer' => ['audience' => 'customer'],
			'citizen' => ['audience' => 'citizen'],
			'no audience' => [],
			'audience in other case' => ['audience' => 'External-Employee'],
		];

		$actual = ['audiences' => $provider->getAudiences(), 'audience' => $provider->getAudience()];
		foreach ($subjects as $name => $subject) {
			$actual['contribution'][$name] = $provider->getContribution($subject);
		}

		$json = json_encode($actual, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . "\n";
		if (getenv('PLANNINQ_GOLDEN_RECORD') === '1') {
			file_put_contents(self::FIXTURE, $json);
		}

		self::assertSame(expected: file_get_contents(self::FIXTURE), actual: $json);
	}//end testManifestMatchesTheRecording()
}//end class
