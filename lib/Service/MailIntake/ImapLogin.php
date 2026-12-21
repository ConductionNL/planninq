<?php

/**
 * Planninq IMAP Login
 *
 * Who logs in to the intake mailbox, and which folder is read.
 *
 * @category Service
 * @package  OCA\Planninq\Service\MailIntake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Planninq\Service\MailIntake;

use SensitiveParameter;

/**
 * The login name, password and folder of one IMAP session.
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */
final class ImapLogin {

	/**
	 * @param string $username The login name.
	 * @param string $password The password.
	 * @param string $folder   The folder to read, e.g. INBOX.
	 */
	public function __construct(
		public readonly string $username,
		#[SensitiveParameter] public readonly string $password,
		public readonly string $folder,
	) {
	}//end __construct()
}//end class
