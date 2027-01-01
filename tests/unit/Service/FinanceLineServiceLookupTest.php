<?php

/**
 * Unit tests for FinanceLineService's lookups.
 *
 * Covers matching an imported line to its project by key, finding another
 * imported line with the same external reference, the kept fields of a
 * project that does not exist, and the in-step check field by field.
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

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';
require_once __DIR__ . '/../Support/MembershipFixture.php';

use OCA\Planninq\Service\FinanceLineService;
use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for FinanceLineService's lookups.
 */
#[CoversClass(\OCA\Planninq\Service\FinanceLineService::class)]
#[UsesClass(\OCA\Planninq\Service\ProjectMembershipService::class)]
#[UsesClass(\OCA\Planninq\Listener\TaskScopeResolver::class)]
#[UsesClass(\OCA\Planninq\Service\ObjectRows::class)]
#[UsesClass(\OCA\Planninq\Service\SystemObjectReader::class)]
#[UsesClass(\OCA\Planninq\Service\OpenRegisterSystemScope::class)]
class FinanceLineServiceLookupTest extends TestCase {
	use MembershipFixture;

	/**
	 * The service over the in-memory OpenRegister.
	 *
	 * @return FinanceLineService
	 */
	private function service(): FinanceLineService {
		return new FinanceLineService(
			membership: $this->membershipService(),
			container: $this->container(),
			logger: $this->createMock(type: LoggerInterface::class)
		);
	}//end service()

	/**
	 * A key that names exactly one project answers that project, trimmed of spaces.
	 *
	 * @return void
	 */
	public function testAKeyOfOneProjectAnswersThatProject(): void {
		$service = $this->service();
		$this->objects->seed('project', 'p-1', ['title' => 'Permits', 'key' => 'PRM']);
		$this->objects->seed('project', 'p-2', ['title' => 'Roads', 'key' => 'RD']);

		self::assertSame(expected: 'p-1', actual: $service->projectIdForKey(projectKey: '  PRM '));
	}//end testAKeyOfOneProjectAnswersThatProject()

	/**
	 * A key no project has, or that two projects share, answers no project.
	 *
	 * @return void
	 */
	public function testAnUnknownOrSharedKeyAnswersNoProject(): void {
		$service = $this->service();
		$this->objects->seed('project', 'p-1', ['title' => 'Permits', 'key' => 'DUP']);
		$this->objects->seed('project', 'p-2', ['title' => 'Roads', 'key' => 'DUP']);

		self::assertSame(expected: '', actual: $service->projectIdForKey(projectKey: 'NONE'));
		self::assertSame(expected: '', actual: $service->projectIdForKey(projectKey: 'DUP'));
	}//end testAnUnknownOrSharedKeyAnswersNoProject()

	/**
	 * Another imported line with the same external reference is found; the line itself
	 * and lines that were not imported are not.
	 *
	 * @return void
	 */
	public function testAnotherImportedLineWithTheReferenceIsFound(): void {
		$service = $this->service();
		$this->objects->seed('financeLine', 'own', ['source' => 'import', 'externalRef' => 'INV-1']);
		$this->objects->seed('financeLine', 'manual', ['source' => 'manual', 'externalRef' => 'INV-2']);

		self::assertSame(expected: '', actual: $service->importedLineWith(externalRef: 'INV-1', ownUuid: 'own'));
		self::assertSame(expected: '', actual: $service->importedLineWith(externalRef: 'INV-2', ownUuid: 'own'));

		$this->objects->seed('financeLine', 'twin', ['source' => 'import', 'externalRef' => 'INV-1']);
		self::assertSame(expected: 'twin', actual: $service->importedLineWith(externalRef: 'INV-1', ownUuid: 'own'));
	}//end testAnotherImportedLineWithTheReferenceIsFound()

	/**
	 * A project that does not exist keeps no readers, owner or portfolio on its lines.
	 *
	 * @return void
	 */
	public function testAMissingProjectKeepsNothing(): void {
		self::assertSame(
			expected: ['financeReaders' => [], 'projectOwner' => null, 'portfolio' => null],
			actual: $this->service()->keptFieldsFor(projectId: 'gone')
		);
	}//end testAMissingProjectKeepsNothing()

	/**
	 * A line is in step only when readers, owner and portfolio all match; the readers'
	 * order and repeats do not matter.
	 *
	 * @return void
	 */
	public function testInStepComparesEveryKeptField(): void {
		$service = $this->service();
		$kept    = ['financeReaders' => ['anna', 'bram'], 'projectOwner' => 'anna', 'portfolio' => 'pf-1'];
		$line    = ['financeReaders' => ['bram', 'anna', 'anna'], 'projectOwner' => 'anna', 'portfolio' => ['id' => 'pf-1']];

		self::assertTrue(condition: $service->inStep(data: $line, kept: $kept));
		self::assertFalse(condition: $service->inStep(data: ['financeReaders' => ['anna']] + $line, kept: $kept));
		self::assertFalse(condition: $service->inStep(data: ['projectOwner' => 'bram'] + $line, kept: $kept));
		self::assertFalse(condition: $service->inStep(data: ['portfolio' => 'pf-2'] + $line, kept: $kept));
		$none = ['financeReaders' => [], 'projectOwner' => null, 'portfolio' => null];
		self::assertTrue(condition: $service->inStep(data: $none, kept: $none));
	}//end testInStepComparesEveryKeptField()
}//end class
