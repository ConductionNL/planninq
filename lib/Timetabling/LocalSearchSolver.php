<?php

/**
 * Planninq Local Search Solver
 *
 * The PHP engine of design decision 1: place the most constrained lesson first on
 * its cheapest free option, then improve with simulated annealing on the scorer's cost. A lesson
 * that cannot be placed without breaking a hard wish is left unplaced and names that wish.
 *
 * @category Timetabling
 * @package  OCA\Planninq\Timetabling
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

namespace OCA\Planninq\Timetabling;


/**
 * Greedy construction, simulated annealing, and a repair pass for hard wishes.
 *
 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.1
 */
final class LocalSearchSolver implements TimetableSolver {

	/**
	 * Moves tried in one call; the job's 60-second steps repeat calls from the best state.
	 */
	public const STEP_ITERATIONS = 4000;

	/**
	 * The starting temperature, in cost units: a few soft wishes.
	 */
	private const START_TEMPERATURE = 40.0;

	/**
	 * Constructor.
	 *
	 * @param TimetableScorer  $scorer     The cost the search minimises.
	 * @param PlacementOptions $options    The options per lesson.
	 * @param WishChecker      $wishes     Evaluates the wishes.
	 * @param int              $iterations Moves per call.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TimetableScorer $scorer=new TimetableScorer(),
		private readonly PlacementOptions $options=new PlacementOptions(),
		private readonly WishChecker $wishes=new WishChecker(),
		private readonly int $iterations=self::STEP_ITERATIONS,
	) {
	}//end __construct()

	/**
	 * Place the lessons.
	 *
	 * @param SolverInput                                                $input   What to place.
	 * @param int                                                        $seconds The most time this call may take.
	 * @param int                                                        $seed    The seed.
	 * @param array<int,array{lesson:string,period:string,room:string}> $start   Placements to continue from.
	 *
	 * @return SolverResult
	 *
	 * @spec openspec/changes/archive/2026-09-30-timetabling-generator/tasks.md#task-5.1
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function solve(SolverInput $input, int $seconds, int $seed, array $start=[]): SolverResult {
		$deadline = (microtime(true) + (float) max(1, $seconds));
		$built    = $this->options->build(input: $input);
		$random   = new SeededRandom(seed: $seed);

		$run      = new SolveRun(input: $input, built: $built, random: $random, deadline: $deadline);

		$state = $this->resumed(run: $run, start: $start);
		$this->construct(run: $run, state: $state);
		[$best, $iterations] = $this->anneal(run: $run, state: $state);

		$state    = $this->resumed(run: $run, start: $best);
		$repaired = $this->repair(input: $input, state: $state);

		return $this->result(
			run: $run,
			outcome: new SearchOutcome(state: $state, repaired: $repaired, iterations: $iterations)
		);
	}//end solve()

	/**
	 * A fresh state with the placements of an earlier step put back that are still options and free.
	 *
	 * @param SolveRun                                                    $run   The input and the options per lesson.
	 * @param array<int,array{lesson:string,period:string,room:string}> $start The earlier placements.
	 *
	 * @return SearchState
	 */
	private function resumed(SolveRun $run, array $start): SearchState {
		$state   = new SearchState(lessons: array_column($run->input->lessons, null, 'key'));
		$options = $run->built['options'];
		foreach ($start as $placement) {
			$key = (string)($placement['lesson'] ?? '');
			foreach (($options[$key] ?? []) as $option) {
				if ($option['period'] === (string)$placement['period'] && $option['room'] === (string)$placement['room']) {
					$state->place(key: $key, option: $option);
					break;
				}
			}
		}

		return $state;
	}//end resumed()

	/**
	 * Place every lesson not yet placed, the one with the fewest options first, on its cheapest free option.
	 *
	 * @param SolveRun    $run   The input and the options per lesson.
	 * @param SearchState $state The state.
	 *
	 * @return void
	 */
	private function construct(SolveRun $run, SearchState $state): void {
		$options = $run->built['options'];
		$lessons = array_column($run->input->lessons, null, 'key');
		$soft    = array_values(array_filter($run->input->wishes, static fn (array $wish): bool => ($wish['strength'] ?? 'soft') !== 'hard'));
		foreach ($this->fewestOptionsFirst(options: $options) as $key) {
			if ($state->option(key: (string)$key) !== null) {
				continue;
			}

			$candidate = new PlacementCandidate(key: (string)$key, lesson: $lessons[$key], soft: $soft, state: $state);
			$choice    = $this->cheapest(candidate: $candidate, options: $options[$key]);
			if ($choice !== null) {
				$state->place(key: (string)$key, option: $choice);
			}
		}
	}//end construct()

