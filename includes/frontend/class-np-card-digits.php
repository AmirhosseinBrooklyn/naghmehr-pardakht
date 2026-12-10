<?php
/**
 * Bank-card style number rendering: digits drawn as separated (broken) stroke segments,
 * reminiscent of embossed card numbers. Pure SVG, so it never depends on the page font
 * and needs no third-party font file.
 *
 * @package NaghmehPardakht
 */

defined( 'ABSPATH' ) || exit;

class NP_Card_Digits {

	const W       = 12;   // Glyph width.
	const H       = 22;   // Glyph height.
	const GAP     = 1.9;  // Break between segments.
	const ADVANCE = 17;   // Horizontal step per character.
	const SPACE   = 11;   // Extra space between groups.

	private static function segments() {
		$w = self::W;
		$h = self::H;
		$g = self::GAP;
		$m = $h / 2;
		return array(
			'a' => array( $g, 0, $w - $g, 0 ),
			'b' => array( $w, $g, $w, $m - $g ),
			'c' => array( $w, $m + $g, $w, $h - $g ),
			'd' => array( $g, $h, $w - $g, $h ),
			'e' => array( 0, $m + $g, 0, $h - $g ),
			'f' => array( 0, $g, 0, $m - $g ),
			'g' => array( $g, $m, $w - $g, $m ),
		);
	}

	private static function map() {
		return array(
			'0' => 'abcdef',
			'1' => 'bc',
			'2' => 'abged',
			'3' => 'abgcd',
			'4' => 'fgbc',
			'5' => 'afgcd',
			'6' => 'afgedc',
			'7' => 'abc',
			'8' => 'abcdefg',
			'9' => 'abcdfg',
		);
	}

	/** Segment strokes for the letters an IBAN needs (I, R), in the same cell as a digit. */
	private static function letters() {
		$w = self::W;
		$h = self::H;
		$g = self::GAP;
		$m = $h / 2;
		$c = $w / 2;
		return array(
			'I' => array( array( $c - 3.5, 0, $c + 3.5, 0 ), array( $c, $g, $c, $m - $g ), array( $c, $m + $g, $c, $h - $g ), array( $c - 3.5, $h, $c + 3.5, $h ) ),
			'R' => array( array( $g, 0, $w - $g, 0 ), array( 0, $g, 0, $m - $g ), array( $w, $g, $w, $m - $g ), array( $g, $m, $w - $g, $m ), array( 0, $m + $g, 0, $h - $g ), array( $c + 0.5, $m + $g, $w, $h - $g ) ),
		);
	}

	/**
	 * @param string $text Digits, letters and spaces (spaces separate groups).
	 */
	public static function svg( $text, $label = '' ) {
		$text  = (string) $text;
		$segs  = self::segments();
		$map   = self::map();
		$x     = 2.0;
		$paths = '';
		$texts = '';
		$len   = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			if ( ' ' === $ch ) {
				$x += self::SPACE;
				continue;
			}
			if ( isset( self::letters()[ $ch ] ) ) {
				// Letters (IR of an IBAN) drawn with the same strokes as the digits: same size, weight and style.
				$d = '';
				foreach ( self::letters()[ $ch ] as $l ) {
					$d .= sprintf( 'M%.1f %.1fL%.1f %.1f', $x + $l[0] + 1, $l[1] + 2, $x + $l[2] + 1, $l[3] + 2 );
				}
				$paths .= '<path d="' . $d . '"/>';
			} elseif ( isset( $map[ $ch ] ) ) {
				$d  = '';
				$ox = '1' === $ch ? $x - self::W / 2 : $x; // Centre the narrow "1" in its cell.
				foreach ( str_split( $map[ $ch ] ) as $s ) {
					list( $x1, $y1, $x2, $y2 ) = $segs[ $s ];
					// Upright (no slant), every glyph in an equal-width cell like tabular figures.
					$d .= sprintf( 'M%.1f %.1fL%.1f %.1f', $ox + $x1 + 1, $y1 + 2, $ox + $x2 + 1, $y2 + 2 );
				}
				$paths .= '<path d="' . $d . '"/>';
			} else {
				$texts .= sprintf( '<text x="%.1f" y="%.1f">%s</text>', $x + self::W / 2, self::H + 1.5, esc_html( $ch ) );
			}
			$x += self::ADVANCE;
		}
		$width = $x - self::ADVANCE + self::W + 6;
		return sprintf(
			'<svg class="np-digits" viewBox="0 0 %1$.1f %2$d" role="img" aria-label="%3$s" focusable="false"><g fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round">%4$s</g><g class="np-digits__txt" fill="currentColor" text-anchor="middle" font-size="20" font-weight="700" font-family="ui-monospace,Menlo,Consolas,monospace">%5$s</g></svg>',
			$width,
			self::H + 4,
			esc_attr( $label ? $label : str_replace( ' ', '', $text ) ),
			$paths,
			$texts
		);
	}
}
