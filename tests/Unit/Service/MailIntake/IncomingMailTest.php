<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Service\MailIntake;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Service\MailIntake\IncomingMail;
use PHPUnit\Framework\TestCase;

/**
 * A parsed mail reads its fields from the parser's array and falls back to empty values.
 */
class IncomingMailTest extends TestCase {

	/**
	 * Every field of a complete message is carried over.
	 *
	 * @return void
	 */
	public function testAFullMessageKeepsEveryField(): void {
		$mail = new IncomingMail('42', [
			'messageId'             => '<a@b>',
			'from'                  => 'anna@example.test',
			'to'                    => ['proj@example.test'],
			'cc'                    => ['bob@example.test'],
			'subject'               => 'Broken login',
			'textBody'              => 'It fails.',
			'htmlBody'              => '<p>It fails.</p>',
			'authenticationResults' => 'spf=pass',
			'attachments'           => [['name' => 'shot.png']],
		]);

		$this->assertSame('42', $mail->uid);
		$this->assertSame('<a@b>', $mail->messageId);
		$this->assertSame('anna@example.test', $mail->from);
		$this->assertSame(['proj@example.test'], $mail->to);
		$this->assertSame(['bob@example.test'], $mail->cc);
		$this->assertSame('Broken login', $mail->subject);
		$this->assertSame('It fails.', $mail->textBody);
		$this->assertSame('<p>It fails.</p>', $mail->htmlBody);
		$this->assertSame('spf=pass', $mail->authResults);
		$this->assertSame([['name' => 'shot.png']], $mail->attachments);
	}//end testAFullMessageKeepsEveryField()

	/**
	 * A message with nothing in it reads as empty text, empty lists and no authentication result.
	 *
	 * @return void
	 */
	public function testAnEmptyMessageFallsBackToEmptyValues(): void {
		$mail = new IncomingMail('7');

		$this->assertSame('', $mail->messageId);
		$this->assertSame('', $mail->from);
		$this->assertSame([], $mail->to);
		$this->assertSame([], $mail->cc);
		$this->assertSame('', $mail->subject);
		$this->assertNull($mail->authResults);
		$this->assertSame([], $mail->attachments);
	}//end testAnEmptyMessageFallsBackToEmptyValues()

	/**
	 * A recipient or attachment list that is not a list reads as empty, and numbers read as text.
	 *
	 * @return void
	 */
	public function testMalformedListsAreEmptyAndScalarsAreTextual(): void {
		$mail = new IncomingMail('8', ['to' => 'proj@example.test', 'attachments' => 'x', 'subject' => 12, 'authenticationResults' => 0]);

		$this->assertSame([], $mail->to);
		$this->assertSame([], $mail->attachments);
		$this->assertSame('12', $mail->subject);
		$this->assertSame('0', $mail->authResults);
	}//end testMalformedListsAreEmptyAndScalarsAreTextual()
}//end class
