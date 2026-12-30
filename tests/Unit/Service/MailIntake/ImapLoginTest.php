<?php

/**
 * Unit tests for the IMAP login value.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service\MailIntake
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service\MailIntake;

use Error;
use OCA\Planninq\Service\MailIntake\ImapLogin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what the login carries and that it cannot change after it is built.
 */
#[CoversClass(\OCA\Planninq\Service\MailIntake\ImapLogin::class)]
class ImapLoginTest extends TestCase {

	/**
	 * The login keeps the username, password and folder it was given.
	 *
	 * @return void
	 */
	public function testItCarriesUsernamePasswordAndFolder(): void {
		$login = new ImapLogin(username: 'tasks@example.org', password: 's3cret', folder: 'INBOX');

		$this->assertSame('tasks@example.org', $login->username);
		$this->assertSame('s3cret', $login->password);
		$this->assertSame('INBOX', $login->folder);
	}//end testItCarriesUsernamePasswordAndFolder()

	/**
	 * A built login refuses a changed password.
	 *
	 * @return void
	 */
	public function testItIsReadOnlyAfterConstruction(): void {
		$login = new ImapLogin(username: 'tasks@example.org', password: 's3cret', folder: 'INBOX');

		$this->expectException(Error::class);

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$login->password = 'other';
	}//end testItIsReadOnlyAfterConstruction()
}//end class
