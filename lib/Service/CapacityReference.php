<?php

/**
 * Planninq CapacityReference
 *
 * Reads the id out of a reference to another object.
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

/**
 * A reference is stored as a plain id or as an object that carries one.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
 */
final class CapacityReference
{
    /**
     * The id a reference holds.
     *
     * @param mixed $value The reference.
     *
     * @return string The id, or ''.
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    public function idOf(mixed $value): string
    {
        if (is_array($value) === true) {
            return (string) ($value['id'] ?? ($value['@self']['id'] ?? ''));
        }

        if (is_string($value) === true) {
            return $value;
        }

        return '';
    }//end idOf()
}//end class
