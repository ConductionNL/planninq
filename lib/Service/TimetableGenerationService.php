<?php

/**
 * Planninq Timetable Generation Service
 *
 * Queues a scenario for the generator and runs one time-boxed step of it
 * (design decision 6): each step starts from the best placements so far, the
 * job repeats while the run improves and the time budget lasts.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use InvalidArgumentException;
use OCA\Planninq\Timetabling\SolverInput;
use OCA\Planninq\Timetabling\SolverResult;
use OCA\Planninq\Timetabling\TimetableSolver;
use Throwable;

/**
 * Queue and step a generated timetable scenario.
 *
 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.2
 */
class TimetableGenerationService {

	/**
	 * The longest one step runs, in seconds.
	 */
	public const STEP_SECONDS = 60;

	/**
	 * Statuses a run may be queued from.
	 */
	private const QUEUEABLE = ['queued', 'done', 'failed'];

	/**
	 * Constructor.
	 *
	 * @param TimetableScenarioStore $store        Reads and writes scenarios and wishes.
	 * @param TimetableInputBuilder  $inputBuilder Builds the input from learniq or the uploaded sheets.
	 * @param TimetableGridService   $grid         Holds the time budget.
	 * @param TimetableSolver        $solver       Places the lessons.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TimetableScenarioStore $store,
		private readonly TimetableInputBuilder $inputBuilder,
		private readonly TimetableGridService $grid,
		private readonly TimetableSolver $solver,
	) {
	}//end __construct()

	/**
	 * Make a scenario ready for a run: snapshot the input, pick a seed, clear the last run, status queued.
	 *
	 * @param string $id The scenario id.
	 *
	 * @return array<string,mixed> The stored scenario.
	 *
	 * @throws InvalidArgumentException When the scenario does not exist, is imported or published, or has no activities.
	 *
	 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.2
	 */
	public function queue(string $id): array {
		$scenario = $this->queueable(id: $id);
		$scenario = $this->queued(scenario: $scenario, input: $this->inputFor(scenario: $scenario));
		$this->store->save(id: $id, data: $scenario);

		return $scenario;
	}//end queue()

	/**
	 * The stored scenario, when it is a generated one that may be queued.
	 *
	 * @param string $id The scenario id.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When it does not exist, is imported, running or published.
	 */
	private function queueable(string $id): array {
		$scenario = $this->store->load(id: $id);
		if ($scenario === null) {
			throw new InvalidArgumentException('There is no timetable scenario with this id.');
		}

		if (($scenario['source'] ?? '') !== 'generated' || in_array(($scenario['status'] ?? 'queued'), self::QUEUEABLE, true) === false) {
			throw new InvalidArgumentException('Only a generated scenario that is not running or published can be generated.');
		}

		return $scenario;
	}//end queueable()

	/**
	 * The solver input for the scenario's academic year and the stored wishes.
	 *
	 * @param array<string,mixed> $scenario The scenario.
	 *
	 * @return SolverInput
	 *
	 * @throws InvalidArgumentException When there are no activities to plan.
	 */
	private function inputFor(array $scenario): SolverInput {
		$input = $this->inputBuilder->build(
			academicYear: $this->academicYear(date: (string)($scenario['windowFrom'] ?? '')),
			wishes: $this->store->wishes()
		);
		if ($input->isEmpty() === true) {
			throw new InvalidArgumentException((string)$input->reason);
		}

		return $input;
	}//end inputFor()

	/**
	 * The scenario ready for a run: the input snapshot, a seed (its own when
	 * it has one), the last run cleared, status queued.
	 *
	 * @param array<string,mixed> $scenario The scenario.
	 * @param SolverInput         $input    The input snapshot.
	 *
	 * @return array<string,mixed>
	 */
	private function queued(array $scenario, SolverInput $input): array {
		return array_merge(
			$scenario,
			[
				'status'       => 'queued',
				'seed'         => ($scenario['seed'] ?? random_int(1, 2147483646)),
				'input'        => $input->toArray(),
				'placements'   => [],
				'unplaced'     => [],
				'brokenWishes' => [],
				'metrics'      => ['secondsSpent' => 0, 'steps' => 0, 'budgetSeconds' => $this->budgetSeconds()],
				'reason'       => '',
			]
		);
	}//end queued()

	/**
	 * Run one step and store the result; whether the job should run another step.
	 *
	 * @param string $id The scenario id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.2
	 */
	public function step(string $id): bool {
		$scenario = $this->store->load(id: $id);
		if ($scenario === null || in_array(($scenario['status'] ?? ''), ['queued', 'running'], true) === false) {
			return false;
		}

		try {
			return $this->runStep(id: $id, scenario: $scenario);
		} catch (Throwable $e) {
			$this->store->save(id: $id, data: array_merge($scenario, ['status' => 'failed', 'reason' => $e->getMessage()]));
			return false;
		}
	}//end step()

