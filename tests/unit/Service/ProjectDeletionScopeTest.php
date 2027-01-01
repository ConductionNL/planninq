<?php

/**
 * Unit tests for ProjectDeletionScope.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\ProjectDeletionScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The deletion marker holds for the delete only.
 */
#[CoversClass(ProjectDeletionScope::class)]
class ProjectDeletionScopeTest extends TestCase {

	/**
	 * The project is marked while the delete runs, and only that project.
	 *
	 * @return void
	 */
	public function testMarksTheProjectWhileItsDeleteRuns(): void {
		$scope = new ProjectDeletionScope();
		$seen  = $scope->run(projectId: 'p1', work: static fn (): array => [(new ProjectDeletionScope())->isDeleting(projectId: 'p1'), (new ProjectDeletionScope())->isDeleting(projectId: 'p2')]);

		self::assertSame(expected: [true, false], actual: $seen);
		self::assertFalse(condition: $scope->isDeleting(projectId: 'p1'));
	}//end testMarksTheProjectWhileItsDeleteRuns()

	/**
	 * A delete that throws still clears the mark.
	 *
	 * @return void
	 */
	public function testAFailedDeleteClearsTheMark(): void {
		$scope = new ProjectDeletionScope();
		try {
			$scope->run(projectId: 'p1', work: static function (): void {
				throw new RuntimeException(message: 'boom');
			});
			self::fail(message: 'The exception should reach the caller.');
		} catch (RuntimeException $e) {
			self::assertSame(expected: 'boom', actual: $e->getMessage());
		}

		self::assertFalse(condition: $scope->isDeleting(projectId: 'p1'));
	}//end testAFailedDeleteClearsTheMark()

	/**
	 * A nested run of the same project leaves the outer mark in place.
	 *
	 * @return void
	 */
	public function testANestedRunKeepsTheOuterMark(): void {
		$scope = new ProjectDeletionScope();
		$inner = $scope->run(projectId: 'p1', work: static function () use ($scope): bool {
			$scope->run(projectId: 'p1', work: static fn (): null => null);
			return $scope->isDeleting(projectId: 'p1');
		});

		self::assertTrue(condition: $inner);
		self::assertFalse(condition: $scope->isDeleting(projectId: 'p1'));
	}//end testANestedRunKeepsTheOuterMark()

	/**
	 * An empty project id is never being deleted.
	 *
	 * @return void
	 */
	public function testAnEmptyIdIsNeverDeleting(): void {
		$scope = new ProjectDeletionScope();

		self::assertFalse(condition: $scope->run(projectId: '', work: static fn (): bool => $scope->isDeleting(projectId: '')));
	}//end testAnEmptyIdIsNeverDeleting()
}//end class