	/**
	 * The lesson keys, the one with the fewest options first, then by key.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $options The options per lesson.
	 *
	 * @return array<int,string>
	 */
	private function fewestOptionsFirst(array $options): array {
		$order = array_keys($options);
		usort($order, static fn (string $one, string $two): int => [count($options[$one]), $one] <=> [count($options[$two]), $two]);

		return $order;
	}//end fewestOptionsFirst()

	/**
	 * The cheapest of a lesson's options that fits; the first one wins a tie.
	 *
	 * @param PlacementCandidate             $candidate The lesson to place.
	 * @param array<int,array<string,mixed>> $options   Its options.
	 *
	 * @return array<string,mixed>|null Null when no option fits.
	 */
	private function cheapest(PlacementCandidate $candidate, array $options): ?array {
		$choice = null;
		$lowest = PHP_INT_MAX;
		foreach ($options as $option) {
			$price = $this->price(candidate: $candidate, option: $option);
			if ($price < $lowest && $candidate->state->fits(key: $candidate->key, option: $option) === true) {
				$choice = $option;
				$lowest = $price;
			}
		}

		return $choice;
	}//end cheapest()

	/**
	 * The local price of an option while constructing: the soft wishes it breaks by itself,
	 * then how full the day already is for the teacher and the group, so lessons spread over the week.
	 *
	 * @param PlacementCandidate  $candidate The lesson, its soft wishes and the state.
	 * @param array<string,mixed> $option    The option.
	 *
	 * @return int
	 */
	private function price(PlacementCandidate $candidate, array $option): int {
		$price  = 0;
		$lesson = $candidate->lesson;
		foreach ($candidate->soft as $wish) {
			if ($this->wishes->forbids(wish: $wish, lesson: $lesson, periods: $option['periods'], room: $option['room']) === true) {
				$price += (max(1, (int)($wish['weight'] ?? 1)) * TimetableScorer::SOFT_COST * 10);
			}
		}

		$day = explode('-', (string)$option['period'], 2)[0];
		return $price
			+ $candidate->state->onDay(field: 'group', reference: (string)($lesson['group'] ?? ''), day: $day)
			+ $candidate->state->onDay(field: 'teacher', reference: (string)($lesson['teacher'] ?? ''), day: $day);
	}//end price()

	/**
	 * Simulated annealing: move one lesson to another free option, keep the move when it
	 * costs less or, with a chance that shrinks as the search cools, when it costs a little more.
	 *
	 * @param SolveRun    $run   The input, options, random numbers and deadline.
	 * @param SearchState $state The state.
	 *
	 * @return array{0:array<int,array<string,string>>,1:int} The best placements and the moves tried.
	 */
	private function anneal(SolveRun $run, SearchState $state): array {
		$movable = $this->movable(options: $run->built['options']);
		$cost    = $this->cost(input: $run->input, state: $state);
		$best    = [$cost, $state->placements()];
		$tried   = 0;
		while ($movable !== [] && $this->hasTime(run: $run, tried: $tried) === true) {
			$tried++;
			$next = $this->tryMove(state: $state, move: $this->pick(run: $run, keys: $movable) + ['cost' => $cost, 'progress' => $tried / $this->iterations]);
			if ($next !== null) {
				$cost = $next;
				$best = $this->better(best: $best, current: [$cost, $state]);
			}
		}

		return [$best[1], $tried];
	}//end anneal()

	/**
	 * The lesson keys that have at least one option, so a move can be tried for them.
	 *
	 * @param array<string,array<int,mixed>> $options The options per lesson key.
	 *
	 * @return array<int,string> The keys.
	 */
	private function movable(array $options): array {
		return array_values(array_filter(array_keys($options), static fn ($key): bool => $options[$key] !== []));
	}//end movable()

	/**
	 * The run and a random one of the lesson keys, the start of a move.
	 *
	 * @param SolveRun          $run  The run, for its random numbers.
	 * @param array<int,string> $keys The keys, not empty.
	 *
	 * @return array{run:SolveRun,key:string} The run and the key.
	 */
	private function pick(SolveRun $run, array $keys): array {
		return ['run' => $run, 'key' => (string)$keys[$run->random->below(max: count($keys))]];
	}//end pick()

