<?php

/**
 * How a reference to another object gives up its id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\CapacityReference;
use PHPUnit\Framework\TestCase;

class CapacityReferenceTest extends TestCase
{
    public function testAPlainIdAnObjectAndAnObjectWithOnlySelfAllGiveTheId(): void
    {
        $reference = new CapacityReference();
        $this->assertSame('f1', $reference->idOf('f1'));
        $this->assertSame('f2', $reference->idOf(['id' => 'f2']));
        $this->assertSame('f3', $reference->idOf(['@self' => ['id' => 'f3']]));
    }

    public function testAnythingElseGivesNoId(): void
    {
        $reference = new CapacityReference();
        $this->assertSame('', $reference->idOf(null));
        $this->assertSame('', $reference->idOf(7));
        $this->assertSame('', $reference->idOf([]));
    }
}
