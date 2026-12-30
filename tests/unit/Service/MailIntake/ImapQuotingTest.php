<?php

/**
 * Unit tests for ImapQuoting: how a value and a folder name are written into an IMAP command.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service\MailIntake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service\MailIntake;

use OCA\Planninq\Service\MailIntake\ImapQuoting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Planninq\Service\MailIntake\ImapQuoting::class)]
class ImapQuotingTest extends TestCase {

	/**
	 * Plain printable text is sent as a quoted string, with backslash and quote escaped.
	 *
	 * @return void
	 */
	public function testPrintableTextIsQuotedAndEscaped(): void {
		$quoting = new ImapQuoting();

		$this->assertSame(expected: '"secret"', actual: $quoting->astring('secret'));
		$this->assertSame(expected: '""', actual: $quoting->astring(''));
		$this->assertSame(expected: '"a\\\\b\\"c"', actual: $quoting->astring('a\\b"c'));
	}//end testPrintableTextIsQuotedAndEscaped()

	/**
	 * Text with a line break or a non-ASCII character cannot be quoted, so it travels as a literal.
	 *
	 * @return void
	 */
	public function testTextThatCannotBeQuotedBecomesALiteral(): void {
		$quoting = new ImapQuoting();

		$this->assertSame(expected: ['literal' => "line\r\nbreak"], actual: $quoting->astring("line\r\nbreak"));
		$this->assertSame(expected: ['literal' => 'pässword'], actual: $quoting->astring('pässword'));
	}//end testTextThatCannotBeQuotedBecomesALiteral()

	/**
	 * INBOX is a reserved name: any casing is written as plain INBOX, unquoted.
	 *
	 * @return void
	 */
	public function testInboxIsWrittenUnquotedInAnyCasing(): void {
		$quoting = new ImapQuoting();

		$this->assertSame(expected: 'INBOX', actual: $quoting->mailbox('INBOX'));
		$this->assertSame(expected: 'INBOX', actual: $quoting->mailbox('inbox'));
	}//end testInboxIsWrittenUnquotedInAnyCasing()

	/**
	 * An ASCII folder name is quoted, and an ampersand is doubled as the IMAP modified UTF-7 form requires.
	 *
	 * @return void
	 */
	public function testAnAsciiFolderNameIsQuotedWithTheAmpersandEscaped(): void {
		$quoting = new ImapQuoting();

		$this->assertSame(expected: '"Sent Items"', actual: $quoting->mailbox('Sent Items'));
		$this->assertSame(expected: '"Tom &- Jerry"', actual: $quoting->mailbox('Tom & Jerry'));
		$this->assertSame(expected: '"a\\\\b\\"c"', actual: $quoting->mailbox('a\\b"c'));
	}//end testAnAsciiFolderNameIsQuotedWithTheAmpersandEscaped()

	/**
	 * A folder name with a non-ASCII character is written in modified UTF-7.
	 *
	 * @return void
	 */
	public function testANonAsciiFolderNameIsWrittenInModifiedUtfSeven(): void {
		$this->assertSame(expected: '"Entw&APw-rfe"', actual: (new ImapQuoting())->mailbox('Entwürfe'));
	}//end testANonAsciiFolderNameIsWrittenInModifiedUtfSeven()

	/**
	 * An empty name, or one holding a line break or a null byte, is refused before it reaches the wire.
	 *
	 * @return void
	 */
	public function testANameThatCouldInjectACommandIsRefused(): void {
		$quoting = new ImapQuoting();

		foreach (['', "a\r\nb", "a\nb", "a\x00b"] as $name) {
			try {
				$quoting->mailbox($name);
				$this->fail(message: 'The name ' . json_encode(value: $name) . ' must be refused.');
			} catch (RuntimeException $e) {
				$this->assertSame(expected: 'Not a folder name.', actual: $e->getMessage());
			}
		}
	}//end testANameThatCouldInjectACommandIsRefused()
}//end class