	/**
	 * The better of the best state so far and the current one: the best is replaced only when the current costs less.
	 *
	 * @param array{0:int,1:array<int,array<string,string>>} $best    The best cost and its placements.
	 * @param array{0:int,1:SearchState}                     $current The current cost and state.
	 *
	 * @return array{0:int,1:array<int,array<string,string>>} The best cost and its placements.
	 */
	private function better(array $best, array $current): array {
		if ($current[0] < $best[0]) {
			return [$current[0], $current[1]->placements()];
		}

		return $best;
	}//end better()

	/**
	 * Whether the search may try another move: moves and time are both left.
	 *
	 * @param SolveRun $run   The run, for its deadline.
	 * @param int      $tried The moves tried so far.
	 *
	 * @return bool
	 */
	private function hasTime(SolveRun $run, int $tried): bool {
		return $tried < $this->iterations && microtime(true) < $run->deadline;
	}//end hasTime()

	/**
	 * Move one lesson to a random option of its own and keep the move when it is accepted.
	 *
	 * A move that cannot be placed or is not accepted is undone, so the state is
	 * unchanged and null comes back.
	 *
	 * @param SearchState                                                $state The state.
	 * @param array{run:SolveRun,key:string,cost:int,progress:float} $move  The run, the lesson to move, the current cost and the search progress.
	 *
	 * @return int|null The cost after the move, or null when the move was undone.
	 */
	private function tryMove(SearchState $state, array $move): ?int {
		$key    = $move['key'];
		$before = $state->remove(key: $key);
		$next   = $this->costAfterPlacing(
			state: $state,
			move: ($move + ['option' => $this->randomOption(run: $move['run'], key: $key)])
		);
		if ($next === null) {
			$this->restore(state: $state, key: $key, option: $before);
		}

		return $next;
	}//end tryMove()

	/**
	 * One of the lesson's own options, drawn at random.
	 *
	 * @param SolveRun $run The run.
	 * @param string   $key The lesson.
	 *
	 * @return array<string,mixed> The option.
	 */
	private function randomOption(SolveRun $run, string $key): array {
		$options = $run->built['options'][$key];
		return $options[$run->random->below(max: count($options))];
	}//end randomOption()

	/**
	 * Place the lesson on the drawn option and give the cost when the move is accepted.
	 *
	 * A lesson that cannot be placed, or a move that is not accepted, leaves the
	 * lesson out of the state and gives null.
	 *
	 * @param SearchState                                                            $state The state, with the lesson taken out.
	 * @param array{run:SolveRun,key:string,cost:int,progress:float,option:array<string,mixed>} $move  The move and its drawn option.
	 *
	 * @return int|null The cost after the move, or null when it was not made.
	 */
	private function costAfterPlacing(SearchState $state, array $move): ?int {
		$run = $move['run'];
		if ($state->place(key: $move['key'], option: $move['option']) === false) {
			return null;
		}

		$next = $this->cost(input: $run->input, state: $state);
		if ($this->accept(delta: ($next - $move['cost']), progress: $move['progress'], random: $run->random) === false) {
			$state->remove(key: $move['key']);
			return null;
		}

		return $next;
	}//end costAfterPlacing()

	/**
	 * Whether to keep a move.
	 *
	 * @param int          $delta    The change in cost.
	 * @param float        $progress How far the search is, 0 to 1.
	 * @param SeededRandom $random   The random numbers.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	private function accept(int $delta, float $progress, SeededRandom $random): bool {
		if ($delta <= 0) {
			return true;
		}

		$temperature = max(0.01, (self::START_TEMPERATURE * (1.0 - $progress)));
		return $random->fraction() < exp(-(float) $delta / $temperature);
	}//end accept()

	/**
	 * Put a lesson back on the option it had, if it had one.
	 *
	 * @param SearchState               $state  The state.
	 * @param string                    $key    The lesson key.
	 * @param array<string,mixed>|null $option The option it had.
	 *
	 * @return void
	 */
	private function restore(SearchState $state, string $key, ?array $option): void {
		if ($option !== null) {
			$state->place(key: $key, option: $option);
		}
	}//end restore()

	/**
	 * The scorer's cost of the current placements, with every lesson that breaks a hard wish
	 * counted as a hard breach, so the search also shrinks how badly a hard wish is broken.
	 *
	 * @param SolverInput $input The input.
	 * @param SearchState $state The state.
	 *
	 * @return int
	 */
	private function cost(SolverInput $input, SearchState $state): int {
		$score = $this->scorer->score(input: $input, placements: $state->placements());
		$cost  = $this->scorer->costOf(metrics: $score['metrics']);
		foreach ($score['brokenWishes'] as $broken) {
			if ($broken['strength'] === 'hard') {
				$cost += (count($broken['lessons']) * TimetableScorer::HARD_COST);
			}
		}

		return $cost;
	}//end cost()

