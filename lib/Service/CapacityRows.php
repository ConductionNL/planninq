<?php

/**
 * Planninq CapacityRows
 *
 * Reads rows of the planninq register with the caller's own read rights.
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
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;

/**
 * Rows of one schema as plain arrays, read through the OpenRegister object service.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityRows
{
    /**
     * The register the projects and tasks live in.
     */
    private const REGISTER = 'planninq';

    /**
     * The most rows read per schema in one report.
     */
    public const MAX_ROWS = 5000;

    /**
     * @param object $service The OpenRegister ObjectService.
     */
    public function __construct(private readonly object $service)
    {
    }//end __construct()

    /**
     * The rows of a schema that match the filters; what the caller may not read is left out.
     *
     * @param string               $schema  `project` or `task`.
     * @param array<string, mixed> $filters The filters.
     *
     * @return array<int, array<string, mixed>>
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function read(string $schema, array $filters): array
    {
        $results = $this->service->searchObjectsBySlug(
            target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
            filters: array_merge($filters, ['_limit' => self::MAX_ROWS]),
            _rbac: true
        );
        $plain = array_map([$this, 'plain'], $this->listOf(results: $results));
        return array_values(array_filter($plain, 'is_array'));
    }//end read()

    /**
     * @param mixed $results The search answer: a list, or an envelope with `results`.
     *
     * @return array<int, mixed>
     */
    private function listOf(mixed $results): array
    {
        if (is_array($results) === true && array_key_exists('results', $results) === true) {
            return (array) $results['results'];
        }

        return (array) $results;
    }//end listOf()

    /**
     * @param mixed $result One search result.
     *
     * @return array<string, mixed>|null
     */
    private function plain(mixed $result): ?array
    {
        if (is_object($result) === true && is_callable([$result, 'jsonSerialize']) === true) {
            $result = $result->jsonSerialize();
        }

        if (is_array($result) === false) {
            return null;
        }

        return $this->withId(row: $result);
    }//end plain()

    /**
     * @param array<string, mixed> $row A result.
     *
     * @return array<string, mixed> The row, with `id` taken from `@self` when missing.
     */
    private function withId(array $row): array
    {
        if (isset($row['id']) === false && isset($row['@self']['id']) === true) {
            $row['id'] = $row['@self']['id'];
        }

        return $row;
    }//end withId()
}//end class
