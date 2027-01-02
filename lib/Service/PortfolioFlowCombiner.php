<?php

/**
 * Planninq PortfolioFlowCombiner
 *
 * Adds the flow of several projects up into one: the columns by title, the
 * tasks per column per day, the finished tasks and their summary.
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
 * @spec openspec/changes/declarative-pages-g3-2-portfolio-flow/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

/**
 * Sums project flows the way the portfolio flow page did in the browser.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio-flow/specs/flow-metrics/spec.md#scenario-the-endpoint-adds-the-projects-flow-up
 */
final class PortfolioFlowCombiner
{
    /**
     * Constructor.
     *
     * @param FlowReplay $replay Summarises the finished tasks (average, 85th percentile, slowest).
     */
    public function __construct(
        private readonly FlowReplay $replay,
    ) {
    }//end __construct()

    /**
     * One flow out of the flows of several projects.
     *
     * @param array<int,array<string,mixed>> $projects Each project's flow: columns, days, finished, withoutHistory.
     *
     * @return array<string,mixed> columns (by title), days (date, counts), dates and series (one {name, data}
     *                              per column, for a chart), finished, summary, withoutHistory.
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio-flow/specs/flow-metrics/spec.md#scenario-the-endpoint-adds-the-projects-flow-up
     */
    public function combine(array $projects): array
    {
        $all  = $this->gather(projects: $projects);
        $days = $this->sortedDays(byDate: $all['byDate']);

        return [
            'columns'        => array_map(static fn (string $title): array => ['id' => $title, 'title' => $title], $all['titles']),
            'days'           => $days,
            'dates'          => array_column($days, 'date'),
            'series'         => $this->chartSeries(titles: $all['titles'], days: $days),
            'finished'       => $all['finished'],
            'summary'        => $this->replay->summarise(finished: $all['finished']),
            'withoutHistory' => $all['withoutHistory'],
        ];
    }//end combine()

    /**
     * The column titles, counts per date, finished tasks and tasks without history of all projects.
     *
     * @param array<int,array<string,mixed>> $projects Each project's flow.
     *
     * @return array{titles: array<int,string>, byDate: array<string,array<string,int|float>>, finished: array<int,mixed>, withoutHistory: int}
     */
    private function gather(array $projects): array
    {
        $all = ['titles' => [], 'byDate' => [], 'finished' => [], 'withoutHistory' => 0];
        foreach ($projects as $project) {
            $all['titles']          = $this->withTitles(titles: $all['titles'], project: $project);
            $all['byDate']          = $this->addDays(byDate: $all['byDate'], project: $project);
            $all['withoutHistory'] += (int)($project['withoutHistory'] ?? 0);
            array_push($all['finished'], ...array_values((array)($project['finished'] ?? [])));
        }

        return $all;
    }//end gather()

    /**
     * The counts per date as a list of days, oldest first.
     *
     * @param array<string,array<string,int|float>> $byDate Counts by title, per date.
     *
     * @return array<int,array{date: string, counts: array<string,int|float>}>
     */
    private function sortedDays(array $byDate): array
    {
        ksort($byDate);
        $days = [];
        foreach ($byDate as $date => $counts) {
            $days[] = ['date' => (string)$date, 'counts' => $counts];
        }

        return $days;
    }//end sortedDays()

    /**
     * The column titles so far, with those of one more project appended in the order they come.
     *
     * @param array<int,string>   $titles  The titles so far.
     * @param array<string,mixed> $project One project's flow.
     *
     * @return array<int,string>
     */
    private function withTitles(array $titles, array $project): array
    {
        foreach ((array)($project['columns'] ?? []) as $column) {
            $title = (string)($column['title'] ?? '');
            if (in_array($title, $titles, true) === false) {
                $titles[] = $title;
            }
        }

        return $titles;
    }//end withTitles()

    /**
     * One {name, data} per column title, with the count of each day in order.
     *
     * @param array<int,string>                                           $titles The column titles.
     * @param array<int,array{date: string, counts: array<string,mixed>}> $days   The days, sorted.
     *
     * @return array<int,array{name: string, data: array<int,int|float>}>
     */
    private function chartSeries(array $titles, array $days): array
    {
        return array_map(
            static fn (string $title): array => [
                'name' => $title,
                'data' => array_map(static fn (array $day): int|float => ($day['counts'][$title] ?? 0), $days),
            ],
            $titles
        );
    }//end chartSeries()

    /**
     * Add one project's daily counts to the counts per date, by column title.
     *
     * @param array<string,array<string,int|float>> $byDate  Counts by title, per date.
     * @param array<string,mixed>                   $project One project's flow.
     *
     * @return array<string,array<string,int|float>> The counts per date.
     */
    private function addDays(array $byDate, array $project): array
    {
        $titleOf = [];
        foreach ((array)($project['columns'] ?? []) as $column) {
            $titleOf[(string)($column['id'] ?? '')] = (string)($column['title'] ?? '');
        }

        foreach ((array)($project['days'] ?? []) as $day) {
            $date = (string)($day['date'] ?? '');
            foreach ((array)($day['counts'] ?? []) as $id => $value) {
                $title                  = ($titleOf[(string)$id] ?? (string)$id);
                $byDate[$date][$title] = (($byDate[$date][$title] ?? 0) + $value);
            }
        }

        return $byDate;
    }//end addDays()
}//end class
