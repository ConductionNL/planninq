<?php

/**
 * Tests for IterationController: the close action answers the iteration, a
 * refusal with its own status, and an unexpected failure as a plain 500.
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

use OCA\Planninq\Controller\IterationController;
use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Service\IterationService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/iterations/tasks.md#task-2.2
 */
class IterationControllerTest extends TestCase {

	private function controller(IterationService $service): IterationController {
		return new IterationController(
			request: $this->createMock(type: IRequest::class),
			iterations: $service,
			logger: $this->createMock(type: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * A close answers the closed iteration.
	 */
	public function testCloseAnswersTheIteration(): void {
		$service = $this->createMock(type: IterationService::class);
		$service->expects(self::once())->method('close')->with('it-1')->willReturn(['status' => 'closed']);

		$response = $this->controller(service: $service)->close(iterationId: 'it-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['status' => 'closed'], $response->getData());
	}//end testCloseAnswersTheIteration()

	/**
	 * A refusal keeps its status and reason; a failure says nothing about its cause.
	 */
	public function testRefusalAndFailure(): void {
		$refused = $this->createMock(type: IterationService::class);
		$refused->method('close')->willThrowException(new ProjectActionException(reason: 'planninq-iteration-closed', status: 409, message: 'This iteration is already closed.'));
		$response = $this->controller(service: $refused)->close(iterationId: 'it-1');
		self::assertSame(409, $response->getStatus());
		self::assertSame('planninq-iteration-closed', $response->getData()['code']);

		$broken = $this->createMock(type: IterationService::class);
		$broken->method('close')->willThrowException(new \RuntimeException('database gone'));
		$failed = $this->controller(service: $broken)->close(iterationId: 'it-1');
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
		self::assertStringNotContainsString('database', $failed->getData()['error']);
	}//end testRefusalAndFailure()
}//end class
