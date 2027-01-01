<?php

/**
 * Planninq CapacityScope
 *
 * Which projects a capacity report covers: one portfolio, none, or chosen projects.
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
 * The portfolio and the chosen projects a report is narrowed to.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityScope
{
    /**
     * The portfolio filter value for projects without a portfolio.
     */
    public const NO_PORTFOLIO = 'none';

    /**
     * @param string            $portfolio  A portfolio id, `none`, or '' for every project.
     * @param array<int,string> $projectIds Chosen project ids; empty for every project of the portfolio.
     * @param CapacityReference $reference  Reads the portfolio id of a project.
     */
    public function __construct(
        private readonly string $portfolio = '',
        private readonly array $projectIds = [],
        private readonly CapacityReference $reference = new CapacityReference(),
    ) {
    }//end __construct()

    /**
     * Whether a project is inside the scope.
     *
     * @param array<string, mixed> $project The project.
     *
     * @return bool
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function includes(array $project): bool
    {
        $id = (string) ($project['id'] ?? '');
        if ($id === '') {
            return false;
        }

        if ($this->projectIds !== [] && in_array($id, $this->projectIds, true) === false) {
            return false;
        }

        return $this->inPortfolio(project: $project);
    }//end includes()

    /**
     * @param array<string, mixed> $project The project.
     *
     * @return bool
     */
    private function inPortfolio(array $project): bool
    {
        $own = $this->reference->idOf(value: $project['portfolio'] ?? null);
        if ($this->portfolio === '') {
            return true;
        }

        if ($this->portfolio === self::NO_PORTFOLIO) {
            return $own === '';
        }

        return $own === $this->portfolio;
    }//end inPortfolio()
}//end class
