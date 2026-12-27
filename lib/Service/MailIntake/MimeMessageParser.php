<?php

/**
 * Planninq MIME Message Parser
 *
 * Turns a raw RFC 5322 message into the parts the intake reads.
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
 * Reads a raw message: the headers the intake needs (decoded, addresses
 * lower-cased), the first plain-text and the first HTML body (decoded and in
 * UTF-8) and every other part as an attachment with its content.
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */
final class MimeMessageParser {

	/**
	 * Nested multiparts deeper than this are not read.
	 */
	private const MAX_DEPTH = 10;

	/**
	 * The bodies and attachments found so far in the message being parsed.
	 *
	 * @var array{text:?string,html:?string,attachments:array<int,array{name:string,mimeType:string,content:string}>}
	 */
	private array $parts = ['text' => null, 'html' => null, 'attachments' => []];

	/**
	 * Parse a message.
	 *
	 * @param string $uid The message's id in its folder.
	 * @param string $raw The message as the server sent it, or only its header block.
	 *
	 * @return IncomingMail
	 *
	 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
	 */
	public function parse(string $uid, string $raw): IncomingMail {
		[$headerBlock, $body] = self::splitHeaders(raw: $raw);
		$headers = self::parseHeaders(block: $headerBlock);

		$this->parts = ['text' => null, 'html' => null, 'attachments' => []];
		$this->walk(headers: $headers, body: $body, depth: 0);

		return new IncomingMail(uid: $uid, message: self::messageFields(headers: $headers, parts: $this->parts));
	}//end parse()

	/**
	 * The fields of the incoming mail, read from its headers and the parts found in the body.
	 *
	 * @param array<string,array<int,string>> $headers The parsed headers.
	 * @param array<string,mixed>             $parts   The text, html and attachments found.
	 *
	 * @return array<string,mixed>
	 */
	private static function messageFields(array $headers, array $parts): array {
		return [
			'messageId' => trim((string)(self::first(headers: $headers, name: 'message-id') ?? '')),
			'from' => (self::addresses(value: (string)(self::first(headers: $headers, name: 'from') ?? ''))[0] ?? ''),
			'to' => self::addresses(value: implode(',', ($headers['to'] ?? []))),
			'cc' => self::addresses(value: implode(',', ($headers['cc'] ?? []))),
			'subject' => self::decodeHeader(value: (string)(self::first(headers: $headers, name: 'subject') ?? '')),
			'textBody' => ($parts['text'] ?? ''),
			'htmlBody' => ($parts['html'] ?? ''),
			'authenticationResults' => self::first(headers: $headers, name: 'authentication-results'),
			'attachments' => $parts['attachments'],
		];
	}//end messageFields()

	/**
	 * The addresses in an address header, lower-cased, without display names.
	 *
	 * @param string $value The header value, e.g. `"Anna, VC" <Anna@Gemeente.nl>, jan@gemeente.nl`.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
	 */
	public static function addresses(string $value): array {
		// Quoted display names and comments may hold commas and @ signs.
		$value = (string)preg_replace('/"(?:[^"\\\\]|\\\\.)*"/', '', $value);
		$value = (string)preg_replace('/\((?:[^()\\\\]|\\\\.)*\)/', '', $value);

		$found = [];
		foreach (explode(',', $value) as $entry) {
			if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $entry, $match) === 1) {
				$found[] = $match[1];
				continue;
			}

