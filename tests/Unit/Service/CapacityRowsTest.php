<?php

/**
 * How the capacity rows reader returns plain rows and reads with the caller's rights.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\CapacityRows;
use PHPUnit\Framework\TestCase;

class CapacityRowsTest extends TestCase
{
    public function testResultsAreReadWithTheCallersRightsAndFlattenedToRows(): void
    {
        $service = new class {
            /** @var array<int, mixed> */
            public array $seen = [];

            public function searchObjectsBySlug(object $target, array $filters, bool $_rbac = false): array
            {
                $this->seen = [$target->register, $target->schema, $filters, $_rbac];
                $object     = new class {
                    public function jsonSerialize(): array
                    {
                        return ['@self' => ['id' => 'p2'], 'title' => 'Website'];
                    }
                };
                return ['results' => [['id' => 'p1'], $object, 'junk']];
            }
        };

        $rows = (new CapacityRows($service))->read('project', ['status' => 'active']);

        $this->assertSame(['planninq', 'project', ['status' => 'active', '_limit' => CapacityRows::MAX_ROWS], true], $service->seen);
        $this->assertSame([['id' => 'p1'], ['@self' => ['id' => 'p2'], 'title' => 'Website', 'id' => 'p2']], $rows);
    }

    public function testABareListIsAcceptedToo(): void
    {
        $service = new class {
            public function searchObjectsBySlug(object $target, array $filters, bool $_rbac = false): array
            {
                return [['id' => 't1']];
            }
        };

        $this->assertSame([['id' => 't1']], (new CapacityRows($service))->read('task', []));
    }
}
