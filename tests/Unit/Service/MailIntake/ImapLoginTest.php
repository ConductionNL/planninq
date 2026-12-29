<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Service\MailIntake;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Service\MailIntake\ImapLogin;
use PHPUnit\Framework\TestCase;

/**
 * The mailbox login carries the username, password and folder it was made with, and cannot be changed afterwards.
 */
class ImapLoginTest extends TestCase {

	/**
	 * The three values come back as given.
	 *
	 * @return void
	 */
	public function testTheLoginKeepsItsValues(): void {
		$login = new ImapLogin(username: 'intake@example.test', password: 's3cret', folder: 'INBOX');

		$this->assertSame('intake@example.test', $login->username);
		$this->assertSame('s3cret', $login->password);
		$this->assertSame('INBOX', $login->folder);
	}//end testTheLoginKeepsItsValues()

	/**
	 * A later write is refused, so a login handed to the client cannot be swapped.
	 *
	 * @return void
	 */
	public function testTheLoginCannotBeChanged(): void {
		$login = new ImapLogin(username: 'intake@example.test', password: 's3cret', folder: 'INBOX');

		$this->expectException(\Error::class);
		// @phpstan-ignore-next-line property.readOnlyAssignOutOfClass -- the write is what the test proves is refused.
		$login->folder = 'Archive';
	}//end testTheLoginCannotBeChanged()
}//end class
