<?php

/**
 * Unit tests for the first-time-setup status document.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Controller
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Controller;

use OCA\Planninq\Controller\SetupStatusReport;
use OCA\Planninq\Service\DemoDataService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the document GET /api/setup/status answers.
 */
#[CoversClass(\OCA\Planninq\Controller\SetupStatusReport::class)]
class SetupStatusReportTest extends TestCase {

	/**
	 * Build the report over stored app-config values.
	 *
	 * @param string $decided The stored demo_data_decided value.
	 * @param string $dataset The stored demo_dataset value.
	 *
	 * @return SetupStatusReport The report.
	 */
	private function report(string $decided, string $dataset): SetupStatusReport {
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default='') => match ($key) {
				SetupStatusReport::DEMO_DECIDED_KEY => $decided,
				SetupStatusReport::DATASET_KEY => $dataset,
				default => $default,
			}
		);

		$demo = $this->createMock(type: DemoDataService::class);
		$demo->method('listChoices')->willReturn([['id' => 'none'], ['id' => 'sample']]);

		return new SetupStatusReport(appConfig: $config, demoDataService: $demo);
	}//end report()

	/**
	 * Nothing decided yet leaves the demo-data step open and lists the dataset choices.
	 *
	 * @return void
	 */
	public function testUndecidedLeavesDemoDataOpen(): void {
		$payload = $this->report(decided: '', dataset: '')->payload();

		$this->assertSame(expected: SetupStatusReport::SETUP_VERSION, actual: $payload['version']);
		$this->assertTrue(condition: $payload['completed']);
		$this->assertSame(expected: [['id' => 'none'], ['id' => 'sample']], actual: $payload['datasets']);
		$this->assertSame(
			expected: ['welcome' => ['done' => true], 'demo-data' => ['done' => false], 'done' => ['done' => true]],
			actual: $payload['steps']
		);
	}//end testUndecidedLeavesDemoDataOpen()

	/**
	 * A recorded decision closes the demo-data step.
	 *
	 * @return void
	 */
	public function testDecisionClosesDemoDataStep(): void {
		$payload = $this->report(decided: '1', dataset: '')->payload();

		$this->assertTrue(condition: $payload['steps']['demo-data']['done']);
	}//end testDecisionClosesDemoDataStep()

	/**
	 * A picked dataset closes the demo-data step even without a recorded decision.
	 *
	 * @return void
	 */
	public function testPickedDatasetClosesDemoDataStep(): void {
		$payload = $this->report(decided: '', dataset: 'sample')->payload();

		$this->assertTrue(condition: $payload['steps']['demo-data']['done']);
	}//end testPickedDatasetClosesDemoDataStep()
}//end class
