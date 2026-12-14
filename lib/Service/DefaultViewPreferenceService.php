<?php

/**
 * Planninq Default View Preference Service
 *
 * The view a project opens in for one person: the board, the list or the week.
 * A link that names a view still opens that view; this only decides the view of
 * a project opened without one.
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

use OCA\Planninq\Kernel\AppIdentity;
use OCP\IConfig;

/**
 * Stores each person's default project view as one user value.
 *
 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
 */
class DefaultViewPreferenceService {

	/**
	 * The user value holding the default view.
	 *
	 * @var string
	 */
	public const KEY = 'default_view';

	/**
	 * The views a project can open in; the first is the default.
	 *
	 * @var string[]
	 */
	public const VIEWS = ['board', 'list', 'week'];

	/**
	 * Constructor.
	 *
	 * @param IConfig $config Per-user values.
	 */
	public function __construct(
		private IConfig $config,
	) {
	}//end __construct()

	/**
	 * A person's default view; an unset or unknown value reads as the board.
	 *
	 * @param string $userId The user UID.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	public function get(string $userId): string {
		$value = (string)$this->config->getUserValue($userId, AppIdentity::APP_ID, self::KEY, '');
		if (in_array($value, self::VIEWS, true) === true) {
			return $value;
		}

		return self::VIEWS[0];
	}//end get()

	/**
	 * Store a person's default view. An unknown view is refused and leaves the
	 * stored value as it was.
	 *
	 * @param string $userId The user UID.
	 * @param mixed  $value  `board`, `list` or `week`.
	 *
	 * @return bool True when stored, false when refused.
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
	 */
	public function save(string $userId, mixed $value): bool {
		if (is_string($value) === false || in_array($value, self::VIEWS, true) === false) {
			return false;
		}

		$this->config->setUserValue($userId, AppIdentity::APP_ID, self::KEY, $value);
		return true;
	}//end save()
}//end class
