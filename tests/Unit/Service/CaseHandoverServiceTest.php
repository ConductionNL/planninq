<?php

/**
 * What the case handover reports as available and the ways it refuses before it copies anything.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the handover guards, no requirement of its own.
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Planninq\Exception\CaseHandoverException;
use OCA\Planninq\Service\CaseHandoverService;
use OCP\App\IAppManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the availability, listing and refusal paths of CaseHandoverService.
 */
class CaseHandoverServiceTest extends TestCase {

	/**
	 * A service whose object store answers from the given rows, keyed by schema.
	 *
	 * @param array<string, array<string, mixed>|null> $rows       The stored object data per schema, or null for none.
	 * @param array<int, string>                       $installed  The apps the app manager reports installed.
	 *
	 * @return CaseHandoverService
	 */
	private function service(array $rows, array $installed): CaseHandoverService {
		$store = new class ($rows) {

			public function __construct(private array $rows) {
			}

			public function find(string $id, ObjectFindOptions $options): ?object {
				$data = ($this->rows[(string)$options->schema] ?? null);
				if ($data === null) {
					return null;
				}

				return new class ($data) {

					public function __construct(private array $data) {
					}

					public function getObject(): array {
						return $this->data;
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(
			static fn (string $app): bool => in_array($app, $installed, true)
		);

		return new CaseHandoverService(
			$container,
			$apps,
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * Both OpenRegister and the case app must be installed for a handover to be offered.
	 *
	 * @return void
	 */
	public function testItIsAvailableOnlyWithBothApps(): void {
		$this->assertTrue($this->service([], ['openregister', 'dossiq'])->isAvailable());
		$this->assertFalse($this->service([], ['openregister'])->isAvailable());
		$this->assertFalse($this->service([], ['dossiq'])->isAvailable());
	}

	/**
	 * Without OpenRegister there are no handovers, and none are read.
	 *
	 * @return void
	 */
	public function testNoHandoversWithoutOpenRegister(): void {
		$service = $this->service(['project' => ['caseHandovers' => [['case' => 'c-1']]]], []);

		$this->assertSame([], $service->handovers('p-1'));
	}

	/**
	 * The recorded handovers are the project's list, in order, re-indexed.
	 *
	 * @return void
	 */
	public function testHandoversAreTheProjectsRecordedList(): void {
		$list    = [3 => ['case' => 'c-1'], 7 => ['case' => 'c-2']];
		$service = $this->service(['project' => ['caseHandovers' => $list]], ['openregister']);

		$this->assertSame([['case' => 'c-1'], ['case' => 'c-2']], $service->handovers('p-1'));
		$this->assertSame([], $this->service(['project' => ['name' => 'Launch']], ['openregister'])->handovers('p-1'));
		$this->assertSame([], $this->service([], ['openregister'])->handovers('p-1'));
	}

	/**
	 * A handover is refused with its reason, and nothing is copied, when the case app is missing.
	 *
	 * @return void
	 */
	public function testHandOverIsRefusedWithoutTheCaseApp(): void {
		$service = $this->service(['project' => ['caseReference' => 'c-1']], ['openregister']);

		$this->assertRefusal(fn () => $service->handOver('p-1'), CaseHandoverException::NO_CASE_APP);
	}

	/**
	 * A project that cannot be read, or has no case reference, has no case to hand over to.
	 *
	 * @return void
	 */
	public function testHandOverIsRefusedForAProjectWithoutACase(): void {
		$apps = ['openregister', 'dossiq'];

		$unreadable = $this->service([], $apps);
		$this->assertRefusal(fn () => $unreadable->handOver('p-1'), CaseHandoverException::NO_CASE);

		$unlinked = $this->service(['project' => ['caseReference' => '']], $apps);
		$this->assertRefusal(fn () => $unlinked->handOver('p-1'), CaseHandoverException::NO_CASE);
	}

	/**
	 * A reference to a case that cannot be read is refused as not found.
	 *
	 * @return void
	 */
	public function testHandOverIsRefusedWhenTheCaseCannotBeRead(): void {
		$service = $this->service(['project' => ['caseReference' => 'c-9']], ['openregister', 'dossiq']);

		$this->assertRefusal(fn () => $service->handOver('p-1'), CaseHandoverException::CASE_NOT_FOUND);
	}

	/**
	 * Run a handover and assert that it is refused with the given reason.
	 *
	 * @param callable $run    The call that should be refused.
	 * @param string   $reason The expected reason constant.
	 *
	 * @return void
	 */
	private function assertRefusal(callable $run, string $reason): void {
		try {
			$run();
		} catch (CaseHandoverException $refusal) {
			$this->assertSame($reason, $refusal->getReason());
			return;
		}

		$this->fail('The handover was not refused.');
	}
}
