<?php

/**
 * Tests for MimeCharset.
 *
 * Text in the charset a mail names comes out as valid UTF-8.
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

use OCA\Planninq\Service\MailIntake\MimeCharset;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */
#[CoversClass(\OCA\Planninq\Service\MailIntake\MimeCharset::class)]
class MimeCharsetTest extends TestCase {

	/**
	 * A Latin-1 body is converted, whatever case or quoting the charset has.
	 *
	 * @return void
	 */
	public function testALatinOneBodyBecomesUtf8(): void {
		$charset = new MimeCharset();

		self::assertSame(expected: 'Café', actual: $charset->utf8(text: "Caf\xE9", charset: 'ISO-8859-1'));
		self::assertSame(expected: 'Café', actual: $charset->utf8(text: "Caf\xE9", charset: ' "iso-8859-1" '));
		self::assertSame(expected: 'Café', actual: $charset->utf8(text: "Caf\xE9", charset: "'latin1'"));
	}//end testALatinOneBodyBecomesUtf8()

	/**
	 * A Windows-1252 euro sign is converted from its alias name.
	 *
	 * @return void
	 */
	public function testAnAliasNamesTheCharset(): void {
		self::assertSame(expected: '€ 5', actual: (new MimeCharset())->utf8(text: "\x80 5", charset: 'cp1252'));
	}//end testAnAliasNamesTheCharset()

	/**
	 * UTF-8 and ASCII text is returned as it is.
	 *
	 * @return void
	 */
	public function testUtf8AndAsciiStayAsTheyAre(): void {
		$charset = new MimeCharset();

		foreach (['utf-8', 'UTF8', 'us-ascii', 'ascii', ''] as $name) {
			self::assertSame(expected: 'Ünïcode ✓', actual: $charset->utf8(text: 'Ünïcode ✓', charset: $name));
		}
	}//end testUtf8AndAsciiStayAsTheyAre()

	/**
	 * Invalid bytes under a UTF-8 label are scrubbed to valid UTF-8, not kept.
	 *
	 * @return void
	 */
	public function testInvalidBytesAreScrubbed(): void {
		$out = (new MimeCharset())->utf8(text: "ok\xC3\x28end", charset: 'utf-8');

		self::assertTrue(condition: mb_check_encoding($out, 'UTF-8'));
		self::assertSame(expected: 'ok?(end', actual: $out);
	}//end testInvalidBytesAreScrubbed()

	/**
	 * An unknown charset, or a transfer encoding named as one, converts
	 * nothing: the bytes are only scrubbed.
	 *
	 * @return void
	 */
	public function testAnUnknownCharsetOrTransferEncodingConvertsNothing(): void {
		$charset = new MimeCharset();

		self::assertSame(expected: 'Caf?', actual: $charset->utf8(text: "Caf\xE9", charset: 'x-made-up'));
		self::assertSame(expected: 'SGVsbG8=', actual: $charset->utf8(text: 'SGVsbG8=', charset: 'base64'));
		self::assertSame(expected: 'a=3Db', actual: $charset->utf8(text: 'a=3Db', charset: 'quoted-printable'));
	}//end testAnUnknownCharsetOrTransferEncodingConvertsNothing()
}//end class
