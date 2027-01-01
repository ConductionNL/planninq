<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\ProjectReferenceLookup;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A row as OpenRegister hands it back: an entity with a uuid that serialises to its data.
 */
class FakeLookupEntity implements \JsonSerializable {

	/**
	 * Constructor.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $data The data, without an id.
	 */
	public function __construct(private string $uuid, private array $data) {
	}

	/**
	 * The uuid.
	 *
	 * @return string
	 */
	public function getUuid(): string {
		return $this->uuid;
	}

	/**
	 * The data.
	 *
	 * @return array<string, mixed>
	 */
	public function jsonSerialize(): array {
		return $this->data;
	}
}

/**
 * An object service that answers with entities, or fails.
 */
class FakeEntityLookupObjectService {

	/**
	 * Constructor.
	 *
	 * @param array<string, array<int, FakeLookupEntity>> $rows    Entities by schema.
	 * @param array<string, FakeLookupEntity>             $clients Clients by uuid.
	 * @param bool                                        $fail    Whether every search throws.
	 */
	public function __construct(private array $rows, private array $clients, private bool $fail=false) {
	}

	/**
	 * Search one schema; filters ignored except the project reference.
	 *
	 * @param object               $target        The register and schema.
	 * @param array<string, mixed> $filters       The filters.
	 * @param bool                 $_rbac         Ignored.
	 * @param bool                 $_multitenancy Ignored.
	 *
	 * @return array<int, FakeLookupEntity>
	 */
	public function searchObjectsBySlug(object $target, array $filters=[], bool $_rbac=true, bool $_multitenancy=true): array {
		if ($this->fail === true) {
			throw new RuntimeException('database gone');
		}

		return ($this->rows[$target->schema] ?? []);
	}

	/**
	 * Find one client.
	 *
	 * @param string $id            The uuid.
	 * @param object $options       Ignored.
	 * @param bool   $_rbac         Ignored.
	 * @param bool   $_multitenancy Ignored.
	 *
	 * @return FakeLookupEntity|null
	 */
	public function find(string $id, object $options, bool $_rbac=true, bool $_multitenancy=true): ?FakeLookupEntity {
		return ($this->clients[$id] ?? null);
	}
}

/**
 * The edges of the reference lookup: failures, finished projects, later days and entity rows.
 *
 *
 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
 */
#[CoversClass(\OCA\Planninq\Service\ProjectReferenceLookup::class)]
final class ProjectReferenceLookupEdgesTest extends TestCase {

	/**
	 * A lookup over entity rows.
	 *
	 * @param array<int, FakeLookupEntity> $phases  The phases.
	 * @param array<int, FakeLookupEntity> $tasks   The tasks.
	 * @param array<string, string>        $clients Client address by uuid.
	 * @param bool                         $fail    Whether reads throw.
	 * @param LoggerInterface|null         $logger  The logger.
	 *
	 * @return ProjectReferenceLookup
	 */
	private function lookup(array $phases, array $tasks, array $clients=['c1' => '2999DA'], bool $fail=false, ?LoggerInterface $logger=null): ProjectReferenceLookup {
		$clientRows = [];
		foreach ($clients as $uuid => $postcode) {
			$clientRows[$uuid] = new FakeLookupEntity(uuid: $uuid, data: ['address' => ['postalCode' => $postcode]]);
		}

		$objects = new FakeEntityLookupObjectService(
			rows: [
				'project'      => [new FakeLookupEntity(uuid: 'p-uuid', data: ['title' => 'Dakkapel', 'clientReference' => 'ZI-1', 'client' => 'c1'])],
				'projectPhase' => $phases,
				'task'         => $tasks,
			],
			clients: $clientRows,
			fail: $fail
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['sanne', 'sanne'], ['joost', 'Joost de Wit']]);

