/*!
 * The task statuses that count as closed. The capacity counts themselves are
 * added up on the server (lib/Service/CapacityTally.php).
 *
 * SPDX-FileCopyrightText: 2026 Planninq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/capacity-planning-resource/spec.md
 */

/** Task statuses that count as "closed" (not open work). */
export const CLOSED_STATUSES = ['done', 'cancelled']
