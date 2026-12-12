<?php

/**
 * The zuidwaard example set: the field work of a fictitious installer hangs together.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/example-sets/zuidwaard.json.
 */
class ZuidwaardFieldWorkTest extends TestCase {

	/**
	 * The set's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$set = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuidwaard.json'), true);
		$this->assertSame(expected: 'zuidwaard', actual: $set['set']);
		$this->assertSame(expected: ['pipelinq'], actual: $set['after']);

		return array_column($set['objects'], null, 'key');
	}//end objects()

	/**
	 * The customer projects find their pipelinq client by customer number.
	 *
	 * @return void
	 */
	public function testTheCustomerProjectsNameTheirClients(): void {
		$objects = $this->objects();
		foreach (['zw-project-havenkwartier' => 'KL-1001', 'zw-project-vanrijn' => 'KL-1003', 'zw-project-parkzicht' => 'KL-1002'] as $key => $number) {
			$this->assertSame(expected: '{{lookup:client}}', actual: $objects[$key]['data']['client'], message: $key);
			$this->assertSame(
				expected: ['register' => 'pipelinq', 'schema' => 'client', 'where' => ['customerNumber' => $number]],
				actual: $objects[$key]['lookups']['client'],
				message: $key
			);
		}
	}//end testTheCustomerProjectsNameTheirClients()

	/**
	 * Wilma's portal lists her heat pump (being installed, in use from today) and her solar panels;
	 * every installation names its client and has a status the register knows.
	 *
	 * @return void
	 */
	public function testInstallationsBelongToTheirClients(): void {
		$objects  = $this->objects();
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/planninq_register.json'), true);
		$enum     = $register['components']['schemas']['installation']['properties']['status']['enum'];

		$installations = array_filter($objects, static fn (array $object): bool => $object['schema'] === 'installation');
		$this->assertCount(expectedCount: 4, haystack: $installations);
		foreach ($installations as $key => $installation) {
			$this->assertSame(expected: '{{lookup:client}}', actual: $installation['data']['client'], message: $key);
			$this->assertSame(expected: 'pipelinq', actual: $installation['lookups']['client']['register'], message: $key);
			$this->assertContains(needle: $installation['data']['status'], haystack: $enum, message: $key);
		}

		$heatPump = $objects['zw-installation-brands-warmtepomp']['data'];
		$this->assertSame(expected: 'installing', actual: $heatPump['status']);
		$this->assertSame(expected: '{{date:0}}', actual: $heatPump['inServiceFrom']);
		$this->assertSame(expected: '{{object:zw-project-brands.id}}', actual: $heatPump['project']);
		$this->assertSame(expected: 'in_use', actual: $objects['zw-installation-brands-zonnepanelen']['data']['status']);
		$this->assertSame(
			expected: $objects['zw-project-brands']['lookups']['client'],
			actual: $objects['zw-installation-brands-warmtepomp']['lookups']['client'],
			message: 'the heat pump is Wilma\'s, found the way her project is'
		);
	}//end testInstallationsBelongToTheirClients()

	/**
	 * Board zuidwaard/PnJob: fault SRV-7 at Schoolstraat 9 is Hennie van Laar's heat pump showing E14,
	 * no hot water, an hour planned, with the six finishing steps of which the first two are done.
	 *
	 * @return void
	 */
	public function testTheFaultAtSchoolstraatMatchesTheJobSheet(): void {
		$objects = $this->objects();
		$task    = $objects['zw-task-service-vanlaar-storing']['data'];

		$this->assertSame(expected: 'Schoolstraat 9: geen warm water, foutcode E14', actual: $task['title']);
		$this->assertStringContainsString(needle: 'E14', haystack: $task['description']);
		$this->assertSame(expected: 60, actual: $task['estimatedDuration']);
		$this->assertSame(expected: '{{object:zw-installation-vanlaar-warmtepomp.id}}', actual: $task['installation']);
		$this->assertSame(
			expected: [true, true, false, false, false, false],
			actual: array_column(array: $task['checklist'], column_key: 'done')
		);

		$keys = array_keys($objects);
		$this->assertLessThan(
			expected: array_search(needle: 'zw-task-service-vanlaar-storing', haystack: $keys, strict: true),
			actual: array_search(needle: 'zw-installation-vanlaar-warmtepomp', haystack: $keys, strict: true),
			message: 'the installation is written before the task that names it'
		);
		$this->assertSame(
			expected: ['email' => '{{cast:hennie.email}}'],
			actual: $objects['zw-installation-vanlaar-warmtepomp']['lookups']['client']['where']
		);
	}//end testTheFaultAtSchoolstraatMatchesTheJobSheet()

