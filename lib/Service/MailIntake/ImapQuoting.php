<?php

/**
 * Planninq IMAP Quoting
 *
 * How IMAP wants a string and a mailbox name written.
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

use RuntimeException;
use SensitiveParameter;

/**
 * Writes IMAP astrings and mailbox names for the commands ImapClient sends.
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */
final class ImapQuoting {

	/**
	 * An IMAP astring: a quoted string, or a literal when the value cannot be quoted.
	 *
	 * @param string $value The value.
	 *
	 * @return string|array{literal:string}
	 *
	 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
	 */
	public function astring(#[SensitiveParameter] string $value): string|array {
		if (preg_match('/^[\x20-\x7e]*$/', $value) === 1) {
			return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
		}

		return ['literal' => $value];
	}//end astring()

	/**
	 * A mailbox name as IMAP wants it: modified UTF-7 (RFC 3501 section 5.1.3), quoted.
	 *
	 * @param string $name The folder name in UTF-8.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the name holds a line break.
	 *
	 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
	 */
	public function mailbox(string $name): string {
		if ($name === '' || preg_match('/[\r\n\x00]/', $name) === 1) {
			throw new RuntimeException('Not a folder name.');
		}

		if (strcasecmp($name, 'INBOX') === 0) {
			return 'INBOX';
		}

		$encoded = str_replace('&', '&-', $name);
		if (preg_match('/^[\x20-\x7e]*$/', $name) !== 1) {
			$encoded = (string)mb_convert_encoding($name, 'UTF7-IMAP', 'UTF-8');
		}

		return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $encoded).'"';
	}//end mailbox()
}//end class
