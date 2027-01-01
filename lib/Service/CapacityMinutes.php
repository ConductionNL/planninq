<?php

/**
 * Planninq CapacityMinutes
 *
 * A running total of minutes that stays a whole number while it can.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * Adds minutes up as a float and answers an int when the total is whole.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityMinutes
{
    /**
     * The total so far.
     *
     * @var float
     */
    private float $total = 0.0;

    /**
     * Add minutes to the total.
     *
     * @param int|float $minutes The minutes.
     *
     * @return void
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function add(int|float $minutes): void
    {
        $this->total += (float) $minutes;
    }//end add()

    /**
     * The total: an int when whole, else a float.
     *
     * @return int|float
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function value(): int|float
    {
        if ($this->total === floor($this->total)) {
            return (int) $this->total;
        }

        return $this->total;
    }//end value()
}//end class
