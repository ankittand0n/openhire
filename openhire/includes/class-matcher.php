<?php
/**
 * Deterministic, zero-AI ATS Keyword Matcher & Candidate Ranking engine.
 *
 * Scores candidate resumes against a vacancy's explicit keywords,
 * required qualifications, job description, and minimum experience.
 * Every score is explainable with matched/missing keyword chips.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Matcher {

	/**
	 * Common English & resume filler words ignored during auto-keyword extraction.
	 *
	 * @return array<string, bool>
	 */
	private static function stopwords() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}

		$words = array(
			'a', 'an', 'the', 'and', 'or', 'but', 'if', 'then', 'else', 'when', 'at', 'by', 'for', 'with',
			'about', 'against', 'between', 'into', 'through', 'during', 'before', 'after', 'above', 'below',
			'to', 'from', 'up', 'down', 'in', 'out', 'on', 'off', 'over', 'under', 'again', 'further', 'once',
			'here', 'there', 'where', 'why', 'how', 'all', 'any', 'both', 'each', 'few', 'more', 'most',
			'other', 'some', 'such', 'no', 'nor', 'not', 'only', 'own', 'same', 'so', 'than', 'too', 'very',
			'can', 'will', 'just', 'should', 'now', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
			'have', 'has', 'had', 'do', 'does', 'did', 'would', 'could', 'shall', 'may', 'might', 'must',
			'our', 'your', 'their', 'his', 'her', 'its', 'this', 'that', 'these', 'those', 'who', 'whom',
			'which', 'what', 'we', 'you', 'they', 'them', 'as', 'of', 'it', 'us', 'me', 'my',
			// Generic job-posting words that add noise rather than signal.
			'role', 'position', 'job', 'candidate', 'applicant', 'looking', 'seeking', 'join', 'team',
			'work', 'working', 'works', 'strong', 'good', 'great', 'excellent', 'ability', 'abilities',
			'skills', 'skill', 'required', 'preferred', 'preferred', 'minimum', 'must', 'plus', 'years',
			'year', 'yrs', 'yr', 'experience', 'experienced', 'responsibilities', 'responsibility',
			'duties', 'including', 'include', 'manage', 'ensure', 'maintain', 'support', 'across',
			'related', 'relevant', 'degree', 'bachelor', 'bachelors', 'master', 'masters', 'graduate',
			'equivalent', 'knowledge', 'hands', 'proven', 'familiarity', 'understanding', 'proficiency',
			'proficient', 'fluent', 'written', 'verbal', 'communication', 'interpersonal', 'problem',
			'solving', 'time', 'detail', 'oriented', 'fast', 'paced', 'environment', 'company',
			'organisation', 'organization', 'campus', 'branch', 'full', 'part', 'contract', 'remote',
			'onsite', 'hybrid', 'salary', 'apply', 'resume', 'cv', 'using', 'based', 'daily', 'help',
			'new', 'well', 'also', 'via', 'etc', 'like', 'need', 'needs', 'make', 'key', 'day',
		);

		$map = array_fill_keys( $words, true );
		return $map;
	}

	/**
	 * Score a candidate application against a vacancy object.
	 *
	 * @param object $job Vacancy DB row (or stdClass).
	 * @param string $resume_text Extracted resume text.
	 * @param array  $meta Optional extra candidate fields (qualification, experience_years, current_org).
	 * @return array<string, mixed>
	 */
	public static function score( $job, $resume_text, $meta = array() ) {
		$combined_text = trim(
			implode(
				"\n",
				array_filter(
					array(
						(string) $resume_text,
						isset( $meta['qualification'] ) ? (string) $meta['qualification'] : '',
						isset( $meta['current_org'] ) ? (string) $meta['current_org'] : '',
						isset( $meta['cover_note'] ) ? (string) $meta['cover_note'] : '',
					)
				)
			)
		);

		$has_text = strlen( trim( (string) $resume_text ) ) >= 20 || strlen( $combined_text ) >= 30;
		$norm_cv  = self::normalize_for_match( $combined_text );

		// 1. Explicit priority keywords (HR-curated comma/newline list).
		$explicit_kws = self::parse_explicit_keywords( isset( $job->keywords ) ? (string) $job->keywords : '' );

		// 2. Qualifications keywords.
		$qual_kws = self::extract_keywords_from_text( isset( $job->qualifications ) ? (string) $job->qualifications : '', 12 );

		// 3. Role title / subject / JD keywords.
		$jd_source = implode(
			' ',
			array(
				isset( $job->title ) ? (string) $job->title : '',
				isset( $job->subject ) ? (string) $job->subject : '',
				isset( $job->description ) ? (string) $job->description : '',
			)
		);
		$jd_kws = self::extract_keywords_from_text( $jd_source, 16 );

		// Deduplicate across buckets so explicit > qual > jd.
		$seen_norm = array();
		$explicit_kws = self::dedupe_keywords( $explicit_kws, $seen_norm );
		$qual_kws     = self::dedupe_keywords( $qual_kws, $seen_norm );
		$jd_kws       = self::dedupe_keywords( $jd_kws, $seen_norm );

		// Evaluate matches.
		$exp_hit = self::evaluate_keywords( $explicit_kws, $norm_cv );
		$q_hit   = self::evaluate_keywords( $qual_kws, $norm_cv );
		$jd_hit  = self::evaluate_keywords( $jd_kws, $norm_cv );

		// 4. Experience score.
		$req_exp  = self::parse_years_number( isset( $job->experience_min ) ? (string) $job->experience_min : '' );
		$cand_exp = self::parse_years_number( isset( $meta['experience_years'] ) ? (string) $meta['experience_years'] : '' );
		if ( null === $cand_exp && '' !== $resume_text ) {
			$cand_exp = self::parse_years_number( self::sniff_experience_from_text( (string) $resume_text ) );
		}

		$exp_score = 1.0;
		$exp_note  = '';
		if ( null !== $req_exp && $req_exp > 0 ) {
			if ( null === $cand_exp ) {
				$exp_score = 0.25;
				$exp_note  = sprintf( 'Exp not detected (min %s+ yrs)', self::fmt_num( $req_exp ) );
			} elseif ( $cand_exp >= $req_exp ) {
				$exp_score = 1.0;
				$exp_note  = sprintf( '%s yrs vs %s+ yrs req', self::fmt_num( $cand_exp ), self::fmt_num( $req_exp ) );
			} else {
				$exp_score = max( 0.0, $cand_exp / $req_exp );
				$exp_note  = sprintf( '%s yrs vs %s+ yrs req (below)', self::fmt_num( $cand_exp ), self::fmt_num( $req_exp ) );
			}
		} elseif ( null !== $cand_exp ) {
			$exp_note = sprintf( '%s yrs exp', self::fmt_num( $cand_exp ) );
		}

		// Determine weights dynamically based on which buckets have terms.
		$weights = array();
		if ( ! empty( $explicit_kws ) ) {
			$weights['explicit'] = 0.55;
			$weights['qual']     = ! empty( $qual_kws ) ? 0.25 : 0.0;
			$weights['jd']       = ! empty( $jd_kws ) ? 0.15 : 0.0;
			$weights['exp']      = 0.05;
		} else {
			$weights['explicit'] = 0.0;
			$weights['qual']     = ! empty( $qual_kws ) ? 0.40 : 0.0;
			$weights['jd']       = ! empty( $jd_kws ) ? 0.50 : 0.0;
			$weights['exp']      = ( null !== $req_exp && $req_exp > 0 ) ? 0.10 : 0.0;
		}

		$total_weight = array_sum( $weights );
		if ( ! $has_text ) {
			$pct = 0;
		} elseif ( $total_weight <= 0 ) {
			$pct = 0;
		} else {
			$weighted = ( $weights['explicit'] * $exp_hit['ratio'] )
				+ ( $weights['qual'] * $q_hit['ratio'] )
				+ ( $weights['jd'] * $jd_hit['ratio'] )
				+ ( $weights['exp'] * $exp_score );
			$pct      = (int) round( ( $weighted / $total_weight ) * 100 );
			$pct      = max( 0, min( 100, $pct ) );
		}

		$matched = array_values( array_unique( array_merge( $exp_hit['matched'], $q_hit['matched'], $jd_hit['matched'] ) ) );
		$missing = array_values( array_unique( array_merge( $exp_hit['missing'], $q_hit['missing'], $jd_hit['missing'] ) ) );

		return array(
			'score'    => $pct,
			'tier'     => self::tier_for_score( $pct, $has_text ),
			'matched'  => array_slice( $matched, 0, 25 ),
			'missing'  => array_slice( $missing, 0, 25 ),
			'exp_note' => $exp_note,
			'has_text' => $has_text,
			'mode'     => ! empty( $explicit_kws ) ? 'keywords' : 'auto_jd',
		);
	}

	/**
	 * Map numeric percentage to display tier slug.
	 *
	 * @param int  $score    0–100 score.
	 * @param bool $has_text Whether text was extracted.
	 * @return string
	 */
	public static function tier_for_score( $score, $has_text = true ) {
		if ( ! $has_text ) {
			return 'none';
		}
		if ( $score >= 75 ) {
			return 'strong';
		}
		if ( $score >= 50 ) {
			return 'good';
		}
		if ( $score >= 25 ) {
			return 'fair';
		}
		return 'low';
	}

	/**
	 * Parse HR-entered comma/newline-separated priority keywords.
	 *
	 * @param string $raw Raw keywords string.
	 * @return string[]
	 */
	private static function parse_explicit_keywords( $raw ) {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return array();
		}
		$parts = preg_split( '/[\r\n,;]+/', $raw );
		$out   = array();
		if ( is_array( $parts ) ) {
			foreach ( $parts as $p ) {
				$clean = trim( sanitize_text_field( $p ) );
				if ( '' !== $clean && strlen( $clean ) >= 2 ) {
					$out[] = $clean;
				}
			}
		}
		return array_slice( $out, 0, 30 );
	}

	/**
	 * Extract high-signal terms from free-form JD or qualification text.
	 *
	 * @param string $text  Source text.
	 * @param int    $limit Max keywords returned.
	 * @return string[]
	 */
	private static function extract_keywords_from_text( $text, $limit = 15 ) {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}

		$stop = self::stopwords();
		$out  = array();

		// Capture dotted/special technical & academic tokens (e.g. B.Ed., M.Sc., C++, Node.js, C#).
		if ( preg_match_all( '/\b(?:[A-Za-z]\.){2,}[A-Za-z]?|\b[A-Za-z][A-Za-z0-9]*(?:[\+#\.\/\-][A-Za-z0-9]+)+\b|\b[A-Za-z]{2,}[\+#]{1,2}|\b[A-Za-z][A-Za-z0-9]{1,}\b/', $text, $matches ) ) {
			$counts = array();
			$labels = array();
			foreach ( $matches[0] as $tok ) {
				$label = trim( $tok, ".,;:!?()[]{}" );
				$key   = strtolower( $label );
				if ( strlen( $key ) < 2 || isset( $stop[ $key ] ) ) {
					continue;
				}
				// Skip pure 2-letter lowercase filler words unless uppercase acronym (e.g. HR, QA, AI, CA, CS).
				if ( 2 === strlen( $key ) && ! preg_match( '/^[A-Z]{2}$/', $label ) && ! in_array( $key, array( 'c#', 'js', 'ts', 'go', 'r' ), true ) ) {
					continue;
				}
				if ( ! isset( $counts[ $key ] ) ) {
					$counts[ $key ] = 0;
					$labels[ $key ] = $label;
				}
				$counts[ $key ]++;
			}

			arsort( $counts );
			foreach ( array_keys( $counts ) as $key ) {
				$out[] = $labels[ $key ];
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}

		return $out;
	}

	/**
	 * Deduplicate keywords while preserving original casing and tracking seen keys.
	 *
	 * @param string[]            $keywords Candidate terms.
	 * @param array<string, bool> $seen     Shared seen set passed by reference.
	 * @return string[]
	 */
	private static function dedupe_keywords( $keywords, &$seen ) {
		$out = array();
		foreach ( $keywords as $kw ) {
			$norm = self::normalize_term( $kw );
			if ( '' === $norm || isset( $seen[ $norm ] ) ) {
				continue;
			}
			$seen[ $norm ] = true;
			$out[]         = $kw;
		}
		return $out;
	}

	/**
	 * Evaluate matched vs missing keywords against normalized resume text.
	 *
	 * @param string[] $keywords List of target keywords.
	 * @param string   $norm_cv  Normalized lowercase resume text.
	 * @return array{matched: string[], missing: string[], ratio: float}
	 */
	private static function evaluate_keywords( $keywords, $norm_cv ) {
		if ( empty( $keywords ) ) {
			return array(
				'matched' => array(),
				'missing' => array(),
				'ratio'   => 0.0,
			);
		}

		$matched = array();
		$missing = array();

		foreach ( $keywords as $kw ) {
			if ( self::keyword_in_text( $kw, $norm_cv ) ) {
				$matched[] = $kw;
			} else {
				$missing[] = $kw;
			}
		}

		return array(
			'matched' => $matched,
			'missing' => $missing,
			'ratio'   => count( $matched ) / max( 1, count( $keywords ) ),
		);
	}

	/**
	 * Check whether a keyword/phrase exists in normalized resume text using safe boundaries.
	 *
	 * @param string $kw      Keyword or short phrase.
	 * @param string $norm_cv Normalized resume text.
	 * @return bool
	 */
	private static function keyword_in_text( $kw, $norm_cv ) {
		$raw_lower = strtolower( trim( $kw ) );
		if ( '' === $raw_lower || '' === $norm_cv ) {
			return false;
		}

		// Handle dotted academic abbreviations (e.g. "B.Ed." matches "bed", "b.ed", "b ed").
		$variants = array( $raw_lower );
		$nodots   = str_replace( '.', '', $raw_lower );
		if ( $nodots !== $raw_lower && strlen( $nodots ) >= 2 ) {
			$variants[] = $nodots;
			$variants[] = trim( str_replace( '.', ' ', $raw_lower ) );
		}

		// Simple stem variant for common plural/verb suffixes on longer words.
		$stem = self::simple_stem( $raw_lower );
		if ( $stem !== $raw_lower && strlen( $stem ) >= 4 ) {
			$variants[] = $stem;
		}

		foreach ( array_unique( $variants ) as $v ) {
			$v = trim( $v );
			if ( '' === $v ) {
				continue;
			}
			// Safe non-alphanumeric boundary (works for C++, C#, Node.js, B.Ed. too).
			$pattern = '/(?<![a-z0-9])' . preg_quote( $v, '/' ) . '(?:s|es|ed|ing)?(?![a-z0-9])/i';
			if ( preg_match( $pattern, $norm_cv ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Normalize resume text for consistent keyword matching.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function normalize_for_match( $text ) {
		$text = strtolower( $text );
		$text = str_replace( array( "\r", "\n", "\t", '–', '—' ), ' ', $text );
		return (string) preg_replace( '/\s+/', ' ', $text );
	}

	/**
	 * Canonicalize a term for deduplication.
	 *
	 * @param string $term Keyword string.
	 * @return string
	 */
	private static function normalize_term( $term ) {
		$term = strtolower( trim( $term ) );
		$term = str_replace( '.', '', $term );
		return self::simple_stem( $term );
	}

	/**
	 * Lightweight English suffix stripper (avoids external stemmer libraries).
	 *
	 * @param string $word Lowercase single word or phrase.
	 * @return string
	 */
	private static function simple_stem( $word ) {
		if ( false !== strpos( $word, ' ' ) || strlen( $word ) < 5 ) {
			return $word;
		}
		if ( preg_match( '/^([a-z]{4,})ies$/', $word, $m ) ) {
			return $m[1] . 'y';
		}
		if ( preg_match( '/^([a-z]{4,})(?:ing|ed|es)$/', $word, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/^([a-z]{4,})s$/', $word, $m ) && 'ss' !== substr( $word, -2 ) ) {
			return $m[1];
		}
		return $word;
	}

	/**
	 * Parse first numeric years-of-experience value from a string.
	 *
	 * @param string $str e.g. "3+ years", "2-4 yrs", "Fresher".
	 * @return float|null
	 */
	private static function parse_years_number( $str ) {
		$str = trim( strtolower( $str ) );
		if ( '' === $str ) {
			return null;
		}
		if ( false !== strpos( $str, 'fresher' ) ) {
			return 0.0;
		}
		if ( preg_match( '/(\d{1,2}(?:\.\d)?)/', $str, $m ) ) {
			$val = (float) $m[1];
			return ( $val >= 0 && $val <= 45 ) ? $val : null;
		}
		return null;
	}

	/**
	 * Quick experience phrase sniff from resume text when explicit field is blank.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function sniff_experience_from_text( $text ) {
		if ( preg_match( '/\b(\d{1,2}(?:\.\d)?)\s*\+?\s*(?:years?|yrs?)\b/i', $text, $m ) ) {
			return $m[0];
		}
		return '';
	}

	/**
	 * Format float years neatly (3.0 -> "3", 2.5 -> "2.5").
	 *
	 * @param float $n Number.
	 * @return string
	 */
	private static function fmt_num( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 1, '.', '' ), '0' ), '.' );
	}
}
