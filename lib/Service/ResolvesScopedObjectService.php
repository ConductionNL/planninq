<?php

/**
 * Planninq ResolvesScopedObjectService
 *
 * Resolves OpenRegister's ObjectService from the container, cleared of any
 * register or schema an earlier caller left on the shared instance.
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
 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-upsert-is-idempotent-by-source-and-occurrence-id-req-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * OpenRegister's ObjectService, cleared of an earlier caller's scope.
 *
 * The using class passes its own container, so a diff-scoped static analysis of
 * that class alone still sees the container read and finds no private member of
 * the class that only this trait would use.
 *
 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-upsert-is-idempotent-by-source-and-occurrence-id-req-002
 */
trait ResolvesScopedObjectService {

	/**
	 * Resolve OpenRegister's ObjectService, cleared of any earlier caller's scope.
	 *
	 * @param ContainerInterface $container The container that holds the ObjectService.
	 *
	 * @return object
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/changes/school-timetable-target/specs/school-timetable/spec.md#requirement-upsert-is-idempotent-by-source-and-occurrence-id-req-002
	 */
	private function objectService(ContainerInterface $container): object {
		// The FQCN as a string, so planninq carries no compile-time dependency on openregister (ADR-022).
		$serviceId = 'OCA\\OpenRegister\\Service\\ObjectService';

		try {
			$objectService = $container->get($serviceId);
		} catch (Throwable $e) {
			throw new RuntimeException('OpenRegister is not available.', 0, $e);
		}

		// The ObjectService is shared per request; drop any register or schema
		// an earlier caller left on it (openregister#2820, see TimelineController).
		if (method_exists($objectService, 'clearCurrents') === true) {
			$objectService->clearCurrents();
		}

		return $objectService;
	}//end objectService()
}//end trait
