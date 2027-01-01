<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Event;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Event\TimetableActivitiesQueryEvent;
use PHPUnit\Framework\TestCase;

/**
 * Planninq asks for a year's activities and rooms; the first app to answer fills the event.
 */
class TimetableActivitiesQueryEventTest extends TestCase {

	/**
	 * Before anyone answers, the event holds no activities, no rooms and no answering app.
	 *
	 * @return void
	 */
	public function testAnUnansweredEventHasNothing(): void {
		$event = new TimetableActivitiesQueryEvent('2026-2027');

		$this->assertSame('2026-2027', $event->getAcademicYear());
		$this->assertNull($event->getActivities());
		$this->assertSame([], $event->getRooms());
		$this->assertNull($event->getAnsweredBy());
	}//end testAnUnansweredEventHasNothing()

	/**
	 * An answer stores the activities and rooms re-indexed, and names the app that gave it.
	 *
	 * @return void
	 */
	public function testAnAnswerIsKeptWithItsApp(): void {
		$event = new TimetableActivitiesQueryEvent('2026-2027');

		$event->answer('timetabler', ['x' => ['id' => 'a1'], 'y' => ['id' => 'a2']], ['r' => ['id' => 'room-1']]);

		$this->assertSame([['id' => 'a1'], ['id' => 'a2']], $event->getActivities());
		$this->assertSame([['id' => 'room-1']], $event->getRooms());
		$this->assertSame('timetabler', $event->getAnsweredBy());
	}//end testAnAnswerIsKeptWithItsApp()

	/**
	 * The contract version is the one subscribers are written against.
	 *
	 * @return void
	 */
	public function testTheContractVersionIsOne(): void {
		$this->assertSame(1, TimetableActivitiesQueryEvent::CONTRACT_VERSION);
	}//end testTheContractVersionIsOne()
}
