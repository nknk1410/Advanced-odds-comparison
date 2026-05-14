<?php
/**
 * Odds conversion utilities.
 *
 * @package Advanced_Odds_Comparison
 */

namespace Advanced_Odds_Comparison;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts decimal odds to fractional or American display formats.
 */
class Odds_Converter {
	/**
	 * Converts decimal odds into the requested format.
	 *
	 * @param float|int|string $decimal_odds Decimal odds.
	 * @param string           $format decimal, fractional, or american.
	 * @return string
	 */
	public static function convert( $decimal_odds, $format ) {
		$decimal = max( 1.01, (float) $decimal_odds );

		switch ( $format ) {
			case 'fractional':
				return self::to_fractional( $decimal );
			case 'american':
				return self::to_american( $decimal );
			case 'decimal':
			default:
				return number_format_i18n( $decimal, 2 );
		}
	}

	/**
	 * Converts decimal odds to fractional odds.
	 *
	 * @param float $decimal Decimal odds.
	 * @return string
	 */
	private static function to_fractional( $decimal ) {
		$value       = $decimal - 1;
		$precision   = 100;
		$numerator   = (int) round( $value * $precision );
		$denominator = $precision;
		$gcd         = self::greatest_common_divisor( $numerator, $denominator );

		return ( $numerator / $gcd ) . '/' . ( $denominator / $gcd );
	}

	/**
	 * Converts decimal odds to American odds.
	 *
	 * @param float $decimal Decimal odds.
	 * @return string
	 */
	private static function to_american( $decimal ) {
		if ( $decimal >= 2 ) {
			return '+' . (int) round( ( $decimal - 1 ) * 100 );
		}

		return (string) (int) round( -100 / ( $decimal - 1 ) );
	}

	/**
	 * Calculates the greatest common divisor.
	 *
	 * @param int $a First number.
	 * @param int $b Second number.
	 * @return int
	 */
	private static function greatest_common_divisor( $a, $b ) {
		while ( 0 !== $b ) {
			$temp = $b;
			$b    = $a % $b;
			$a    = $temp;
		}

		return max( 1, absint( $a ) );
	}
}
