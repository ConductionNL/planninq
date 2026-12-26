<?php

/**
 * Tests for TimetableRowRules: row normalising, validation and comparison.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service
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

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Service\TimetableRowRules;
use OCA\Planninq\Service\TimetableSessionRows;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-upsert-validates-before-it-writes-req-003
 */
class TimetableRowRulesTest extends TestCase {
	/**
	 * The rules over a stored-row reader that clears nothing and finds no course problem.
	 */
	private function rules(?array $courseError = null): TimetableRowRules {
		$rows = $this->createStub(TimetableSessionRows::class);
		$rows->method('withClearedFields')->willReturnArgument(0);
		$rows->method('courseOrLinkError')->willReturn($courseError);

		return new TimetableRowRules($rows);
	}

	/**
	 * A row that passes every rule.
	 *
	 * @return array<string,string>
	 */
	private function validRow(): array {
		return ['externalRef' => ' occ-1 ', 'subject' => 'Maths', 'startsAt' => '2026-09-01T09:00:00+00:00', 'endsAt' => '2026-09-01T10:00:00+00:00'];
	}

	public function testAValidRowIsTrimmedAndTakesTheBatchSource(): void {
		$result = $this->rules()->checked($this->validRow() + ['sourceSystem' => 'other', 'importedAt' => 'x', 'nested' => ['a']], 'zermelo');

		$this->assertSame('occ-1', $result['row']['externalRef']);
		$this->assertSame('zermelo', $result['row']['sourceSystem']);
		$this->assertArrayNotHasKey('importedAt', $result['row']);
		$this->assertArrayNotHasKey('nested', $result['row']);
	}

	public function testANonArrayRowIsRejectedWithoutARef(): void {
		$result = $this->rules()->checked('nope', 'zermelo');

		$this->assertSame(['externalRef' => null, 'errorCode' => 'missing-fields', 'errorMessage' => 'The row is not an object.'], $result['rejection']);
	}

	public function testMissingFieldsAreNamed(): void {
		$result = $this->rules()->checked(['externalRef' => 'occ-1', 'subject' => ' '], 'zermelo');

		$this->assertSame('missing-fields', $result['rejection']['errorCode']);
		$this->assertSame('occ-1', $result['rejection']['externalRef']);
		$this->assertSame('Missing required field(s): subject, startsAt, endsAt', $result['rejection']['errorMessage']);
	}

	public function testALessonThatDoesNotEndAfterItStartsIsRejected(): void {
		$row = ['endsAt' => '2026-09-01T09:00:00+00:00'] + $this->validRow();
		$result = $this->rules()->checked($row, 'zermelo');

		$this->assertSame('invalid-dates', $result['rejection']['errorCode']);
	}

	public function testUnreadableTimesAreRejected(): void {
		$result = $this->rules()->checked(['startsAt' => 'tomorrow-ish-not'] + $this->validRow(), 'zermelo');

		$this->assertSame('invalid-dates', $result['rejection']['errorCode']);
	}

	public function testAnUnknownStatusIsRejectedAndKnownOnesPass(): void {
		$bad = $this->rules()->checked(['status' => 'finished'] + $this->validRow(), 'zermelo');
		$this->assertSame('invalid-status', $bad['rejection']['errorCode']);

		foreach (['draft', 'scheduled', 'cancelled'] as $status) {
			$this->assertArrayHasKey('row', $this->rules()->checked(['status' => $status] + $this->validRow(), 'zermelo'));
		}
	}

	public function testTheCourseCheckComesLast(): void {
		$error = ['code' => 'unknown-course', 'message' => 'No such course.'];
		$result = $this->rules($error)->checked($this->validRow(), 'zermelo');

		$this->assertSame('unknown-course', $result['rejection']['errorCode']);
		$this->assertSame('No such course.', $result['rejection']['errorMessage']);
	}

	public function testOnlyADraftOverAPublishedLessonUnpublishes(): void {
		$rules = $this->rules();

		$this->assertTrue($rules->wouldUnpublish(['status' => 'scheduled'], ['status' => 'draft']));
		$this->assertTrue($rules->wouldUnpublish([], ['status' => 'draft']));
		$this->assertFalse($rules->wouldUnpublish(['status' => 'draft'], ['status' => 'draft']));
		$this->assertFalse($rules->wouldUnpublish(['status' => 'scheduled'], ['status' => 'cancelled']));
		$this->assertFalse($rules->wouldUnpublish(['status' => 'scheduled'], []));
	}

	public function testTheSameMomentInAnotherOffsetIsUnchanged(): void {
		$stored = ['startsAt' => '2026-09-01T09:00:00+00:00', 'subject' => 'Maths'];
		$incoming = ['startsAt' => '2026-09-01T11:00:00+02:00', 'subject' => 'Maths'];

		$this->assertTrue($this->rules()->isUnchanged($stored, $incoming));
	}

	public function testAChangedFieldIsNoticed(): void {
		$rules = $this->rules();

		$this->assertFalse($rules->isUnchanged(['subject' => 'Maths'], ['subject' => 'Physics']));
		$this->assertFalse($rules->isUnchanged(['startsAt' => '2026-09-01T09:00:00+00:00'], ['startsAt' => '2026-09-01T09:30:00+00:00']));
		$this->assertFalse($rules->isUnchanged([], ['startsAt' => '2026-09-01T09:00:00+00:00']));
		$this->assertFalse($rules->isUnchanged([], ['title' => 'New']));
	}

	public function testAMissingStoredStatusCountsAsScheduled(): void {
		$rules = $this->rules();

		$this->assertTrue($rules->isUnchanged([], ['status' => 'scheduled']));
		$this->assertFalse($rules->isUnchanged([], ['status' => 'cancelled']));
	}

	public function testAnAbsentStoredFieldEqualsAnEmptyIncomingValue(): void {
		$this->assertTrue($this->rules()->isUnchanged([], ['roomLabel' => '']));
	}

	public function testStoredFieldsDropOpenRegisterMetadata(): void {
		$stored = $this->rules()->storedFields(['subject' => 'Maths', 'sourceSystem' => 'zermelo', 'importedAt' => 'now', '@self' => ['id' => 1], 'id' => 7]);

		$this->assertSame(['subject' => 'Maths', 'sourceSystem' => 'zermelo', 'importedAt' => 'now'], $stored);
	}

	public function testARejectionKeepsAScalarRefAsAString(): void {
		$rules = $this->rules();

		$this->assertSame('42', $rules->rejection(42, 'c', 'm')['externalRef']);
		$this->assertNull($rules->rejection('', 'c', 'm')['externalRef']);
		$this->assertNull($rules->rejection(['x'], 'c', 'm')['externalRef']);
	}
}