	/**
	 * Wilma's project page lists the money as board zuidwaard/PtProject draws it: the quote,
	 * the deposit, the final invoice, the extra, the ISDE subsidy with its note, and who applies.
	 *
	 * @return void
	 */
	public function testWilmasProjectListsHerMoneyInOrder(): void {
		$objects = $this->objects();
		$lines   = array_values(
			array: array_filter(array: $objects, callback: static fn (array $object): bool => $object['schema'] === 'clientMoneyLine')
		);
		usort(array: $lines, callback: static fn (array $a, array $b): int => $a['data']['order'] <=> $b['data']['order']);

		$this->assertSame(
			expected: [
				'Offerte, geaccepteerd 4 november',
				'Aanbetaling 40%, betaald 7 november',
				'Slotfactuur 60%, na oplevering',
				'Extra: thermostaat slaapkamer',
				'Subsidie ISDE 2026',
				'Wie vraagt aan',
			],
			actual: array_map(callback: static fn (array $line): string => $line['data']['title'], array: $lines)
		);
		foreach ($lines as $line) {
			$this->assertSame(expected: '{{object:zw-project-brands.id}}', actual: $line['data']['project']);
			$this->assertNotEmpty(actual: $line['data']['value']);
		}

		$this->assertSame(expected: 6560, actual: $lines[1]['data']['amount']);
		$this->assertSame(
			expected: 16400,
			actual: $lines[1]['data']['amount'] + $lines[2]['data']['amount'],
			message: 'deposit and final invoice make the quote'
		);
		$this->assertStringContainsString(needle: 'binnen acht weken', haystack: $lines[4]['data']['callout']);
	}//end testWilmasProjectListsHerMoneyInOrder()

	/**
	 * Every task sits in a column of its own project, and its status is the one that column gives.
	 *
	 * @return void
	 */
	public function testEveryTaskSitsInAColumnOfItsProject(): void {
		$objects = $this->objects();
		$columns = array_filter($objects, static fn (array $o): bool => $o['schema'] === 'column');
		$byRef   = [];
		foreach ($columns as $key => $column) {
			$byRef['{{object:'.$key.'.id}}'] = $column['data'];
		}

		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'task') {
				continue;
			}