	/**
	 * One step: solve from the best placements so far for at most a minute of the budget left.
	 *
	 * @param string              $id       The scenario id.
	 * @param array<string,mixed> $scenario The stored scenario.
	 *
	 * @return bool Whether another step should run.
	 */
	private function runStep(string $id, array $scenario): bool {
		$metrics = (array)($scenario['metrics'] ?? []);
		$budget  = (int)($metrics['budgetSeconds'] ?? $this->budgetSeconds());
		$spent   = (int)($metrics['secondsSpent'] ?? 0);
		[$result, $elapsed] = $this->solveStep(scenario: $scenario, seconds: min(self::STEP_SECONDS, max(1, ($budget - $spent))));

		$spent   += $elapsed;
		$more     = self::continues(result: $result, before: ['cost' => ($metrics['cost'] ?? null), 'withinBudget' => ($spent < $budget)]);

		$status = 'done';
		if ($more === true) {
			$status = 'running';
		}

		$progress = ['status' => $status, 'spent' => $spent, 'budget' => $budget];
		$this->store->save(id: $id, data: $this->stepData(scenario: $scenario, step: ['result' => $result, 'progress' => $progress]));

		return $more;
	}//end runStep()

	/**
	 * The scenario as stored after one step: the result's placements and the progress made.
	 *
	 * @param array<string,mixed> $scenario The stored scenario.
	 * @param array<string,mixed> $step     What the step found (`result`) and the `progress` made (`status`, `spent` seconds, `budget`).
	 *
	 * @return array<string,mixed>
	 */
	private function stepData(array $scenario, array $step): array {
		$result   = $step['result'];
		$progress = $step['progress'];

		return array_merge(
			$scenario,
			$result->toScenario(),
			[
				'status'  => $progress['status'],
				'metrics' => $this->stepMetrics(scenario: $scenario, step: $step),
			]
		);
	}//end stepData()

	/**
	 * The scenario's metrics after one step: what the result measured, the cost and the time spent.
	 *
	 * @param array<string,mixed> $scenario The stored scenario.
	 * @param array<string,mixed> $step     What the step found (`result`) and the `progress` made.
	 *
	 * @return array<string,mixed>
	 */
	private function stepMetrics(array $scenario, array $step): array {
		$result   = $step['result'];
		$progress = $step['progress'];

		return array_merge(
			$result->metrics,
			[
				'cost'          => $result->cost,
				'secondsSpent'  => $progress['spent'],
				'steps'         => ((int)($scenario['metrics']['steps'] ?? 0) + 1),
				'budgetSeconds' => $progress['budget'],
			]
		);
	}//end stepMetrics()

	/**
	 * Whether another step should run: the cost improved and there is budget and cost left.
	 *
	 * @param SolverResult        $result What the step found.
	 * @param array<string,mixed> $before The `cost` before the step (null on the first) and whether time is left (`withinBudget`).
	 *
	 * @return bool
	 */
	private static function continues(SolverResult $result, array $before): bool {
		$improved = ($before['cost'] === null || $result->cost < (int)$before['cost']);

		return ($improved === true && $before['withinBudget'] === true && $result->cost > 0);
	}//end continues()

	/**
	 * Solve once from the scenario's best placements so far, seeded by its
	 * seed and step count; the result and the whole seconds it took (at least one).
	 *
	 * @param array<string,mixed> $scenario The stored scenario.
	 * @param int                 $seconds  The time the solver may use.
	 *
	 * @return array{0:SolverResult,1:int}
	 */
	private function solveStep(array $scenario, int $seconds): array {
		$metrics = (array)($scenario['metrics'] ?? []);
		$input   = $this->inputOf(scenario: $scenario);
		$began   = microtime(true);
		$result  = $this->solver->solve(
			input: $input,
			seconds: $seconds,
			seed: ((int)($scenario['seed'] ?? 1) + (int)($metrics['steps'] ?? 0)),
			start: (array)($scenario['placements'] ?? [])
		);

		return [$result, max(1, (int)ceil(microtime(true) - $began))];
	}//end solveStep()

	/**
	 * The solver input a scenario keeps.
	 *
	 * @param array<string,mixed> $scenario The scenario.
	 *
	 * @return SolverInput
	 *
	 * @throws InvalidArgumentException When the scenario has no lessons.
	 */
	private function inputOf(array $scenario): SolverInput {
		$input = (array)($scenario['input'] ?? []);
		if (($input['lessons'] ?? []) === []) {
			throw new InvalidArgumentException('The scenario has no lessons to place.');
		}

		return new SolverInput(
			periods: (array)($input['periods'] ?? []),
			rooms: (array)($input['rooms'] ?? []),
			lessons: (array)$input['lessons'],
			wishes: (array)($input['wishes'] ?? []),
			source: (string)($input['source'] ?? 'none')
		);
	}//end inputOf()

	/**
	 * The time budget of a run in seconds.
	 *
	 * @return int
	 */
	private function budgetSeconds(): int {
		return ((int)($this->grid->settings()[TimetableGridService::BUDGET_KEY] ?? TimetableGridService::DEFAULT_BUDGET) * 60);
	}//end budgetSeconds()

	/**
	 * The academic year a date falls in: from August on it is this year and the next.
	 *
	 * @param string $date A date, as in `2026-10-05`.
	 *
	 * @return string As in `2026-2027`.
	 */
	private function academicYear(string $date): string {
		$time = strtotime($date);
		if ($time === false) {
			$time = time();
		}

		$start = (int)date('Y', $time);
		if ((int)date('n', $time) < 8) {
			$start--;
		}

		return $start.'-'.($start + 1);
	}//end academicYear()
}//end class