	/**
	 * Take off the grid every lesson that still breaks a hard wish, so a generated
	 * scenario never breaks one; returns the wish id per lesson taken off.
	 *
	 * @param SolverInput $input The input.
	 * @param SearchState $state The state.
	 *
	 * @return array<string,string>
	 */
	private function repair(SolverInput $input, SearchState $state): array {
		$taken = [];
		foreach ($this->hardWishIds(input: $input) as $wishId) {
			$broken = $this->scorer->score(input: $input, placements: $state->placements())['brokenWishes'];
			foreach ($broken as $entry) {
				if ($entry['wish'] === $wishId) {
					$taken = array_replace($taken, $this->takeOff(state: $state, entry: $entry));
				}
			}
		}

		return $taken;
	}//end repair()

	/**
	 * The ids of the hard wishes, in input order.
	 *
	 * @param SolverInput $input The input.
	 *
	 * @return array<int,string>
	 */
	private function hardWishIds(SolverInput $input): array {
		$ids = [];
		foreach ($input->wishes as $wish) {
			if (($wish['strength'] ?? '') === 'hard') {
				$ids[] = (string)($wish['id'] ?? '');
			}
		}

		return $ids;
	}//end hardWishIds()

	/**
	 * Take the lessons of one broken wish off the grid; returns the wish id per lesson.
	 *
	 * @param SearchState                                        $state The state.
	 * @param array{wish:string,lessons:array<int,string|int>} $entry One broken wish.
	 *
	 * @return array<string,string>
	 */
	private function takeOff(SearchState $state, array $entry): array {
		$taken = [];
		foreach ($entry['lessons'] as $key) {
			$state->remove(key: (string)$key);
			$taken[(string)$key] = (string)$entry['wish'];
		}

		return $taken;
	}//end takeOff()

	/**
	 * The result: placements, unplaced lessons with the wish that blocked them, and the score.
	 *
	 * @param SolveRun      $run     The input and the hard wishes that narrowed each lesson's options.
	 * @param SearchOutcome $outcome The final state, the lessons the repair took off and the moves tried.
	 *
	 * @return SolverResult
	 */
	private function result(SolveRun $run, SearchOutcome $outcome): SolverResult {
		$placements = $outcome->state->placements();
		$score      = $this->scorer->score(input: $run->input, placements: $placements);
		return new SolverResult(
			placements: $placements,
			unplaced: $this->unplaced(run: $run, outcome: $outcome),
			brokenWishes: $score['brokenWishes'],
			metrics: $score['metrics'],
			cost: $this->scorer->costOf(metrics: $score['metrics']),
			iterations: $outcome->iterations
		);
	}//end result()

	/**
	 * The lessons left without a place, each with the wish that blocked it and the reason.
	 *
	 * @param SolveRun      $run     The input and the hard wishes that narrowed each lesson's options.
	 * @param SearchOutcome $outcome The final state and the lessons the repair took off.
	 *
	 * @return array<int,array{lesson:string,wish:mixed,reason:string}>
	 */
	private function unplaced(SolveRun $run, SearchOutcome $outcome): array {
		$unplaced = [];
		foreach ($run->input->lessons as $lesson) {
			$key = (string)$lesson['key'];
			if ($outcome->state->option(key: $key) !== null) {
				continue;
			}

			$wish       = ($outcome->repaired[$key] ?? ($run->built['blockers'][$key][0] ?? null));
			$unplaced[] = ['lesson' => $key, 'wish' => $wish, 'reason' => $this->reasonOf(wish: $wish, repaired: isset($outcome->repaired[$key]))];
		}

		return $unplaced;
	}//end unplaced()

	/**
	 * Why a lesson stayed unplaced: a hard wish took it off, a hard wish left no period, or no place was free.
	 *
	 * @param mixed $wish     The wish that blocked the lesson, if any.
	 * @param bool  $repaired Whether the repair took the lesson off for that wish.
	 *
	 * @return string The reason.
	 */
	private function reasonOf(mixed $wish, bool $repaired): string {
		return match (true) {
			$repaired      => 'hardWish',
			$wish !== null => 'hardWishPeriods',
			default        => 'noFreePlace',
		};
	}//end reasonOf()
}//end class