			$task   = $object['data'];
			$column = $byRef[$task['column']] ?? null;
			$this->assertNotNull(actual: $column, message: $key);
			$this->assertSame(expected: $task['project'], actual: $column['project'], message: $key);
			if ($task['status'] !== 'blocked') {
				$this->assertSame(expected: $column['status'], actual: $task['status'], message: $key);
			}
		}
	}//end testEveryTaskSitsInAColumnOfItsProject()

	/**
	 * Hours are booked only on finished work, by someone who did it.
	 *
	 * @return void
	 */
	public function testHoursAreBookedOnFinishedWork(): void {
		$objects = $this->objects();
		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'plannedTimeEntry') {
				continue;
			}

			$taskKey = substr($object['data']['task'], strlen('{{object:'), -strlen('.id}}'));
			$task    = $objects[$taskKey]['data'];
			$this->assertSame(expected: 'done', actual: $task['status'], message: $key);
			$this->assertSame(expected: $task['project'], actual: $object['data']['project'], message: $key);
			$this->assertContains(
				needle: $object['data']['user'],
				haystack: array_merge([$task['assignedTo']], ($task['sharedWith'] ?? [])),
				message: $key
			);
		}
	}//end testHoursAreBookedOnFinishedWork()

	/**
	 * VvE Parkzicht's solar roof is crew 2's week on the boards LpOwner and LpPlanner: Bram lays 60 panels on
	 * day 1 and day 2 and hands the roof over today at 16.00, after which finance sends the 30% instalment.
	 *
	 * @return void
	 */
	public function testParkzichtsSolarRoofIsHandedOverToday(): void {
		$objects = $this->objects();
		$this->assertSame(expected: 29800, actual: $objects['zw-project-parkzicht']['data']['budgetAmount']);

		$days = [
			'zw-task-parkzicht-dag-1'      => ['done', '{{date:-2}}'],
			'zw-task-parkzicht-dag-2'      => ['done', '{{date:-1}}'],
			'zw-task-parkzicht-oplevering' => ['in_progress', '{{date:0}}'],
		];
		foreach ($days as $key => [$status, $date]) {
			$task = $objects[$key]['data'];
			$this->assertSame(expected: '{{cast:bram.uid}}', actual: $task['assignedTo'], message: $key);
			$this->assertSame(expected: [$status, $date], actual: [$task['status'], $task['startDate']], message: $key);
		}

		$this->assertStringContainsString(needle: '16.00', haystack: $objects['zw-task-parkzicht-oplevering']['data']['title']);
		$this->assertContains(needle: '{{object:zw-project-parkzicht.id}}', haystack: $objects['zw-view-week']['data']['projects']);
	}//end testParkzichtsSolarRoofIsHandedOverToday()

	/**
	 * The planner's start page counts the signed jobs without a date or a technician (board zuidwaard/LpPlanner,
	 * 'Nog in te plannen': six, the KPI 'getekend, nog zonder datum'); they wait in Te plannen of their own project.
	 *
	 * @return void
	 */
	public function testSixSignedJobsWaitWithoutADateOrATechnician(): void {
		$objects    = $this->objects();
		$unassigned = array_filter(
			$objects,
			static fn (array $object): bool => $object['schema'] === 'task'
				&& $object['data']['status'] === 'open'
				&& empty($object['data']['assignedTo']) === true
		);

		$this->assertCount(expectedCount: 6, haystack: $unassigned);
		foreach ($unassigned as $key => $task) {
			$this->assertSame(expected: '{{object:zw-project-getekend.id}}', actual: $task['data']['project'], message: $key);
			$this->assertSame(expected: '{{object:zw-col-getekend-te-plannen.id}}', actual: $task['data']['column'], message: $key);
			$this->assertArrayNotHasKey(key: 'dueDate', array: $task['data'], message: $key);
			$this->assertArrayNotHasKey(key: 'startDate', array: $task['data'], message: $key);
		}

		$this->assertSame(
			expected: 'Lunchroom Bij Saar, zonnedak 24 panelen',
			actual: $objects['zw-task-getekend-bijsaar']['data']['title']
		);
		$this->assertContains(needle: '{{object:zw-project-getekend.id}}', haystack: $objects['zw-view-week']['data']['projects']);
	}//end testSixSignedJobsWaitWithoutADateOrATechnician()

	/**
	 * planninq stamps completedAt itself when a task is done; a declared value is not kept.
	 *
	 * @return void
	 */
	public function testCompletedAtIsLeftToPlanninq(): void {
		foreach ($this->objects() as $key => $object) {
			if ($object['schema'] === 'task') {
				$this->assertArrayNotHasKey(key: 'completedAt', array: $object['data'], message: $key);
			}
		}
	}//end testCompletedAtIsLeftToPlanninq()
}//end class
