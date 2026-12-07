<?php

/**
 * Tests for ProjectActionController: refusals keep their status and code, failures answer 500.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Controller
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

namespace OCA\Planninq\Tests\Unit\Controller;

use OCA\Planninq\Controller\ProjectActionController;
use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Service\PlanningActionService;
use OCA\Planninq\Service\ProjectActionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/projects/spec.md
 */
class ProjectActionControllerTest extends TestCase {

	private ProjectActionService&MockObject $actions;

	private PlanningActionService&MockObject $planning;

	protected function setUp(): void {
		parent::setUp();
		$this->actions  = $this->createMock(originalClassName: ProjectActionService::class);
		$this->planning = $this->createMock(originalClassName: PlanningActionService::class);
	}//end setUp()

	private function controller(): ProjectActionController {
		return new ProjectActionController(
			request: $this->createMock(originalClassName: IRequest::class),
			actions: $this->actions,
			planning: $this->planning,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	public function testARefusalKeepsItsStatusAndCode(): void {
		$this->actions->method('deleteProject')->willThrowException(new ProjectActionException(reason: 'planninq-project-delete-not-allowed', status: 403, message: 'Only the project owner can delete this project.'));

		$response = $this->controller()->deleteProject(projectId: 'proj-a');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('planninq-project-delete-not-allowed', $response->getData()['code']);
	}//end testARefusalKeepsItsStatusAndCode()

	public function testACopyAnswers201AndAFailure500(): void {
		$this->actions->method('duplicateTask')->willReturn(['id' => 'copy-1', 'title' => 'Copy of Permit']);
		$this->actions->method('shipRelease')->willThrowException(new \RuntimeException('database gone'));

		self::assertSame(Http::STATUS_CREATED, $this->controller()->duplicateTask(taskId: 't-1')->getStatus());
		$failed = $this->controller()->shipRelease(releaseId: 'rel-1', choice: 'keep');
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
		self::assertStringNotContainsString('database', $failed->getData()['error']);
	}//end testACopyAnswers201AndAFailure500()

	/**
	 * Deleting a task tree passes the subtask mode through and answers the count.
	 *
	 * @return void
	 */
	public function testDeleteTaskTreePassesTheModeAndAnswersTheCount(): void {
		$this->actions->expects(self::once())->method('deleteTaskTree')->with('t-1', 'detach')->willReturn(3);

		$response = $this->controller()->deleteTaskTree(taskId: 't-1', subtasks: 'detach');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['deleted' => 3], $response->getData());
	}//end testDeleteTaskTreePassesTheModeAndAnswersTheCount()

	/**
	 * Moving a phase and scheduling a run hand their arguments to the planning service and answer its result.
	 *
	 * @return void
	 */
	public function testMovePhaseAndScheduleAnswerThePlanningResult(): void {
		$moves = [['id' => 't-1', 'startDate' => '2026-12-01', 'dueDate' => '2026-12-05']];
		$this->planning->expects(self::once())->method('movePhase')->with('proj-a', 'phase-2', -1)->willReturn(['phases' => ['phase-2', 'phase-1']]);
		$this->planning->expects(self::once())->method('schedule')->with('proj-a', $moves)->willReturn(['written' => 1, 'failed' => null]);

		$moved     = $this->controller()->movePhase(projectId: 'proj-a', phase: 'phase-2', step: -1);
		$scheduled = $this->controller()->schedule(projectId: 'proj-a', moves: $moves);

		self::assertSame(Http::STATUS_OK, $moved->getStatus());
		self::assertSame(['phases' => ['phase-2', 'phase-1']], $moved->getData());
		self::assertSame(Http::STATUS_OK, $scheduled->getStatus());
		self::assertSame(['written' => 1, 'failed' => null], $scheduled->getData());
	}//end testMovePhaseAndScheduleAnswerThePlanningResult()

	/**
	 * An action from a log entry answers 201; a refusal keeps its own status instead of becoming 201.
	 *
	 * @return void
	 */
	public function testAddActionAnswers201AndARefusalKeepsItsStatus(): void {
		$this->planning->method('addAction')->willReturnCallback(static function (string $entryId, array $task): array {
			if ($entryId === 'missing') {
				throw new ProjectActionException(reason: 'planninq-log-entry-not-found', status: 404, message: 'No such log entry.');
			}

			return ['task' => ['title' => $task['title']], 'entry' => ['id' => $entryId]];
		});

		$created = $this->controller()->addAction(entryId: 'entry-1', task: ['title' => 'Call the supplier']);
		$refused = $this->controller()->addAction(entryId: 'missing', task: ['title' => 'x']);

		self::assertSame(Http::STATUS_CREATED, $created->getStatus());
		self::assertSame(['task' => ['title' => 'Call the supplier'], 'entry' => ['id' => 'entry-1']], $created->getData());
		self::assertSame(Http::STATUS_NOT_FOUND, $refused->getStatus());
		self::assertSame('planninq-log-entry-not-found', $refused->getData()['code']);
	}//end testAddActionAnswers201AndARefusalKeepsItsStatus()
}//end class
