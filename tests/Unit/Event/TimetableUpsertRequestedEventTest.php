<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Event;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Event\TimetableUpsertRequestedEvent;
use PHPUnit\Framework\TestCase;

/**
 * A request to upsert sessions carries its origin and sessions, and is handled once a result is set.
 */
class TimetableUpsertRequestedEventTest extends TestCase {

	/**
	 * The event carries the source app, source system, sessions and correlation id, and starts unhandled.
	 *
	 * @return void
	 */
	public function testTheRequestKeepsWhatItWasMadeWith(): void {
		$event = new TimetableUpsertRequestedEvent('planninq', 'sis', [['id' => 's1']], 'corr-1');

		$this->assertSame('planninq', $event->getSourceApp());
		$this->assertSame('sis', $event->getSourceSystem());
		$this->assertSame([['id' => 's1']], $event->getSessions());
		$this->assertSame('corr-1', $event->getCorrelationId());
		$this->assertNull($event->getResult());
		$this->assertFalse($event->isHandled());
	}//end testTheRequestKeepsWhatItWasMadeWith()

	/**
	 * Without a correlation id the event carries an empty one.
	 *
	 * @return void
	 */
	public function testTheCorrelationIdDefaultsToEmpty(): void {
		$event = new TimetableUpsertRequestedEvent('planninq', 'sis', []);

		$this->assertSame('', $event->getCorrelationId());
	}//end testTheCorrelationIdDefaultsToEmpty()

	/**
	 * Setting a result stores it and marks the event handled.
	 *
	 * @return void
	 */
	public function testAResultHandlesTheEvent(): void {
		$event = new TimetableUpsertRequestedEvent('planninq', 'sis', []);

		$event->setResult(['created' => 2]);

		$this->assertSame(['created' => 2], $event->getResult());
		$this->assertTrue($event->isHandled());
	}//end testAResultHandlesTheEvent()

	/**
	 * The contract version is the one subscribers are written against.
	 *
	 * @return void
	 */
	public function testTheContractVersionIsOne(): void {
		$this->assertSame(1, TimetableUpsertRequestedEvent::CONTRACT_VERSION);
	}//end testTheContractVersionIsOne()
}
