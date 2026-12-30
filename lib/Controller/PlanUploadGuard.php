<?php

/**
 * Planninq PlanUploadGuard
 *
 * The check on an uploaded plan before the import reads it: a readable file
 * that arrived whole and stays within the size limit.
 *
 * @category Controller
 * @package  OCA\Planninq\Controller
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

namespace OCA\Planninq\Controller;

use OCA\Planninq\Exception\MsProjectImportException;
use OCA\Planninq\Service\MsProjectPlanParser;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Refuses an upload the plan import cannot read.
 *
 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.1
 */
final class PlanUploadGuard {

	/**
	 * Why an upload cannot be imported: 400 without a readable file, 422 above the size limit; null when it can.
	 *
	 * @param mixed $file The uploaded file as the request gives it.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.1
	 */
	public static function refusal(mixed $file): ?JSONResponse {
		if (self::isReadableUpload(file: $file) === false) {
			return new JSONResponse(['error' => 'Choose a file to import.', 'reason' => 'noFile'], Http::STATUS_BAD_REQUEST);
		}

		if ((int)($file['size'] ?? 0) > MsProjectPlanParser::MAX_BYTES) {
			return new JSONResponse(
				['error' => 'The file is larger than 10 MB.', 'reason' => MsProjectImportException::TOO_LARGE],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return null;
	}//end refusal()

	/**
	 * Whether the request holds an upload that arrived whole and can be read.
	 *
	 * @param mixed $file The uploaded file as the request gives it.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array $file
	 */
	private static function isReadableUpload(mixed $file): bool {
		return is_array($file) === true
			&& (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
			&& is_readable((string)($file['tmp_name'] ?? '')) === true;
	}//end isReadableUpload()
}//end class
