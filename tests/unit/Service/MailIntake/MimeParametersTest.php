<?php

/**
 * Unit tests for MimeParameters: splitting a header value into its main value and parameters.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service\MailIntake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service\MailIntake;

use OCA\Planninq\Service\MailIntake\MimeParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MimeParameters::class)]
#[UsesClass(\OCA\Planninq\Service\MailIntake\MimeCharset::class)]
class MimeParametersTest extends TestCase {

	/**
	 * Only semicolons outside quotes split; a quoted value loses its quotes.
	 *
	 * @return void
	 */
	public function testASemicolonInsideQuotesDoesNotSplit(): void {
		$this->assertSame(
			expected: ['attachment', ['filename' => 'notulen; concept.pdf', 'size' => '12']],
			actual: (new MimeParameters())->split(value: 'Attachment; filename="notulen; concept.pdf"; size=12')
		);
	}//end testASemicolonInsideQuotesDoesNotSplit()

	/**
	 * An escaped quote inside a quoted value neither ends it nor survives the unquoting.
	 *
	 * @return void
	 */
	public function testAnEscapedQuoteKeepsTheValueOpen(): void {
		$this->assertSame(
			expected: ['text/plain', ['name' => 'a "b"; c', 'charset' => 'utf-8']],
			actual: (new MimeParameters())->split(value: 'text/plain; name="a \"b\"; c"; charset=utf-8')
		);
	}//end testAnEscapedQuoteKeepsTheValueOpen()

	/**
	 * An unterminated quote runs to the end of the value, so nothing after it splits.
	 *
	 * @return void
	 */
	public function testAnUnterminatedQuoteRunsToTheEnd(): void {
		$this->assertSame(
			expected: ['text/plain', ['name' => '"a; b=c']],
			actual: (new MimeParameters())->split(value: 'text/plain; name="a; b=c')
		);
	}//end testAnUnterminatedQuoteRunsToTheEnd()

	/**
	 * A backslash outside quotes is an ordinary character and does not protect a semicolon.
	 *
	 * @return void
	 */
	public function testABackslashOutsideQuotesIsLiteral(): void {
		$this->assertSame(
			expected: ['x', ['a' => 'b\\', 'c' => 'd']],
			actual: (new MimeParameters())->split(value: 'X; a=b\\; c=d')
		);
	}//end testABackslashOutsideQuotesIsLiteral()

	/**
	 * RFC 2231 continued and encoded sections are joined and decoded.
	 *
	 * @return void
	 */
	public function testExtendedSectionsAreJoinedAndDecoded(): void {
		$this->assertSame(
			expected: ['attachment', ['filename' => 'café menu.pdf']],
			actual: (new MimeParameters())->split(value: "attachment; filename*0*=utf-8''caf%C3%A9%20; filename*1=menu.pdf")
		);
	}//end testExtendedSectionsAreJoinedAndDecoded()
}//end class
