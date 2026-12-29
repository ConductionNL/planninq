<?php

/**
 * Tests for ImapQuoting.
 *
 * Values and folder names reach the IMAP server quoted, as a literal, or in
 * modified UTF-7, and never with a line break.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service\MailIntake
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
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service\MailIntake;

use OCA\Planninq\Service\MailIntake\ImapQuoting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */
#[CoversClass(\OCA\Planninq\Service\MailIntake\ImapQuoting::class)]
class ImapQuotingTest extends TestCase {

	public function testAPlainValueIsQuoted(): void {
		$this->assertSame('"user@example.com"', (new ImapQuoting())->astring('user@example.com'));
	}

	public function testBackslashesAndQuotesAreEscaped(): void {
		$this->assertSame('"a\\\\b\\"c"', (new ImapQuoting())->astring('a\\b"c'));
	}

	public function testAValueWithNonAsciiCharactersTravelsAsALiteral(): void {
		$this->assertSame(['literal' => "p\u{e4}ss"], (new ImapQuoting())->astring("p\u{e4}ss"));
	}

	public function testInboxIsKeptWhateverItsCase(): void {
		$quoting = new ImapQuoting();

		$this->assertSame('INBOX', $quoting->mailbox('inbox'));
		$this->assertSame('INBOX', $quoting->mailbox('INBOX'));
	}

	public function testAnAsciiFolderIsQuotedAndItsAmpersandEscaped(): void {
		$quoting = new ImapQuoting();

		$this->assertSame('"Tasks/Open"', $quoting->mailbox('Tasks/Open'));
		$this->assertSame('"Q&-A"', $quoting->mailbox('Q&A'));
	}

	public function testANonAsciiFolderIsWrittenInModifiedUtf7(): void {
		$this->assertSame('"Entw&APw-rfe"', (new ImapQuoting())->mailbox("Entw\u{fc}rfe"));
	}

	public function testAnEmptyNameOrOneWithALineBreakIsRefused(): void {
		$quoting = new ImapQuoting();

		foreach (['', "a\r\nb", "a\nb", "a\0b"] as $name) {
			try {
				$quoting->mailbox($name);
				$this->fail('Expected a refusal for ' . json_encode($name));
			} catch (RuntimeException $refusal) {
				$this->assertSame('Not a folder name.', $refusal->getMessage());
			}
		}
	}
}
