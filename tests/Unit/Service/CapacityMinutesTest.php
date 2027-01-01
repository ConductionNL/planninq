<?php

/**
 * How the minutes total stays a whole number while it can.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\CapacityMinutes;
use PHPUnit\Framework\TestCase;

class CapacityMinutesTest extends TestCase
{
    public function testWholeMinutesAddUpToAnInt(): void
    {
        $total = new CapacityMinutes();
        $this->assertSame(0, $total->value());
        $total->add(30);
        $total->add(60.0);
        $this->assertSame(90, $total->value());
    }

    public function testAFractionKeepsTheTotalAFloat(): void
    {
        $total = new CapacityMinutes();
        $total->add(1.5);
        $total->add(2);
        $this->assertSame(3.5, $total->value());
    }
}
