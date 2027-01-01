<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Event;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Event\TimetableSessionsQueryEvent;
use PHPUnit\Framework\TestCase;

/**
 * A query for timetable sessions is answered with sessions or with an error, never both.
 */
class TimetableSessionsQueryEventTest extends TestCase {

	/**
	 * The event carries the asking app and its criteria and starts unhandled.
	 *
	 * @return void
	 */
	public function testTheQueryKeepsItsSourceAndCriteria(): void {
		$event = new TimetableSessionsQueryEvent('planninq', ['week' => 3]);

		$this->assertSame('planninq', $event->getSourceApp());
		$this->assertSame(['week' => 3], $event->getCriteria());
		$this->assertNull($event->getSessions());
		$this->assertNull($event->getError());
		$this->assertFalse($event->isHandled());
	}//end testTheQueryKeepsItsSourceAndCriteria()

	/**
	 * Setting sessions handles the event and clears an earlier error.
	 *
	 * @return void
	 */
	public function testSessionsHandleTheEventAndClearAnError(): void {
		$event = new TimetableSessionsQueryEvent('planninq', []);
		$event->setError('timetable offline');

		$event->setSessions([['id' => 's1']]);

		$this->assertSame([['id' => 's1']], $event->getSessions());
		$this->assertNull($event->getError());
		$this->assertTrue($event->isHandled());
	}//end testSessionsHandleTheEventAndClearAnError()

	/**
	 * Setting an error handles the event and clears earlier sessions.
	 *
	 * @return void
	 */
	public function testAnErrorHandlesTheEventAndClearsTheSessions(): void {
		$event = new TimetableSessionsQueryEvent('planninq', []);
		$event->setSessions([['id' => 's1']]);

		$event->setError('timetable offline');

		$this->assertNull($event->getSessions());
		$this->assertSame('timetable offline', $event->getError());
		$this->assertTrue($event->isHandled());
	}//end testAnErrorHandlesTheEventAndClearsTheSessions()

	/**
	 * An empty list of sessions is an answer: the event is handled.
	 *
	 * @return void
	 */
	public function testAnEmptyAnswerStillCountsAsHandled(): void {
		$event = new TimetableSessionsQueryEvent('planninq', []);

		$event->setSessions([]);

		$this->assertTrue($event->isHandled());
	}//end testAnEmptyAnswerStillCountsAsHandled()

	/**
	 * The contract version is the one subscribers are written against.
	 *
	 * @return void
	 */
	public function testTheContractVersionIsTwo(): void {
		$this->assertSame(2, TimetableSessionsQueryEvent::CONTRACT_VERSION);
	}//end testTheContractVersionIsTwo()
}