			if (preg_match('/([^\s<>;:]+@[^\s<>;:]+)/', $entry, $match) === 1) {
				$found[] = $match[1];
			}
		}

		return array_values(array_unique(array_map(static fn (string $address): string => strtolower(trim($address)), $found)));
	}//end addresses()

	/**
	 * Decode a header that may hold RFC 2047 encoded words, into UTF-8.
	 *
	 * @param string $value The raw header value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
	 */
	public static function decodeHeader(string $value): string {
		$value = trim($value);
		if (str_contains($value, '=?') === false) {
			return (new MimeCharset())->utf8(text: $value, charset: 'utf-8');
		}

		// Whitespace between two encoded words is not part of the text (RFC 2047 section 6.2).
		$value   = (string)preg_replace('/(\?=)\s+(=\?)/', '$1$2', $value);
		$decoded = (string)preg_replace_callback(
			'/=\?([^?]+)\?([bBqQ])\?([^?]*)\?=/',
			static fn (array $word): string => self::decodeWord(word: $word),
			$value
		);

		return $decoded;
	}//end decodeHeader()

	/**
	 * Decode one RFC 2047 encoded word to UTF-8.
	 *
	 * @param array<int,string> $word The match: the whole word, its charset, its encoding and its text.
	 *
	 * @return string
	 */
	private static function decodeWord(array $word): string {
		$charset = (string)preg_replace('/\*.*$/', '', $word[1]);
		if (strtoupper($word[2]) === 'B') {
			return (new MimeCharset())->utf8(text: (string)base64_decode($word[3], false), charset: $charset);
		}

		return (new MimeCharset())->utf8(text: quoted_printable_decode(str_replace('_', ' ', $word[3])), charset: $charset);
	}//end decodeWord()

	/**
	 * Walk one part: a multipart is read part by part, a leaf becomes a body or an attachment.
	 *
	 * @param array<string,array<int,string>> $headers The part's headers.
	 * @param string                          $body    The part's body.
	 * @param int                             $depth   How deep in the tree.
	 *
	 * @return void
	 */
	private function walk(array $headers, string $body, int $depth): void {
		[$type, $params] = self::contentType(headers: $headers);

		if (str_starts_with($type, 'multipart/') === true) {
			$this->walkMultipart(body: $body, boundary: ($params['boundary'] ?? ''), depth: $depth);
			return;
		}

		$this->addLeaf(headers: $headers, body: $body);
	}//end walk()

	/**
	 * Walk the parts of a multipart body, unless it has no boundary or lies too deep.
	 *
	 * @param string $body     The multipart body.
	 * @param string $boundary The boundary.
	 * @param int    $depth    How deep the multipart lies.
	 *
	 * @return void
	 */
	private function walkMultipart(string $body, string $boundary, int $depth): void {
		if ($boundary === '' || $depth >= self::MAX_DEPTH) {
			return;
		}

		foreach (self::splitMultipart(body: $body, boundary: $boundary) as $part) {
			[$partHeaders, $partBody] = self::splitHeaders(raw: $part);
			$this->walk(headers: self::parseHeaders(block: $partHeaders), body: $partBody, depth: ($depth + 1));
		}
	}//end walkMultipart()

	/**
	 * Keep a leaf part as the text or html body when it is the first one, else as an attachment.
	 *
	 * @param array<string,array<int,string>> $headers The part's headers.
	 * @param string                          $body    The part's body.
	 *
	 * @return void
	 */
	private function addLeaf(array $headers, string $body): void {
		$leaf = self::readLeaf(headers: $headers, body: $body);

		$key = self::bodyKey(type: $leaf['type'], inline: ($leaf['disposition'] !== 'attachment' && $leaf['name'] === ''));
		if ($key !== null && $this->parts[$key] === null) {
			$text = (new MimeCharset())->utf8(text: $leaf['content'], charset: ($leaf['charset'] ?? 'us-ascii'));
			$this->parts[$key] = str_replace("\r\n", "\n", $text);
			return;
		}

		$this->addAttachment(leaf: $leaf);
	}//end addLeaf()

	/**
	 * A leaf part read: its type and charset, decoded content, disposition and decoded file name.
	 *
	 * @param array<string,array<int,string>> $headers The part's headers.
	 * @param string                          $body    The part's body.
	 *
	 * @return array{type:string,charset:string|null,content:string,disposition:string,name:string}
	 */
	private static function readLeaf(array $headers, string $body): array {
		[$type, $params] = self::contentType(headers: $headers);
		$encoding = strtolower(trim((string)(self::first(headers: $headers, name: 'content-transfer-encoding') ?? '')));
		$dispositionHeader = (string)(self::first(headers: $headers, name: 'content-disposition') ?? '');
		[$disposition, $dispositionParams] = (new MimeParameters())->split(value: $dispositionHeader);

		return [
			'type'        => $type,
			'charset'     => ($params['charset'] ?? null),
			'content'     => self::decodeBody(body: $body, encoding: $encoding),
			'disposition' => $disposition,
			'name'        => self::decodeHeader(value: ($dispositionParams['filename'] ?? ($params['name'] ?? ''))),
		];
	}//end readLeaf()

	/**
	 * Keep a leaf part as an attachment, named after its file name or, without one, its type and number.
	 *
	 * @param array{type:string,charset:string|null,content:string,disposition:string,name:string} $leaf The leaf part.
	 *
	 * @return void
	 */
	private function addAttachment(array $leaf): void {
		$name = $leaf['name'];
		if ($name === '') {
			$name = self::unnamed(type: $leaf['type'], number: (count($this->parts['attachments']) + 1));
		}

		$this->parts['attachments'][] = ['name' => basename(str_replace('\\', '/', $name)), 'mimeType' => $leaf['type'], 'content' => $leaf['content']];
	}//end addAttachment()

	/**
	 * The body a leaf part can be: `text` or `html` for an inline, unnamed text part, else null.
	 *
	 * @param string $type   The media type.
	 * @param bool   $inline Whether the part is inline and has no file name.
	 *
	 * @return string|null
	 */
	private static function bodyKey(string $type, bool $inline): ?string {
		if ($inline === false) {
			return null;
		}

		return match ($type) {
			'text/plain' => 'text',
			'text/html' => 'html',
			default => null,
		};
	}//end bodyKey()

	/**
	 * The name of an attachment that has none.
	 *
	 * @param string $type   The media type.
	 * @param int    $number The attachment's number in the message.
	 *
	 * @return string
	 */
	private static function unnamed(string $type, int $number): string {
		if ($type === 'message/rfc822') {
			return 'message.eml';
		}

		return 'attachment-'.$number;
	}//end unnamed()

	/**
	 * Split a message or part at its first empty line.
	 *
	 * @param string $raw The message or part.
	 *
	 * @return array{0:string,1:string} The header block and the body.
	 */
	private static function splitHeaders(string $raw): array {
		if (preg_match('/\r?\n\r?\n/', $raw, $match, PREG_OFFSET_CAPTURE) !== 1) {
			return [$raw, ''];
		}

		$offset = (int)$match[0][1];
		return [substr($raw, 0, $offset), substr($raw, ($offset + strlen($match[0][0])))];
	}//end splitHeaders()

	/**
	 * The headers of a block, by lower-cased name, in their order, unfolded.
	 *
	 * @param string $block The header block.
	 *
	 * @return array<string,array<int,string>>
	 */
	private static function parseHeaders(string $block): array {
		$unfolded = (string)preg_replace('/\r?\n[ \t]+/', ' ', $block);
		$headers  = [];
		foreach (self::lines(text: $unfolded) as $line) {
			$colon = strpos($line, ':');
			if ($colon === false || $colon === 0) {
				continue;
			}

			$headers[strtolower(trim(substr($line, 0, $colon)))][] = trim(substr($line, ($colon + 1)));
		}

		return $headers;
	}//end parseHeaders()

	/**
	 * The first value of a header, or null.
	 *
	 * @param array<string,array<int,string>> $headers The headers.
	 * @param string                          $name    The lower-cased name.
	 *
	 * @return string|null
	 */
	private static function first(array $headers, string $name): ?string {
		return ($headers[$name][0] ?? null);
	}//end first()

	/**
	 * The media type of a part, lower-cased, and its parameters; text/plain when absent.
	 *
	 * @param array<string,array<int,string>> $headers The part's headers.
	 *
	 * @return array{0:string,1:array<string,string>}
	 */
	private static function contentType(array $headers): array {
		[$type, $params] = (new MimeParameters())->split(value: (string)(self::first(headers: $headers, name: 'content-type') ?? ''));
		if (preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', $type) !== 1) {
			$type = 'text/plain';
		}

		return [$type, $params];
	}//end contentType()

	/**
	 * The parts of a multipart body, without preamble and epilogue.
	 *
	 * @param string $body     The multipart body.
	 * @param string $boundary The boundary.
	 *
	 * @return array<int,string>
	 */
	private static function splitMultipart(string $body, string $boundary): array {
		$parts   = [];
		$current = null;
		foreach (self::linesBeforeClose(body: $body, boundary: $boundary) as $line) {
			if (rtrim($line, " \t") === '--'.$boundary) {
				$parts   = self::closed(parts: $parts, current: $current);
				$current = [];
				continue;
			}

			if ($current !== null) {
				$current[] = $line;
			}
		}

		return self::closed(parts: $parts, current: $current);
	}//end splitMultipart()

	/**
	 * The lines of a multipart body up to its closing delimiter.
	 *
	 * @param string $body     The multipart body.
	 * @param string $boundary The boundary.
	 *
	 * @return array<int,string>
	 */
	private static function linesBeforeClose(string $body, string $boundary): array {
		$kept = [];
		foreach (self::lines(text: $body) as $line) {
			if (rtrim($line, " \t") === '--'.$boundary.'--') {
				break;
			}

			$kept[] = $line;
		}

		return $kept;
	}//end linesBeforeClose()

	/**
	 * The parts with the one being collected added, when there is one.
	 *
	 * @param array<int,string> $parts   The parts so far.
	 * @param array<int,string>|null $current The lines of the part being collected, null before the first delimiter.
	 *
	 * @return array<int,string>
	 */
	private static function closed(array $parts, ?array $current): array {
		if ($current !== null) {
			$parts[] = implode("\r\n", $current);
		}

		return $parts;
	}//end closed()

	/**
	 * Undo a Content-Transfer-Encoding.
	 *
	 * @param string $body     The encoded body.
	 * @param string $encoding The lower-cased encoding.
	 *
	 * @return string
	 */
	private static function decodeBody(string $body, string $encoding): string {
		if ($encoding === 'base64') {
			return (string)base64_decode((string)preg_replace('/[^A-Za-z0-9+\/=]/', '', $body), false);
		}

		if ($encoding === 'quoted-printable') {
			return quoted_printable_decode($body);
		}

		return $body;
	}//end decodeBody()

	/**
	 * The lines of a text, without their line endings.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int,string>
	 */
	private static function lines(string $text): array {
		$lines = preg_split('/\r?\n/', $text);
		if ($lines === false) {
			return [];
		}

		return $lines;
	}//end lines()
}//end class
