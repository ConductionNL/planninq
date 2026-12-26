<?php

/**
 * Unit tests for TaskReportTemplate: a saved task report as a report template.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\TaskReportTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskReportTemplate::class)]
class TaskReportTemplateTest extends TestCase {

	/**
	 * A shared sum report maps onto one grouped sum section with its filters, projects and readers.
	 *
	 * @return void
	 */
	public function testSharedSumReportMapsOntoATemplate(): void {
		$template = (new TaskReportTemplate())->fromReport(id: 'r-1', report: [
			'title'        => 'Points per person',
			'description'  => 'Sprint load',
			'owner'        => 'olga',
			'shared'       => 'readers',
			'readers'      => ['mia'],
			'readerGroups' => ['board'],
			'projects'     => ['p-1', '', 7, 'p-2'],
			'filters'      => ['status' => 'open', 'priority' => '', 'secret' => 'x', 'labels' => ['a']],
			'groupBy'      => 'assignedTo',
			'metric'       => 'sum',
			'sumField'     => 'estimatedDuration',
			'display'      => 'bar',
			'apiToken'     => 'tok',
		]);

		self::assertSame([
			'name'         => 'Points per person',
			'description'  => 'Sprint load',
			'slug'         => 'task-report-r-1',
			'app'          => 'planninq',
			'dataSource'   => ['register' => 'planninq', 'schema' => 'task', 'filters' => ['status' => 'open', 'project' => ['p-1', 'p-2']]],
			'dateField'    => '_created',
			'sections'     => [[
				'key'                => 'tasks',
				'title'              => 'Points per person',
				'type'               => 'grouped',
				'groupBy'            => 'assignedTo',
				'metric'             => 'sum',
				'field'              => 'estimatedDuration',
				'x-planninq-display' => 'bar',
			]],
			'formats'      => ['csv', 'xlsx', 'ods', 'html', 'pdf'],
			'owner'        => 'olga',
			'shared'       => 'readers',
			'readers'      => ['mia'],
			'readerGroups' => ['board'],
		], $template);
	}//end testSharedSumReportMapsOntoATemplate()

	/**
	 * A private report drops its readers, and unknown values fall back to the builder's defaults.
	 *
	 * @return void
	 */
	public function testPrivateReportWithUnknownValuesFallsBack(): void {
		$template = (new TaskReportTemplate())->fromReport(id: 'r-2', report: [
			'title'    => 'Open work',
			'owner'    => 'otto',
			'shared'   => 'private',
			'readers'  => ['mia'],
			'groupBy'  => 'nonsense',
			'metric'   => 'sum',
			'sumField' => 'hours',
			'display'  => 'pie',
		]);

		self::assertSame('', $template['description']);
		self::assertSame(['register' => 'planninq', 'schema' => 'task', 'filters' => []], $template['dataSource']);
		self::assertSame('status', $template['sections'][0]['groupBy']);
		self::assertSame('storyPoints', $template['sections'][0]['field']);
		self::assertSame('table', $template['sections'][0]['x-planninq-display']);
		self::assertSame('otto', $template['owner']);
		self::assertSame('private', $template['shared']);
		self::assertSame([], $template['readers']);
		self::assertSame([], $template['readerGroups']);
	}//end testPrivateReportWithUnknownValuesFallsBack()

	/**
	 * A count report has no sum field, and a report without id or owner gets neither slug nor owner.
	 *
	 * @return void
	 */
	public function testCountReportWithoutIdOrOwner(): void {
		$mapping  = new TaskReportTemplate();
		$template = $mapping->fromReport(id: '', report: ['metric' => 'count', 'filters' => ['column' => 3, 'issueType' => true]]);

		self::assertArrayNotHasKey('slug', $template);
		self::assertArrayNotHasKey('owner', $template);
		self::assertArrayNotHasKey('field', $template['sections'][0]);
		self::assertSame('count', $template['sections'][0]['metric']);
		self::assertSame(['column' => 3, 'issueType' => true], $template['dataSource']['filters']);
		self::assertSame('task-report-abc', $mapping->slugFor(id: 'abc'));
	}//end testCountReportWithoutIdOrOwner()
}//end class
