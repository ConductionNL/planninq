<?php

/**
 * Planninq MIME Parameters
 *
 * The `; name=value` parameters of a MIME header value.
 *
 * @category Service
 * @package  OCA\Planninq\Service\MailIntake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Planninq\Service\MailIntake;

/**
 * Reads a header value such as Content-Type or Content-Disposition into its
 * main value and its parameters, joining and decoding RFC 2231 sections.
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */
final class MimeParameters {

	/**
	 * A value with `; name=value` parameters, such as Content-Type or Content-Disposition.
	 * RFC 2231 extended and continued parameters are joined and decoded.
	 *
	 * @param string $value The header value.
	 *
	 * @return array{0:string,1:array<string,string>} The lower-cased value and the parameters by lower-cased name.
	 *
	 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
	 */
	public function split(string $value): array {
		$pieces = self::splitParameters(value: $value);
		$main   = strtolower(trim((string)array_shift($pieces)));

		[$plain, $extended] = self::sortParameters(pieces: $pieces);

		return [$main, array_replace($plain, self::joinExtended(extended: $extended))];
	}//end split()

	/**
	 * Sort the `name=value` pieces into plain parameters and RFC 2231 extended or continued ones.
	 *
	 * @param array<int,string> $pieces The pieces after the main value.
	 *
	 * @return array{0:array<string,string>,1:array<string,array<int,array{value:string,encoded:bool}>>} Plain parameters, extended sections.
	 */
	private static function sortParameters(array $pieces): array {
		$plain    = [];
		$extended = [];
		foreach (array_filter(array_map(self::parameter(...), $pieces)) as [$name, $raw]) {
			$section = self::extendedSection(name: $name, raw: $raw);
			if ($section !== null) {
				$extended[$section[0]][$section[1]] = $section[2];
				continue;
			}

			$plain[$name] = $raw;
		}

		return [$plain, $extended];
	}//end sortParameters()

	/**
	 * The name, section number and section of an RFC 2231 extended or continued parameter, null for a plain one.
	 *
	 * @param string $name The lower-cased parameter name.
	 * @param string $raw  The unquoted value.
	 *
	 * @return array{0:string,1:int,2:array{value:string,encoded:bool}}|null
	 */
	private static function extendedSection(string $name, string $raw): ?array {
		// The pattern requires the `*`, so only an extended or continued name matches.
		if (preg_match('/^([^*]+)\*(?:(\d+)\*?|)$/', $name, $match) !== 1) {
			return null;
		}

		return [$match[1], (int)($match[2] ?? 0), ['value' => $raw, 'encoded' => str_ends_with($name, '*')]];
	}//end extendedSection()

	/**
	 * Join the sections of every extended parameter into one decoded value per name.
	 *
	 * @param array<string,array<int,array{value:string,encoded:bool}>> $extended The sections by name.
	 *
	 * @return array<string,string>
	 */
	private static function joinExtended(array $extended): array {
		$joined = [];
		foreach ($extended as $name => $sections) {
			ksort($sections);
			$joined[$name] = self::rfc2231(sections: $sections);
		}

		return $joined;
	}//end joinExtended()

	/**
	 * One `name=value` piece: the lower-cased name and the unquoted value, or null without `=`.
	 *
	 * @param string $piece The piece.
	 *
	 * @return array{0:string,1:string}|null
	 */
	private static function parameter(string $piece): ?array {
		$equals = strpos($piece, '=');
		if ($equals === false) {
			return null;
		}

		$name = strtolower(trim(substr($piece, 0, $equals)));
		return [$name, self::unquote(value: trim(substr($piece, ($equals + 1))))];
	}//end parameter()

	/**
	 * A quoted-string without its quotes and backslash escapes; any other value as it is.
	 *
	 * @param string $value The parameter value.
	 *
	 * @return string
	 */
	private static function unquote(string $value): string {
		if (strlen($value) < 2 || $value[0] !== '"' || substr($value, -1) !== '"') {
			return $value;
		}

		return (string)preg_replace('/\\\\(.)/s', '$1', substr($value, 1, -1));
	}//end unquote()

	/**
	 * Split a header value at the semicolons outside quotes.
	 *
	 * @param string $value The header value.
	 *
	 * @return array<int,string>
	 */
	private static function splitParameters(string $value): array {
		$pieces  = [];
		$current = '';
		$quoted  = false;
		$length  = strlen($value);
		for ($i = 0; $i < $length; $i++) {
			$char = $value[$i];
			if ($char === '\\' && $quoted === true && $i + 1 < $length) {
				$current .= $char.$value[++$i];
				continue;
			}

			if ($char === '"') {
				$quoted = !$quoted;
			}

			if ($char === ';' && $quoted === false) {
				$pieces[] = $current;
				$current  = '';
				continue;
			}

			$current .= $char;
		}

		$pieces[] = $current;
		return $pieces;
	}//end splitParameters()

	/**
	 * Join RFC 2231 sections into one UTF-8 value.
	 *
	 * @param array<int,array{value:string,encoded:bool}> $sections The sections in order.
	 *
	 * @return string
	 */
	private static function rfc2231(array $sections): string {
		$charset = 'us-ascii';
		$text    = '';
		$first   = true;
		foreach ($sections as $section) {
			$value = $section['value'];
			if ($section['encoded'] === true) {
				[$named, $value] = self::charsetPrefixed(value: $value, first: $first);
				$charset         = ($named ?? $charset);
				$value = rawurldecode($value);
			}

			$text .= $value;
			$first = false;
		}

		return (new MimeCharset())->utf8(text: $text, charset: $charset);
	}//end rfc2231()

	/**
	 * Strip the `charset'language'` prefix of the first encoded RFC 2231 section.
	 *
	 * @param string $value The section's value.
	 * @param bool   $first Whether it is the first section.
	 *
	 * @return array{0:?string,1:string} The charset the prefix names (null when none) and the value without it.
	 */
	private static function charsetPrefixed(string $value, bool $first): array {
		if ($first === false || preg_match("/^([^']*)'[^']*'(.*)$/s", $value, $match) !== 1) {
			return [null, $value];
		}

		if ($match[1] === '') {
			return [null, $match[2]];
		}

		return [$match[1], $match[2]];
	}//end charsetPrefixed()
}//end class
