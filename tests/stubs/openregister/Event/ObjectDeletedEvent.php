<?php

/**
 * Test-only stub for OpenRegister's ObjectDeletedEvent.
 *
 * TEST-ONLY — see tests/stubs/openregister/Db/ObjectEntity.php for the full
 * rationale. Reachable only via the PSR-4 prefix appended by
 * tests/bootstrap-unit.php, never from composer.json's autoload map.
 *
 * Mirrored from openregister/lib/Event/ObjectDeletedEvent.php, including where each
 * public method is declared: OpenRegisterEventStubDriftTest compares the
 * methods each file declares with the real file of the same name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Event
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

namespace OCA\OpenRegister\Event;

/**
 * Dispatched after an object is deleted, soft (restorable) or permanently.
 */
class ObjectDeletedEvent extends AbstractObjectEntityEvent {
	/**
	 * Whether the object was only marked deleted and can still be restored.
	 *
	 * @var boolean
	 */
	private bool $soft = false;

	/**
	 * The same event for a soft delete: the object was only marked deleted.
	 *
	 * @return static A copy of this event that says it is soft.
	 */
	public function asSoft(): static {
		$soft       = clone $this;
		$soft->soft = true;

		return $soft;
	}//end asSoft()

	/**
	 * Whether the object was only marked deleted and can still be restored.
	 *
	 * @return bool True for a soft delete, false for a permanent one.
	 */
	public function isSoft(): bool {
		return $this->soft;
	}//end isSoft()
}//end class
