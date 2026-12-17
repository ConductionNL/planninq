<?php

/**
 * Planninq ReadsEventSubject
 *
 * The object an OpenRegister pre-save or pre-delete event is about: the new
 * object on an update, the event's object otherwise. Shared by the listeners
 * that read it, so each does not carry its own copy.
 *
 * @category Listener
 * @package  OCA\Planninq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;

/**
 * Reads the object an event writes or deletes.
 */
trait ReadsEventSubject {
	/**
	 * The object an event writes or deletes: the new object on an update.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent|ObjectDeletingEvent $event The event.
	 *
	 * @return object
	 *
	 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
	 */
	private static function subjectOf(ObjectCreatingEvent|ObjectUpdatingEvent|ObjectDeletingEvent $event): object {
		if ($event instanceof ObjectUpdatingEvent === true) {
			return $event->getNewObject();
		}

		return $event->getObject();
	}//end subjectOf()
}//end trait
