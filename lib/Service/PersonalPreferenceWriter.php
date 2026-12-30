<?php

/**
 * Planninq Personal Preference Writer
 *
 * Saves the per-person view preferences a settings update can carry: the
 * running timer, the default project view and a board view.
 *
 * @category Service
 * @package  OCA\Planninq\Service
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

namespace OCA\Planninq\Service;

use OCP\IConfig;

/**
 * Writes the view preferences found in a personal settings update.
 *
 * Each preference is saved only when the update carries its key, so a partial
 * update leaves the others alone. A board view is saved only when it names its
 * project.
 *
 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-1.1
 */
class PersonalPreferenceWriter {

	/**
	 * The data key of a board view in a settings update.
	 *
	 * @var string
	 */
	public const BOARD_VIEW_KEY = 'board_view';

	/**
	 * Constructor.
	 *
	 * @param IConfig $config The Nextcloud config the preference stores write to.
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * Save every view preference the update carries for one person.
	 *
	 * @param string              $userId The user UID.
	 * @param array<string,mixed> $data   The settings update.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
	 */
	public function save(string $userId, array $data): void {
		if (array_key_exists(RunningTimerPreferenceService::KEY, $data) === true) {
			(new RunningTimerPreferenceService(config: $this->config))->save(userId: $userId, value: $data[RunningTimerPreferenceService::KEY]);
		}

		if (array_key_exists(DefaultViewPreferenceService::KEY, $data) === true) {
			(new DefaultViewPreferenceService(config: $this->config))->save(userId: $userId, value: $data[DefaultViewPreferenceService::KEY]);
		}

		$view = ($data[self::BOARD_VIEW_KEY] ?? null);
		if (is_array($view) === true && is_string($view['project'] ?? null) === true) {
			(new BoardViewPreferenceService(config: $this->config))->save(userId: $userId, projectId: $view['project'], view: $view);
		}
	}//end save()
}//end class
