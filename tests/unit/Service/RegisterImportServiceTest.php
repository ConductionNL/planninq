<?php

/**
 * Tests for RegisterImportService's refusals.
 *
 * A register file that is missing, unreadable JSON or declares another app
 * is refused with its reason and logged, before OpenRegister is asked to
 * import anything. The import itself is RegisterImportGoldenTest's.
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
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-2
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
use ReflectionMethod;

/**
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-2
 */
#[CoversClass(\OCA\Planninq\Service\RegisterImportService::class)]
#[UsesClass(\OCA\Planninq\Service\OpenRegisterAppImport::class)]
final class RegisterImportServiceTest extends TestCase {

	/**
	 * Temporary files written by a test.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * Remove the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A missing register file is refused and logged with its path.
	 *
	 * @return void
	 */
	public function testAMissingRegisterFileIsRefused(): void {
		$path   = sys_get_temp_dir() . '/planninq-no-such-register-' . uniqid() . '.json';
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Planninq: planninq_register.json not found at ' . $path);

		self::assertSame(
			expected: ['ok' => false, 'message' => 'Configuration file planninq_register.json not found.'],
			actual: $this->call(service: $this->service(logger: $logger), method: 'readRegisterFile', argument: $path)
		);
	}//end testAMissingRegisterFileIsRefused()

	/**
	 * A register file that is not JSON is refused with the parser's reason.
	 *
	 * @return void
	 */
	public function testARegisterFileThatIsNotJsonIsRefused(): void {
		$path   = $this->file(content: '{"x-openregister": ');
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Planninq: failed to parse planninq_register.json: Syntax error');

		self::assertSame(
			expected: ['ok' => false, 'message' => 'Failed to parse configuration file: Syntax error'],
			actual: $this->call(service: $this->service(logger: $logger), method: 'readRegisterFile', argument: $path)
		);
	}//end testARegisterFileThatIsNotJsonIsRefused()

	/**
	 * A register file that exists but cannot be read is refused.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterFileIsRefused(): void {
		if (function_exists('posix_geteuid') === true && posix_geteuid() === 0) {
			$this->markTestSkipped('root reads a file without read permission');
		}

		$path = $this->file(content: '{}');
		chmod($path, 0000);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Planninq: failed to read planninq_register.json');

		set_error_handler(static fn (): bool => true);
		try {
			$result = $this->call(service: $this->service(logger: $logger), method: 'readRegisterFile', argument: $path);
		} finally {
			restore_error_handler();
			chmod($path, 0644);
		}

		self::assertSame(expected: ['ok' => false, 'message' => 'Failed to read configuration file.'], actual: $result);
	}//end testAnUnreadableRegisterFileIsRefused()

	/**
	 * A readable register file answers its decoded content.
	 *
	 * @return void
	 */
	public function testAReadableRegisterFileAnswersItsContent(): void {
		$path   = $this->file(content: '{"x-openregister": {"app": "planninq"}, "info": {"version": "3.1.0"}}');
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		self::assertSame(
			expected: ['ok' => true, 'data' => ['x-openregister' => ['app' => 'planninq'], 'info' => ['version' => '3.1.0']]],
			actual: $this->call(service: $this->service(logger: $logger), method: 'readRegisterFile', argument: $path)
		);
	}//end testAReadableRegisterFileAnswersItsContent()

	/**
	 * A register that declares another app, or none, is refused with both names.
	 *
	 * @return void
	 */
	public function testARegisterOfAnotherAppIsRefused(): void {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->exactly(count: 2))
			->method('error')
			->with(
				'Planninq: register JSON x-openregister.app mismatch',
				$this->callback(
					callback: static fn (array $context): bool => in_array(
						needle: $context,
						haystack: [
							['expected' => 'planninq', 'got' => 'dossiq'],
							['expected' => 'planninq', 'got' => ''],
						],
						strict: true
					)
				)
			);
		$service = $this->service(logger: $logger);

		self::assertSame(
			expected: ['ok' => false, 'message' => 'Register JSON is for app "dossiq", expected "planninq".'],
			actual: $this->call(service: $service, method: 'forThisApp', argument: ['x-openregister' => ['app' => 'dossiq']])
		);
		self::assertSame(
			expected: ['ok' => false, 'message' => 'Register JSON is for app "", expected "planninq".'],
			actual: $this->call(service: $service, method: 'forThisApp', argument: ['info' => []])
		);
	}//end testARegisterOfAnotherAppIsRefused()

	/**
	 * The shipped register file is read and declares planninq.
	 *
	 * @return void
	 */
	public function testTheShippedRegisterIsPlanninqs(): void {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$definition = $this->call(service: $this->service(logger: $logger), method: 'readRegisterDefinition');

		self::assertTrue(condition: $definition['ok']);
		self::assertSame(expected: 'planninq', actual: $definition['data']['x-openregister']['app']);
	}//end testTheShippedRegisterIsPlanninqs()

	/**
	 * Call one private method of the service.
	 *
	 * @param RegisterImportService $service  The service.
	 * @param string                $method   The method name.
	 * @param mixed                 $argument The single argument, if any.
	 *
	 * @return array<string,mixed>
	 */
	private function call(RegisterImportService $service, string $method, mixed $argument = null): array {
		$reflection = new ReflectionMethod(objectOrMethod: $service, method: $method);
		if ($reflection->getNumberOfParameters() === 0) {
			return $reflection->invoke($service);
		}

		return $reflection->invoke($service, $argument);
	}//end call()

	/**
	 * The service over a logger.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return RegisterImportService
	 */
	private function service(LoggerInterface $logger): RegisterImportService {
		return new RegisterImportService(
			settingsService: $this->createMock(type: SettingsService::class),
			container: $this->createMock(type: ContainerInterface::class),
			logger: $logger
		);
	}//end service()

	/**
	 * A temporary file with the given content.
	 *
	 * @param string $content The file content.
	 *
	 * @return string The path.
	 */
	private function file(string $content): string {
		$path = (string)tempnam(sys_get_temp_dir(), 'planninq-register-');
		file_put_contents($path, $content);
		$this->files[] = $path;
		return $path;
	}//end file()
}//end class
