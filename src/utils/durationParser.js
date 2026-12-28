/*!
 * Duration parsing/formatting helpers for the time-tracking MVP.
 *
 * The estimate input accepts the natural formats named in
 * openspec/specs/time-tracking/spec.md ("2h 30m", "150m", "1.5h", "90", "2h") and
 * stores an integer number of minutes. `formatDuration` is the inverse used to
 * render a stored minute count back to a human-readable string on the task
 * card, task detail and timesheet.
 *
 * SPDX-FileCopyrightText: 2026 Planninq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/time-tracking/spec.md
 */

const NUM = '(\\d+(?:\\.\\d+)?)'

// Accepted forms, tried in order: "<h>h <m>m", "<h>h", "<m>m", bare minutes.
const DURATION_FORMS = [
	[new RegExp(`^${NUM}\\s*h\\s*${NUM}\\s*m$`), (m) => parseFloat(m[1]) * 60 + parseFloat(m[2])],
	[new RegExp(`^${NUM}\\s*h$`), (m) => parseFloat(m[1]) * 60],
	[new RegExp(`^${NUM}\\s*m$`), (m) => parseFloat(m[1])],
	[new RegExp(`^${NUM}$`), (m) => parseFloat(m[1])],
]

/**
 * Parse a human-entered duration to an integer number of minutes.
 *
 * Accepted forms (case-insensitive, surrounding whitespace ignored):
 *   - "2h 30m" / "2h30m"  → hours + minutes
 *   - "2h" / "1.5h"       → hours (fractional allowed)
 *   - "150m" / "30 m"     → minutes
 *   - "90"                → a bare number is interpreted as minutes
 *
 * Unparseable, zero or negative input returns `null` (the caller shows an
 * inline validation error and does not persist).
 *
 * @param {string|number} raw The raw user input.
 * @return {number|null} Whole minutes (> 0), or null when invalid.
 *
 * @spec openspec/specs/time-tracking/spec.md
 */
export function parseDuration(raw) {
	if (raw === null || raw === undefined) {
		return null
	}
	const s = String(raw).trim().toLowerCase()
	if (s === '') {
		return null
	}
	return toWholeMinutes(rawMinutes(s))
}

/**
 * Convert one trimmed, lower-cased input to (possibly fractional) minutes.
 *
 * @param {string} s Trimmed lower-case input.
 * @return {number|null} Minutes, or null when no accepted form matches.
 */
function rawMinutes(s) {
	for (const [pattern, toMinutes] of DURATION_FORMS) {
		const match = s.match(pattern)
		if (match) {
			return toMinutes(match)
		}
	}
	return null
}

/**
 * Round to whole minutes; reject non-finite and non-positive values.
 *
 * @param {number|null} minutes Raw minutes.
 * @return {number|null} Whole minutes (> 0), or null.
 */
function toWholeMinutes(minutes) {
	if (minutes === null || !Number.isFinite(minutes)) {
		return null
	}
	const whole = Math.round(minutes)
	return whole > 0 ? whole : null
}

/**
 * Format an integer number of minutes as a human-readable duration.
 *
 *   90  → "1h 30m"
 *   120 → "2h"
 *   45  → "45m"
 *   0   → "0m"
 *
 * @param {number} minutes Whole minutes (non-negative).
 * @return {string} Human-readable duration.
 *
 * @spec openspec/specs/time-tracking/spec.md
 */
export function formatDuration(minutes) {
	const total = Math.max(0, Math.round(Number(minutes) || 0))
	const h = Math.floor(total / 60)
	const m = total % 60
	if (h > 0 && m > 0) {
		return `${h}h ${m}m`
	}
	if (h > 0) {
		return `${h}h`
	}
	return `${m}m`
}
