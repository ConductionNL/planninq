<?php

/**
 * Tests for ReadsEventSubject: the object a pre-write event is about.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Listener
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

namespace OCA\Planninq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Planninq\Listener\ReadsEventSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversTrait(\OCA\Planninq\Listener\ReadsEventSubject::class)]
final class ReadsEventSubjectTest extends TestCase {

	private function reader(): object {
		return new class() {
			use ReadsEventSubject;

			public function read(object $event): object {
				return self::subjectOf($event);
			}
		};
	}//end reader()

	public function testUpdateReturnsTheNewObjectNotTheOldOne(): void {
		$old = new ObjectEntity();
		$new = new ObjectEntity();

		$subject = $this->reader()->read(new ObjectUpdatingEvent($new, $old));

		$this->assertSame($new, $subject);
		$this->assertNotSame($old, $subject);
	}//end testUpdateReturnsTheNewObjectNotTheOldOne()

	public function testCreateAndDeleteReturnTheEventObject(): void {
		$entity = new ObjectEntity();

		$this->assertSame($entity, $this->reader()->read(new ObjectCreatingEvent($entity)));
		$this->assertSame($entity, $this->reader()->read(new ObjectDeletingEvent($entity)));
	}//end testCreateAndDeleteReturnTheEventObject()
}//end class
