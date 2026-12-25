<?php

/**
 * Planninq hands its register file version to OpenRegister's importer.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\RegisterImportService;
use OCA\Planninq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The version-skip decision is OpenRegister's (`importFromApp` compares the
 * version it is given with the stored one unless forced). Planninq's part is
 * to pass the register file's own `info.version`, unforced on a normal load,
 * forced on an explicit reload, and to answer the version that was applied.
 */
#[CoversClass(\OCA\Planninq\Service\RegisterImportService::class)]
#[UsesClass(\OCA\Planninq\Service\OpenRegisterAppImport::class)]
final class RegisterImportVersionTest extends TestCase {

	/**
	 * The calls the fake importer received.
	 *
	 * @var list<array{appId:string,version:string,force:bool,app:mixed}>
	 */
	private array $calls = [];

	/**
	 * A normal load passes the file's version without force, so an unchanged version is skipped by the importer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-import-skipped-when-version-unchanged
	 */
	public function testALoadPassesTheFileVersionUnforced(): void {
		$result = $this->service()->load();

		self::assertCount(expectedCount: 1, haystack: $this->calls);
		self::assertSame(
			expected: ['appId' => 'planninq', 'version' => $this->fileVersion(), 'force' => false, 'app' => 'planninq'],
			actual: $this->calls[0]
		);
		self::assertTrue(condition: $result['success']);
		self::assertSame(expected: $this->fileVersion(), actual: $result['version']);
	}//end testALoadPassesTheFileVersionUnforced()

	/**
	 * A bumped file version reaches the importer as the new version, and the result reports it as applied.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-schemas/spec.md#scenario-import-triggered-when-version-bumped
	 */
	public function testABumpedFileVersionIsHandedOnAndReported(): void {
		self::assertMatchesRegularExpression(pattern: '/^\d+\.\d+\.\d+$/', string: $this->fileVersion());

		$this->service()->load();
		$reload = $this->service()->reload();

		self::assertSame(expected: $this->fileVersion(), actual: $this->calls[0]['version']);
		self::assertSame(expected: [false, true], actual: array_column($this->calls, 'force'));
		self::assertSame(expected: $this->fileVersion(), actual: $reload['version']);
	}//end testABumpedFileVersionIsHandedOnAndReported()

	/**
	 * The version declared by the shipped register file.
	 *
	 * @return string
	 */
	private function fileVersion(): string {
		$json = (string)file_get_contents(__DIR__.'/../../../lib/Settings/planninq_register.json');
		return json_decode($json, true, 512, JSON_THROW_ON_ERROR)['info']['version'];
	}//end fileVersion()

	/**
	 * The service with OpenRegister available and a recording importer that applies what it is given.
	 *
	 * @return RegisterImportService
	 */
	private function service(): RegisterImportService {
		$settings = $this->createMock(type: SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$test     = $this;
		$importer = new class ($test) {
			/**
			 * Constructor.
			 *
			 * @param RegisterImportVersionTest $test The test, to record calls.
			 */
			public function __construct(private RegisterImportVersionTest $test) {
			}

			/**
			 * Record the import and answer the applied version.
			 *
			 * @param string              $appId   The app id.
			 * @param array<string,mixed> $data    The register definition.
			 * @param string              $version The version.
			 * @param bool                $force   Whether to force.
			 *
			 * @return array<string,mixed>
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): array {
				$this->test->record(appId: $appId, version: $version, force: $force, app: ($data['x-openregister']['app'] ?? null));
				return ['version' => $version];
			}
		};

		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => ($id === 'OCA\OpenRegister\Service\ConfigurationService') ? $importer : throw new \RuntimeException('no '.$id)
		);

		return new RegisterImportService(
			settingsService: $settings,
			container: $container,
			logger: $this->createMock(type: LoggerInterface::class)
		);
	}//end service()

	/**
	 * Record one importer call.
	 *
	 * @param string $appId   The app id.
	 * @param string $version The version.
	 * @param bool   $force   Whether forced.
	 * @param mixed  $app     The app the definition declares.
	 *
	 * @return void
	 */
	public function record(string $appId, string $version, bool $force, mixed $app): void {
		$this->calls[] = ['appId' => $appId, 'version' => $version, 'force' => $force, 'app' => $app];
	}//end record()
}//end class
