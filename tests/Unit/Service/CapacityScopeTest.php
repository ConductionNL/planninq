<?php

/**
 * How the capacity scope narrows projects by portfolio and chosen ids.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\CapacityScope;
use PHPUnit\Framework\TestCase;

class CapacityScopeTest extends TestCase
{
    public function testAnEmptyScopeIncludesEveryProjectWithAnId(): void
    {
        $scope = new CapacityScope();
        $this->assertTrue($scope->includes(['id' => 'p1']));
        $this->assertFalse($scope->includes(['title' => 'No id']));
    }

    public function testAPortfolioKeepsItsOwnProjectsWhetherStoredAsIdOrObject(): void
    {
        $scope = new CapacityScope('f1');
        $this->assertTrue($scope->includes(['id' => 'p1', 'portfolio' => 'f1']));
        $this->assertTrue($scope->includes(['id' => 'p2', 'portfolio' => ['id' => 'f1']]));
        $this->assertTrue($scope->includes(['id' => 'p3', 'portfolio' => ['@self' => ['id' => 'f1']]]));
        $this->assertFalse($scope->includes(['id' => 'p4', 'portfolio' => 'f2']));
        $this->assertFalse($scope->includes(['id' => 'p5']));
    }

    public function testNoneKeepsOnlyProjectsWithoutAPortfolio(): void
    {
        $scope = new CapacityScope(CapacityScope::NO_PORTFOLIO);
        $this->assertTrue($scope->includes(['id' => 'p1']));
        $this->assertFalse($scope->includes(['id' => 'p2', 'portfolio' => 'f1']));
    }

    public function testChosenProjectsNarrowFurther(): void
    {
        $scope = new CapacityScope('f1', ['p1']);
        $this->assertTrue($scope->includes(['id' => 'p1', 'portfolio' => 'f1']));
        $this->assertFalse($scope->includes(['id' => 'p2', 'portfolio' => 'f1']));
        $this->assertFalse($scope->includes(['id' => 'p1', 'portfolio' => 'f2']));
    }
}
