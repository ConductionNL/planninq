<?php

/**
 * Planninq ReportVisibility.
 *
 * How many of a report's projects the viewer may read.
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
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * The report's projects split by what the viewer may read.
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.3
 */
final class ReportVisibility
{
    /**
     * @param array<int, string> $reportProjects The report's projects.
     * @param array<int, string> $readable       The projects the viewer can read.
     *
     * @return array{hidden: int, total: int, visible: array<int, string>}
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.3
     */
    public function split(array $reportProjects, array $readable): array
    {
        $visible = array_values(array_filter(
            $reportProjects,
            static fn (string $id): bool => in_array($id, $readable, true) === true
        ));

        return [
            'hidden'  => (count($reportProjects) - count($visible)),
            'total'   => count($reportProjects),
            'visible' => $visible,
        ];
    }//end split()
}//end class
