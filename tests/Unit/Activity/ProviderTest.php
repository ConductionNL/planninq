<?php

/**
 * Unit tests for the activity provider.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Activity
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Activity;

use OCA\Planninq\Activity\Provider;
use OCA\Planninq\Activity\ProviderSubjectHandler;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins which activity events the provider takes and what it sets on them.
 */
#[CoversClass(\OCA\Planninq\Activity\Provider::class)]
class ProviderTest extends TestCase {

	/**
	 * A foreign app's event is refused before anything is translated.
	 *
	 * @return void
	 */
	public function testParseRefusesAnEventOfAnotherApp(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->never())->method('get');
		$event = $this->createStub(IEvent::class);
		$event->method('getApp')->willReturn('files');
		$event->method('getSubject')->willReturn('task_created');

		$this->expectException(UnknownActivityException::class);

		(new Provider($factory, $this->createStub(IURLGenerator::class), $this->createStub(ProviderSubjectHandler::class)))->parse('en', $event);
	}//end testParseRefusesAnEventOfAnotherApp()

	/**
	 * An own-app event with an unknown subject is refused.
	 *
	 * @return void
	 */
	public function testParseRefusesAnUnknownSubject(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->never())->method('get');
		$event = $this->createStub(IEvent::class);
		$event->method('getApp')->willReturn('planninq');
		$event->method('getSubject')->willReturn('something_else');

		$this->expectException(UnknownActivityException::class);

		(new Provider($factory, $this->createStub(IURLGenerator::class), $this->createStub(ProviderSubjectHandler::class)))->parse('en', $event);
	}//end testParseRefusesAnUnknownSubject()

	/**
	 * Every handled subject gets its text from the handler and the app icon.
	 *
	 * @param string $subject A handled subject.
	 *
	 * @return void
	 */
	#[DataProvider('handledSubjects')]
	public function testParseTranslatesAndSetsTheIconForAHandledSubject(string $subject): void {
		$l = new \stdClass();

		$factory = $this->createMock(IFactory::class);
		$factory->expects($this->once())->method('get')->with('planninq', 'nl')->willReturn($l);

		$event = $this->createMock(IEvent::class);
		$event->method('getApp')->willReturn('planninq');
		$event->method('getSubject')->willReturn($subject);
		$event->expects($this->once())->method('setIcon')->with('https://cloud.example/img/planninq/app.svg')->willReturnSelf();

		$handler = $this->createMock(ProviderSubjectHandler::class);
		$handler->expects($this->once())->method('applySubjectText')->with($event, $l);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())->method('imagePath')->with('planninq', 'app.svg')->willReturn('/img/planninq/app.svg');
		$urls->expects($this->once())->method('getAbsoluteURL')->with('/img/planninq/app.svg')->willReturn('https://cloud.example/img/planninq/app.svg');

		$this->assertSame($event, (new Provider($factory, $urls, $handler))->parse('nl', $event));
	}//end testParseTranslatesAndSetsTheIconForAHandledSubject()

	/**
	 * Every handled subject, one per case.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function handledSubjects(): array {
		$cases = [];
		foreach (Provider::HANDLED_SUBJECTS as $subject) {
			$cases[$subject] = [$subject];
		}

		return $cases;
	}//end handledSubjects()
}//end class