		return new ProjectReferenceLookup($container, $users, ($logger ?? $this->createMock(LoggerInterface::class)));
	}

	/**
	 * Every phase done reads "finished", a cancelled phase is left out of the steps,
	 * a later day is written out, and a display name that is only the uid names no engineer.
	 *
	 * @return void
	 */
	public function testAFinishedProjectWithALaterAppointment(): void {
		$answer = $this->lookup(
			phases: [
				new FakeLookupEntity(uuid: 'f2', data: ['title' => 'Plaatsen', 'status' => 'completed', 'order' => 2]),
				new FakeLookupEntity(uuid: 'f1', data: ['title' => 'Inmeten', 'status' => 'completed', 'order' => 1]),
				new FakeLookupEntity(uuid: 'f3', data: ['title' => 'Schilderen', 'status' => 'cancelled', 'order' => 3]),
			],
			tasks: [new FakeLookupEntity(uuid: 't1', data: ['title' => 'Nazorg', 'status' => 'open', 'startDate' => '2026-12-05T09:00:00', 'assignedTo' => 'sanne'])]
		)->answer(query: ['reference' => 'ZI-1', 'postcode' => '2999DA', 'locale' => 'nl'], today: '2026-12-01');

		$this->assertSame('Dakkapel', $answer['title']);
		$this->assertSame(
			[
				['label' => 'Klusnummer', 'value' => 'ZI-1'],
				['label' => 'Stand', 'value' => 'Afgerond'],
				['label' => 'Volgende afspraak', 'value' => 'Zaterdag 5 december: Nazorg'],
			],
			$answer['facts']
		);
		$this->assertSame("- Inmeten: klaar\n- Plaatsen: klaar", $answer['sections'][0]['markdown']);
	}

	/**
	 * English writes the later day in English.
	 *
	 * @return void
	 */
	public function testALaterDayInEnglish(): void {
		$answer = $this->lookup(
			phases: [new FakeLookupEntity(uuid: 'f1', data: ['title' => 'Survey', 'status' => 'open', 'order' => 1])],
			tasks: [new FakeLookupEntity(uuid: 't1', data: ['title' => 'Survey visit', 'status' => 'in_progress', 'startDate' => '2026-12-07', 'assignedTo' => 'joost'])]
		)->answer(query: ['reference' => 'ZI-1', 'postcode' => '2999DA', 'locale' => 'en'], today: '2026-12-01');
		$facts  = array_column($answer['facts'], 'value', 'label');

		$this->assertSame('Survey', $facts['Where it stands']);
		$this->assertSame('Monday 7 December: Survey visit', $facts['Next appointment']);
		$this->assertSame('Joost', $facts['Engineer']);
		$this->assertSame('- Survey: planned', $answer['sections'][0]['markdown']);
	}

	/**
	 * Without phases there is no stage and no steps section; an unassigned task names no engineer.
	 *
	 * @return void
	 */
	public function testNoPhasesNoStageNoSteps(): void {
		$answer = $this->lookup(
			phases: [],
			tasks: [new FakeLookupEntity(uuid: 't1', data: ['title' => 'Offerte', 'status' => 'open', 'startDate' => '2099-01-01'])]
		)->answer(query: ['reference' => 'ZI-1', 'postcode' => '2999DA', 'locale' => 'nl']);

		$this->assertSame(['Klusnummer', 'Volgende afspraak'], array_column($answer['facts'], 'label'));
		$this->assertStringEndsWith(': Offerte', $answer['facts'][1]['value']);
		$this->assertSame([], $answer['sections']);
	}

	/**
	 * A client that cannot be found answers nothing.
	 *
	 * @return void
	 */
	public function testAMissingClientIsNull(): void {
		$this->assertNull($this->lookup(phases: [], tasks: [], clients: [])->answer(query: ['reference' => 'ZI-1', 'postcode' => '2999DA', 'locale' => 'nl']));
	}

	/**
	 * A read that fails answers nothing and is logged.
	 *
	 * @return void
	 */
	public function testAFailedReadIsNullAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Planninq: a reference lookup could not read',
			['exception' => 'database gone']
		);

		$this->assertNull($this->lookup(phases: [], tasks: [], fail: true, logger: $logger)->answer(query: ['reference' => 'ZI-1', 'postcode' => '2999DA', 'locale' => 'nl']));
	}
}
