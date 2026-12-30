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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An object service holding one client and one project with its phases and tasks.
 */
class FakeLookupObjectService {

	/**
	 * Every search, as "register/schema".
	 *
	 * @var string[]
	 */
	public array $searched = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows    Rows by "register/schema".
	 * @param array<string, array<string, mixed>>             $clients Clients by uuid.
	 */
	public function __construct(private array $rows, private array $clients) {
	}

	/**
	 * Search one schema; filters match by equality.
	 *
	 * @param object               $target        The register and schema.
	 * @param array<string, mixed> $filters       The filters.
	 * @param bool                 $_rbac         Ignored.
	 * @param bool                 $_multitenancy Ignored.
	 *
	 * @return array<string, mixed>
	 */
	public function searchObjectsBySlug(object $target, array $filters=[], bool $_rbac=true, bool $_multitenancy=true): array {
		$key              = $target->register.'/'.$target->schema;
		$this->searched[] = $key;
		$found            = array_values(
			array_filter(
				($this->rows[$key] ?? []),
				static function (array $row) use ($filters): bool {
					foreach ($filters as $field => $value) {
						if (($row[$field] ?? null) !== $value) {
							return false;
						}
					}

					return true;
				}
			)
		);

		return ['results' => $found];
	}

	/**
	 * Find one client.
	 *
	 * @param string $id            The uuid.
	 * @param object $options       The register and schema.
	 * @param bool   $_rbac         Ignored.
	 * @param bool   $_multitenancy Ignored.
	 *
	 * @return object|null
	 */
	public function find(string $id, object $options, bool $_rbac=true, bool $_multitenancy=true): ?object {
		if ($options->register !== 'pipelinq' || isset($this->clients[$id]) === false) {
			return null;
		}

		$data = $this->clients[$id];
		return new class($data) {
			/**
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}
		};
	}
}

/**
 * A client follows their project by reference and postcode.
 *
 * @spec openspec/changes/a-client-follows-their-project-by-reference-and-postcode/tasks.md#task-2
 */
final class ProjectReferenceLookupTest extends TestCase {

	/**
	 * The object service of the last lookup.
	 *
	 * @var FakeLookupObjectService
	 */
	private FakeLookupObjectService $objects;

	/**
	 * The lookup over Wilma's heat pump at Dijkweg 14, 2999 DA.
	 *
	 * @param string $address The client's address.
	 *
	 * @return ProjectReferenceLookup
	 */
	private function lookup(string $address='Dijkweg 14, 2999DA Zuiddrecht'): ProjectReferenceLookup {
		$this->objects = new FakeLookupObjectService(
			rows: [
				'planninq/project'      => [
					['id' => 'p1', 'title' => 'Warmtepomp Dijkweg 14', 'clientReference' => 'ZI-2026-0917', 'client' => 'c1', 'budgetAmount' => 16400],
					['id' => 'p2', 'title' => 'Zonder klant', 'clientReference' => 'ZI-2026-0001'],
				],
				'planninq/projectPhase' => [
					['id' => 'f2', 'project' => 'p1', 'title' => 'Montage', 'status' => 'completed', 'order' => 2],
					['id' => 'f1', 'project' => 'p1', 'title' => 'Adviesgesprek', 'status' => 'completed', 'order' => 1],
					['id' => 'f3', 'project' => 'p1', 'title' => 'Inbedrijfstelling en uitleg', 'status' => 'in_progress', 'order' => 3],
					['id' => 'f4', 'project' => 'p1', 'title' => 'Oplevering', 'status' => 'open', 'order' => 4],
				],
				'planninq/task'         => [
					['id' => 't1', 'project' => 'p1', 'title' => 'Dag 2', 'status' => 'done', 'startDate' => '2026-12-02', 'assignedTo' => 'kees'],
					['id' => 't3', 'project' => 'p1', 'title' => 'Opleverrapport', 'status' => 'open', 'startDate' => '2026-12-04', 'assignedTo' => 'kees'],
					['id' => 't2', 'project' => 'p1', 'title' => 'Inbedrijfstelling om 14.00 uur', 'status' => 'open', 'startDate' => '2026-12-03', 'assignedTo' => 'kees'],
					['id' => 't0', 'project' => 'p1', 'title' => 'Vergeten', 'status' => 'open', 'startDate' => '2026-11-20', 'assignedTo' => 'bram'],
				],
			],
			clients: ['c1' => ['name' => 'Wilma Brands', 'address' => $address]]
		);
		$container     = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['kees', 'Kees Rozendaal'], ['bram', 'Bram Oosterhof']]);

		return new ProjectReferenceLookup($container, $users, $this->createMock(LoggerInterface::class));
	}

	/**
	 * The right number and postcode show where it stands, the next appointment, the first name and the steps.
	 *
	 * @return void
	 */
	public function testTheRightPairShowsTheProject(): void {
		$answer = $this->lookup()->answer(query: ['reference' => 'ZI-2026-0917', 'postcode' => '2999DA', 'locale' => 'nl'], today: '2026-12-03');

		$this->assertSame('Warmtepomp Dijkweg 14', $answer['title']);
		$this->assertSame(
			[
				['label' => 'Klusnummer', 'value' => 'ZI-2026-0917'],
				['label' => 'Stand', 'value' => 'Inbedrijfstelling en uitleg'],
				['label' => 'Volgende afspraak', 'value' => 'Vandaag: Inbedrijfstelling om 14.00 uur'],
				['label' => 'Monteur', 'value' => 'Kees'],
			],
			$answer['facts']
		);
		$this->assertSame('Stappen', $answer['sections'][0]['heading']);
		$this->assertSame(
			"- Adviesgesprek: klaar\n- Montage: klaar\n- Inbedrijfstelling en uitleg: nu bezig\n- Oplevering: gepland",
			$answer['sections'][0]['markdown']
		);
		$this->assertStringNotContainsString('16400', json_encode($answer));
		$this->assertStringNotContainsString('Rozendaal', json_encode($answer));
	}

	/**
	 * English words, and tomorrow reads as tomorrow.
	 *
	 * @return void
	 */
	public function testEnglishAndTomorrow(): void {
		$answer = $this->lookup()->answer(query: ['reference' => 'ZI-2026-0917', 'postcode' => '2999DA', 'locale' => 'en'], today: '2026-12-02');
		$facts  = array_column($answer['facts'], 'value', 'label');

		$this->assertSame('Tomorrow: Inbedrijfstelling om 14.00 uur', $facts['Next appointment']);
		$this->assertSame('Kees', $facts['Engineer']);
	}

	/**
	 * A wrong postcode, an unknown number and a project without a client all answer nothing.
	 *
	 * @return void
	 */
	public function testEveryMissIsNull(): void {
		$this->assertNull($this->lookup()->answer(query: ['reference' => 'ZI-2026-0917', 'postcode' => '2999DB', 'locale' => 'nl']));
		$this->assertNull($this->lookup()->answer(query: ['reference' => 'ZI-2026-9999', 'postcode' => '2999DA', 'locale' => 'nl']));
		$this->assertNull($this->lookup()->answer(query: ['reference' => 'ZI-2026-0001', 'postcode' => '2999DA', 'locale' => 'nl']));
		$this->assertNull($this->lookup(address: 'Dijkweg 14, Zuiddrecht')->answer(query: ['reference' => 'ZI-2026-0917', 'postcode' => '2999DA', 'locale' => 'nl']));
		$this->assertNull($this->lookup()->answer(query: ['reference' => 'ZI-2026-0917', 'postcode' => '2999 DA', 'locale' => 'nl']));
	}

	/**
	 * A wrong postcode reads no phases or tasks.
	 *
	 * @return void
	 */
	public function testAMissReadsNothingMore(): void {
		$this->lookup()->answer(query: ['reference' => 'ZI-2026-0917', 'postcode' => '2999DB', 'locale' => 'nl']);
		$this->assertSame(['planninq/project'], $this->objects->searched);
	}

	/**
	 * The postcode in an address line or object.
	 *
	 * @return void
	 */
	public function testPostcodeIn(): void {
		$this->assertSame('2999DA', ProjectReferenceLookup::postcodeIn(address: 'Dijkweg 14, 2999 da Zuiddrecht'));
		$this->assertSame('3311AA', ProjectReferenceLookup::postcodeIn(address: ['postcode' => '3311 AA']));
		$this->assertSame('', ProjectReferenceLookup::postcodeIn(address: 'Dijkweg 14'));
		$this->assertSame('', ProjectReferenceLookup::postcodeIn(address: null));
	}

	/**
	 * Nothing planned any more reads as such.
	 *
	 * @return void
	 */
	public function testNothingPlanned(): void {
		$answer = $this->lookup()->answer(query: ['reference' => 'ZI-2026-0917', 'postcode' => '2999DA', 'locale' => 'nl'], today: '2026-12-10');
		$facts  = array_column($answer['facts'], 'value', 'label');
		$this->assertSame('Er staat geen afspraak meer gepland.', $facts['Volgende afspraak']);
		$this->assertArrayNotHasKey('Monteur', $facts);
	}
}
