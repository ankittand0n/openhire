<?php
/**
 * Local, zero-AI rule-based resume text extractor and field parser for OpenHire.
 *
 * Extracts plain text from PDF, DOCX, and legacy DOC files locally in PHP
 * (no external APIs or data egress) and fills candidate fields using regex
 * and school-specific keyword heuristics.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Parser {

	/**
	 * Max stored extracted text length (ready for future AI JD matching).
	 */
	const MAX_TEXT_CHARS = 50000;

	/**
	 * Max FlateDecode streams processed per PDF to protect shared hosts.
	 */
	const MAX_PDF_STREAMS = 120;

	/**
	 * Extract plain text and structured candidate fields from a resume file.
	 *
	 * @param string             $filepath       Absolute path to stored resume file.
	 * @param string             $original_name  Original uploaded filename.
	 * @param array<int, object> $jobs           Available vacancy rows for auto-suggest.
	 * @param int                $default_job_id Default selected vacancy ID (0 = auto-suggest).
	 * @return array<string, mixed>
	 */
	public static function parse_resume( $filepath, $original_name, $jobs = array(), $default_job_id = 0 ) {
		$ext      = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );
		$raw_text = self::extract_text( $filepath, $ext );
		$clean    = self::normalize_text( $raw_text );
		$fields   = self::extract_fields( $clean, $original_name, $jobs, $default_job_id );

		$fields['ext']            = $ext;
		$fields['text_extracted'] = strlen( $clean ) >= 40;
		$fields['resume_text']    = substr( $clean, 0, self::MAX_TEXT_CHARS );

		if ( ! $fields['text_extracted'] ) {
			if ( 'pdf' === $ext ) {
				$fields['warnings'][] = 'Little/no selectable text found (may be a scanned image PDF). Please fill details manually.';
			} elseif ( 'doc' === $ext ) {
				$fields['warnings'][] = 'Legacy .doc file yielded limited text. Please verify details manually.';
			} else {
				$fields['warnings'][] = 'Could not extract enough text from this file. Please fill details manually.';
			}
		}

		// Confidence level for UI badge.
		if ( ! empty( $fields['email'] ) && ! empty( $fields['applicant_name'] ) && ! empty( $fields['phone'] ) && $fields['text_extracted'] ) {
			$fields['confidence'] = 'high';
		} elseif ( ! empty( $fields['email'] ) && ! empty( $fields['applicant_name'] ) ) {
			$fields['confidence'] = 'medium';
		} else {
			$fields['confidence'] = 'low';
		}

		return $fields;
	}

	/**
	 * Dispatch plain-text extraction by file extension.
	 *
	 * @param string $filepath Absolute file path.
	 * @param string $ext      Lowercase extension.
	 * @return string
	 */
	public static function extract_text( $filepath, $ext ) {
		if ( ! is_file( $filepath ) || ! is_readable( $filepath ) ) {
			return '';
		}

		if ( 'docx' === $ext ) {
			return self::extract_docx_text( $filepath );
		}
		if ( 'doc' === $ext ) {
			return OpenHire_Viewer::extract_doc_text( $filepath );
		}
		if ( 'pdf' === $ext ) {
			return self::extract_pdf_text( $filepath );
		}

		return '';
	}

	/**
	 * Extract plain text from DOCX (includes headers because resumes often store contact info there).
	 *
	 * @param string $filepath Absolute path to .docx.
	 * @return string
	 */
	private static function extract_docx_text( $filepath ) {
		if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'DOMDocument' ) ) {
			return '';
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $filepath ) ) {
			return '';
		}

		$xml_entries = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = $zip->getNameIndex( $i );
			if ( ! is_string( $name ) ) {
				continue;
			}
			if ( preg_match( '#^word/header\d*\.xml$#i', $name ) ) {
				$xml_entries[] = $name;
			}
		}
		sort( $xml_entries );
		$xml_entries[] = 'word/document.xml';

		$chunks = array();
		foreach ( $xml_entries as $entry ) {
			$stat = $zip->statName( $entry );
			if ( false === $stat ) {
				continue;
			}
			if ( isset( $stat['size'] ) && (int) $stat['size'] > OpenHire_Viewer::MAX_DOCX_XML_BYTES ) {
				continue;
			}
			$xml = $zip->getFromName( $entry );
			if ( ! is_string( $xml ) || '' === $xml ) {
				continue;
			}
			$chunks[] = self::docx_xml_to_text( $xml );
		}

		$zip->close();
		return implode( "\n", array_filter( $chunks ) );
	}

	/**
	 * Convert a WordprocessingML XML string to clean line-separated text.
	 *
	 * @param string $xml XML contents.
	 * @return string
	 */
	private static function docx_xml_to_text( $xml ) {
		// Insert line breaks for paragraphs, breaks, and table cells before stripping tags.
		$xml = preg_replace( '#</w:p\s*>#i', "\n", $xml );
		$xml = preg_replace( '#<w:br\b[^>]*/?>#i', "\n", (string) $xml );
		$xml = preg_replace( '#<w:tab\b[^>]*/?>#i', ' ', (string) $xml );
		$xml = preg_replace( '#</w:tc\s*>#i', ' | ', (string) $xml );
		$xml = preg_replace( '#</w:tr\s*>#i', "\n", (string) $xml );

		$text = wp_strip_all_tags( (string) $xml );
		return html_entity_decode( $text, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * Pure-PHP local PDF text extractor (supports FlateDecode, literal/hex strings, ToUnicode CMap).
	 *
	 * Also uses Smalot\PdfParser\Parser automatically if installed/vendored.
	 *
	 * @param string $filepath Absolute path to .pdf.
	 * @return string
	 */
	private static function extract_pdf_text( $filepath ) {
		// Optional hook if site owner later bundles smalot/pdfparser.
		if ( class_exists( '\\Smalot\\PdfParser\\Parser' ) ) {
			try {
				$parser = new \Smalot\PdfParser\Parser();
				$pdf    = $parser->parseFile( $filepath );
				$text   = $pdf->getText();
				if ( is_string( $text ) && strlen( trim( $text ) ) >= 40 ) {
					return $text;
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Fall back to built-in extractor.
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = @file_get_contents( $filepath, false, null, 0, OPENHIRE_MAX_UPLOAD_BYTES + 1024 );
		if ( false === $data || '' === $data ) {
			return '';
		}

		$streams = array();
		$cmap    = array();

		if ( preg_match_all( '/stream\r?\n(.*?)\r?\n?endstream/s', $data, $matches ) ) {
			$count = 0;
			foreach ( $matches[1] as $raw_stream ) {
				if ( $count >= self::MAX_PDF_STREAMS ) {
					break;
				}
				$decoded = self::inflate_pdf_stream( $raw_stream );
				if ( '' === $decoded ) {
					continue;
				}
				$count++;

				if ( false !== strpos( $decoded, 'beginbfchar' ) || false !== strpos( $decoded, 'beginbfrange' ) ) {
					$cmap = array_replace( $cmap, self::parse_pdf_cmap( $decoded ) );
					continue;
				}

				if ( false !== strpos( $decoded, 'BT' ) && false !== strpos( $decoded, 'ET' ) ) {
					$streams[] = $decoded;
				}
			}
		}

		$lines = array();
		foreach ( $streams as $stream ) {
			$block_text = self::extract_pdf_text_blocks( $stream, $cmap );
			if ( '' !== $block_text ) {
				$lines[] = $block_text;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Decompress a PDF stream if FlateDecode compressed, otherwise return raw if printable.
	 *
	 * @param string $raw Raw stream bytes.
	 * @return string
	 */
	private static function inflate_pdf_stream( $raw ) {
		$trimmed = ltrim( $raw, "\r\n" );
		$trimmed = rtrim( $trimmed, "\r\n" );

		if ( function_exists( 'gzuncompress' ) ) {
			$out = @gzuncompress( $trimmed );
			if ( is_string( $out ) && '' !== $out ) {
				return substr( $out, 0, 512 * 1024 );
			}
			$out = @gzuncompress( $raw );
			if ( is_string( $out ) && '' !== $out ) {
				return substr( $out, 0, 512 * 1024 );
			}
		}

		if ( function_exists( 'gzinflate' ) ) {
			$out = @gzinflate( $trimmed );
			if ( is_string( $out ) && '' !== $out ) {
				return substr( $out, 0, 512 * 1024 );
			}
		}

		// Plain uncompressed content stream.
		if ( false !== strpos( $raw, 'BT' ) || false !== strpos( $raw, 'beginbfchar' ) || false !== strpos( $raw, 'beginbfrange' ) ) {
			return substr( $raw, 0, 512 * 1024 );
		}

		return '';
	}

	/**
	 * Parse basic ToUnicode CMap entries (beginbfchar & beginbfrange).
	 *
	 * @param string $cmap_stream Decompressed CMap stream.
	 * @return array<string, string>
	 */
	private static function parse_pdf_cmap( $cmap_stream ) {
		$map = array();

		if ( preg_match_all( '/beginbfchar(.*?)endbfchar/s', $cmap_stream, $sections ) ) {
			foreach ( $sections[1] as $section ) {
				if ( preg_match_all( '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $section, $pairs, PREG_SET_ORDER ) ) {
					foreach ( $pairs as $pair ) {
						$map[ strtoupper( $pair[1] ) ] = self::decode_hex_unicode( $pair[2] );
					}
				}
			}
		}

		if ( preg_match_all( '/beginbfrange(.*?)endbfrange/s', $cmap_stream, $sections ) ) {
			foreach ( $sections[1] as $section ) {
				if ( preg_match_all( '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $section, $ranges, PREG_SET_ORDER ) ) {
					foreach ( $ranges as $r ) {
						$start = hexdec( $r[1] );
						$end   = hexdec( $r[2] );
						$dst   = hexdec( $r[3] );
						$len   = strlen( $r[1] );
						$dlen  = strlen( $r[3] );
						if ( $end - $start > 512 ) {
							continue;
						}
						for ( $c = $start; $c <= $end; $c++ ) {
							$src_hex         = strtoupper( str_pad( dechex( $c ), $len, '0', STR_PAD_LEFT ) );
							$dst_hex         = str_pad( dechex( $dst + ( $c - $start ) ), $dlen, '0', STR_PAD_LEFT );
							$map[ $src_hex ] = self::decode_hex_unicode( $dst_hex );
						}
					}
				}
			}
		}

		return $map;
	}

	/**
	 * Convert a PDF hex string representing UTF-16BE code units to UTF-8.
	 *
	 * @param string $hex Hex digits.
	 * @return string
	 */
	private static function decode_hex_unicode( $hex ) {
		if ( 0 !== strlen( $hex ) % 2 ) {
			$hex .= '0';
		}
		$bin = @hex2bin( $hex );
		if ( false === $bin || '' === $bin ) {
			return '';
		}
		if ( 1 === strlen( $bin ) ) {
			return $bin;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (string) @mb_convert_encoding( $bin, 'UTF-8', 'UTF-16BE' );
		}
		return preg_replace( '/[^\x20-\x7E]/', '', $bin );
	}

	/**
	 * Extract readable text inside BT ... ET blocks of a PDF content stream.
	 *
	 * @param string                $stream Decompressed content stream.
	 * @param array<string, string> $cmap   Optional ToUnicode map.
	 * @return string
	 */
	private static function extract_pdf_text_blocks( $stream, $cmap ) {
		if ( ! preg_match_all( '/BT\b(.*?)ET\b/s', $stream, $blocks ) ) {
			return '';
		}

		$out = array();
		foreach ( $blocks[1] as $block ) {
			// Preserve line breaks for common positioning operators.
			$block = preg_replace( '/\b(T\*|TD|Td|Tm)\b/', "\n$1 ", $block );

			$parts = array();
			if ( preg_match_all( '/\[(.*?)\]\s*TJ|\(((?:\\\\.|[^\\\\()])*)\)\s*(?:Tj|\'|")|<([0-9A-Fa-f\s]+)>\s*(?:Tj|\'|")/s', $block, $tokens, PREG_SET_ORDER ) ) {
				foreach ( $tokens as $tok ) {
					if ( isset( $tok[1] ) && '' !== $tok[1] ) {
						$parts[] = self::decode_pdf_tj_array( $tok[1], $cmap );
					} elseif ( isset( $tok[2] ) && '' !== $tok[2] ) {
						$parts[] = self::decode_pdf_literal( $tok[2] );
					} elseif ( isset( $tok[3] ) && '' !== $tok[3] ) {
						$parts[] = self::decode_pdf_hex_string( $tok[3], $cmap );
					}
				}
			}

			$line = trim( implode( ' ', $parts ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * Decode a PDF TJ array containing literal strings, hex strings, and kerning numbers.
	 *
	 * @param string                $inner Array body inside [ ... ].
	 * @param array<string, string> $cmap  Optional ToUnicode map.
	 * @return string
	 */
	private static function decode_pdf_tj_array( $inner, $cmap ) {
		$buf = '';
		if ( preg_match_all( '/\(((?:\\\\.|[^\\\\()])*)\)|<([0-9A-Fa-f\s]+)>|(-?\d+(?:\.\d+)?)/s', $inner, $items, PREG_SET_ORDER ) ) {
			foreach ( $items as $it ) {
				if ( isset( $it[1] ) && '' !== $it[1] ) {
					$buf .= self::decode_pdf_literal( $it[1] );
				} elseif ( isset( $it[2] ) && '' !== $it[2] ) {
					$buf .= self::decode_pdf_hex_string( $it[2], $cmap );
				} elseif ( isset( $it[3] ) && '' !== $it[3] ) {
					// Large negative kerning indicates a word space.
					if ( (float) $it[3] < -140 ) {
						$buf .= ' ';
					}
				}
			}
		}
		return $buf;
	}

	/**
	 * Unescape a PDF literal string (...).
	 *
	 * @param string $str Raw literal contents.
	 * @return string
	 */
	private static function decode_pdf_literal( $str ) {
		$str = preg_replace_callback(
			'/\\\\([0-7]{1,3})/',
			function ( $m ) {
				return chr( octdec( $m[1] ) );
			},
			$str
		);
		$str = strtr(
			(string) $str,
			array(
				'\\n'  => "\n",
				'\\r'  => "\n",
				'\\t'  => ' ',
				'\\b'  => '',
				'\\f'  => "\n",
				'\\('  => '(',
				'\\)'  => ')',
				'\\\\' => '\\',
			)
		);
		// Remove line-continuation backslashes.
		$str = preg_replace( '/\\\\\r?\n/', '', $str );
		return preg_replace( '/[^\x09\x0A\x20-\x7E]/', ' ', (string) $str );
	}

	/**
	 * Decode a PDF hex string using ToUnicode CMap when present.
	 *
	 * @param string                $hex  Hex digits (may contain whitespace).
	 * @param array<string, string> $cmap Optional ToUnicode map.
	 * @return string
	 */
	private static function decode_pdf_hex_string( $hex, $cmap ) {
		$hex = strtoupper( (string) preg_replace( '/\s+/', '', $hex ) );
		if ( '' === $hex ) {
			return '';
		}
		if ( 0 !== strlen( $hex ) % 2 ) {
			$hex .= '0';
		}

		// UTF-16BE BOM.
		if ( 0 === strpos( $hex, 'FEFF' ) ) {
			return self::decode_hex_unicode( substr( $hex, 4 ) );
		}

		// Try 4-hex-digit (CID/Type0) CMap lookup.
		if ( ! empty( $cmap ) && 0 === strlen( $hex ) % 4 ) {
			$decoded = '';
			$hits    = 0;
			$total   = strlen( $hex ) / 4;
			for ( $i = 0; $i < strlen( $hex ); $i += 4 ) {
				$code = substr( $hex, $i, 4 );
				if ( isset( $cmap[ $code ] ) ) {
					$decoded .= $cmap[ $code ];
					$hits++;
				} else {
					$decoded .= ' ';
				}
			}
			if ( $hits > 0 && $hits >= $total * 0.4 ) {
				return $decoded;
			}
		}

		// Try 2-hex-digit CMap lookup.
		if ( ! empty( $cmap ) ) {
			$decoded = '';
			$hits    = 0;
			$total   = strlen( $hex ) / 2;
			for ( $i = 0; $i < strlen( $hex ); $i += 2 ) {
				$code = substr( $hex, $i, 2 );
				if ( isset( $cmap[ $code ] ) ) {
					$decoded .= $cmap[ $code ];
					$hits++;
				}
			}
			if ( $hits > 0 && $hits >= $total * 0.5 ) {
				return $decoded;
			}
		}

		$bin = @hex2bin( $hex );
		if ( false === $bin ) {
			return '';
		}
		return preg_replace( '/[^\x09\x0A\x20-\x7E]/', ' ', $bin );
	}

	/**
	 * Normalize whitespace & line breaks in extracted resume text.
	 *
	 * @param string $text Raw extracted text.
	 * @return string
	 */
	private static function normalize_text( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$text = preg_replace( '/[ \t]+/', ' ', $text );
		$text = preg_replace( '/\n{3,}/', "\n\n", (string) $text );
		$lines = array_map( 'trim', explode( "\n", (string) $text ) );
		return trim( implode( "\n", $lines ) );
	}

	/**
	 * Extract structured fields from normalized resume text using deterministic rules.
	 *
	 * @param string             $text           Normalized resume text.
	 * @param string             $original_name  Original filename.
	 * @param array<int, object> $jobs           Available jobs for suggestion.
	 * @param int                $default_job_id Default job ID (0 = auto-suggest).
	 * @return array<string, mixed>
	 */
	public static function extract_fields( $text, $original_name, $jobs = array(), $default_job_id = 0 ) {
		$email            = self::extract_email( $text );
		$phone            = self::extract_phone( $text );
		$name_info        = self::extract_name( $text, $original_name, $email );
		$qualification    = self::extract_qualifications( $text );
		$experience_years = self::extract_experience( $text );
		$current_org      = self::extract_current_org( $text );
		$suggested_job_id = $default_job_id > 0
			? absint( $default_job_id )
			: self::suggest_job_id( $text . ' ' . $original_name, $jobs );

		$warnings = array();
		if ( empty( $email ) ) {
			$warnings[] = 'Email not detected';
		}
		if ( empty( $phone ) ) {
			$warnings[] = 'Phone not detected';
		}
		if ( 'filename' === $name_info['source'] ) {
			$warnings[] = 'Name guessed from filename';
		} elseif ( empty( $name_info['value'] ) ) {
			$warnings[] = 'Name not detected';
		}

		return array(
			'applicant_name'   => $name_info['value'],
			'email'            => $email,
			'phone'            => $phone,
			'qualification'    => $qualification,
			'experience_years' => $experience_years,
			'current_org'      => $current_org,
			'job_id'           => $suggested_job_id,
			'warnings'         => $warnings,
		);
	}

	/**
	 * Extract first valid email address.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function extract_email( $text ) {
		if ( preg_match( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $text, $m ) ) {
			$email = sanitize_email( $m[0] );
			return is_email( $email ) ? $email : '';
		}
		return '';
	}

	/**
	 * Extract Indian / international phone number.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function extract_phone( $text ) {
		// Prioritize +91 / 0 prefixed or 10-digit Indian mobile numbers starting with 6-9.
		if ( preg_match( '/(?:\+91[\s\-]?|0)?([6-9]\d{4}[\s\-]?\d{5}|[6-9]\d{2}[\s\-]?\d{3}[\s\-]?\d{4})\b/', $text, $m ) ) {
			$digits = preg_replace( '/\D/', '', $m[0] );
			if ( strlen( $digits ) === 12 && 0 === strpos( $digits, '91' ) ) {
				return '+91 ' . substr( $digits, 2, 5 ) . ' ' . substr( $digits, 7 );
			}
			if ( strlen( $digits ) === 11 && 0 === strpos( $digits, '0' ) ) {
				$digits = substr( $digits, 1 );
			}
			if ( strlen( $digits ) === 10 ) {
				return '+91 ' . substr( $digits, 0, 5 ) . ' ' . substr( $digits, 5 );
			}
		}

		// Generic international fallback (10–13 digits).
		if ( preg_match( '/\+?\d[\d\s\-]{8,14}\d/', $text, $m ) ) {
			$digits = preg_replace( '/\D/', '', $m[0] );
			if ( strlen( $digits ) >= 10 && strlen( $digits ) <= 13 ) {
				return trim( $m[0] );
			}
		}

		return '';
	}

	/**
	 * Extract candidate full name from top lines, falling back to filename cleanup.
	 *
	 * @param string $text          Resume text.
	 * @param string $original_name Original filename.
	 * @param string $email         Extracted email (used to avoid picking email fragments).
	 * @return array{value: string, source: string}
	 */
	private static function extract_name( $text, $original_name, $email ) {
		$skip_pattern = '/\b(resume|curriculum|vitae|cv|bio[\s\-]?data|profile|objective|summary|contact|address|email|phone|mobile|mob|tel|date|birth|dob|marital|gender|nationality|declaration|education|qualification|experience|skills|languages|references|engineer|developer|manager|designer|analyst|pgt|tgt|prt|teacher|educator|accountant|counsellor|school|india)\b/i';

		$lines = array_slice( array_filter( explode( "\n", $text ) ), 0, 12 );
		foreach ( $lines as $line ) {
			$line = trim( preg_replace( '/^(name|full name|candidate name)\s*[:\-]\s*/i', '', $line ) );
			$line = trim( $line, " \t|-:.,•" );

			if ( strlen( $line ) < 3 || strlen( $line ) > 42 ) {
				continue;
			}
			if ( false !== strpos( $line, '@' ) || preg_match( '/\d/', $line ) ) {
				continue;
			}
			if ( preg_match( $skip_pattern, $line ) ) {
				continue;
			}
			if ( ! preg_match( '/^[A-Za-z]+(?:\.[ ]?|[ ]+)[A-Za-z]+(?:[ ]+[A-Za-z]+){0,2}$/', $line ) ) {
				continue;
			}
			$formatted = ucwords( strtolower( $line ) );
			return array(
				'value'  => $formatted,
				'source' => 'text',
			);
		}

		// Fallback: clean filename (e.g. "Priya_Sharma_PGT_Maths_Resume.pdf" -> "Priya Sharma").
		$stem = pathinfo( $original_name, PATHINFO_FILENAME );
		$stem = preg_replace( '/[_\-\.]+/', ' ', $stem );
		$stem = preg_replace( '/\b(resume|cv|biodata|bio|data|updated|final|new|latest|copy|pgt|tgt|prt|maths|mathematics|english|science|hindi|physics|chemistry|biology|commerce|accounts|accountant|teacher|educator|counsellor|admission|admissions|job|application|profile|20\d{2})\b/i', ' ', (string) $stem );
		$stem = preg_replace( '/\d+/', ' ', (string) $stem );
		$stem = trim( preg_replace( '/\s+/', ' ', (string) $stem ) );

		if ( strlen( $stem ) >= 3 && strlen( $stem ) <= 45 ) {
			$words = array_slice( explode( ' ', $stem ), 0, 3 );
			return array(
				'value'  => ucwords( strtolower( implode( ' ', $words ) ) ),
				'source' => 'filename',
			);
		}

		return array(
			'value'  => '',
			'source' => 'none',
		);
	}

	/**
	 * Extract school-relevant degrees & teaching certifications.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function extract_qualifications( $text ) {
		$patterns = array(
			'Ph.D.'     => '/\bph\.?\s*d\.?\b/i',
			'M.Phil.'   => '/\bm\.?\s*phil\.?\b/i',
			'M.Ed.'     => '/\bm\.?\s*ed\.?\b/i',
			'B.Ed.'     => '/\bb\.?\s*ed\.?\b/i',
			'D.El.Ed.'  => '/\bd\.?\s*el\.?\s*ed\.?\b/i',
			'B.El.Ed.'  => '/\bb\.?\s*el\.?\s*ed\.?\b/i',
			'M.P.Ed.'   => '/\bm\.?\s*p\.?\s*ed\.?\b/i',
			'B.P.Ed.'   => '/\bb\.?\s*p\.?\s*ed\.?\b/i',
			'M.Sc.'     => '/\bm\.?\s*sc\.?\b/i',
			'M.A.'      => '/\bm\.?\s*a\.?\b(?![a-z])/i',
			'M.Com.'    => '/\bm\.?\s*com\.?\b/i',
			'M.Tech.'   => '/\bm\.?\s*tech\.?\b/i',
			'MCA'       => '/\bm\.?c\.?a\.?\b/i',
			'MBA'       => '/\bm\.?b\.?a\.?\b/i',
			'B.Sc.'     => '/\bb\.?\s*sc\.?\b/i',
			'B.A.'      => '/\bb\.?\s*a\.?\b(?![a-z])/i',
			'B.Com.'    => '/\bb\.?\s*com\.?\b/i',
			'B.Tech.'   => '/\bb\.?\s*tech\.?\b/i',
			'BCA'       => '/\bb\.?c\.?a\.?\b/i',
			'BBA'       => '/\bb\.?b\.?a\.?\b/i',
			'BTC'       => '/\bb\.?t\.?c\.?\b/i',
			'NTT'       => '/\bn\.?t\.?t\.?\b/i',
			'JBT'       => '/\bj\.?b\.?t\.?\b/i',
			'CTET'      => '/\bctet\b/i',
			'UPTET'     => '/\buptet\b/i',
			'STET'      => '/\bstet\b/i',
			'CSIR-NET'  => '/\bcsir[\s\-]?net\b/i',
			'UGC-NET'   => '/\bugc[\s\-]?net\b/i',
			'CA'        => '/\bc\.?a\.?\b(?![a-z])/i',
			'CS'        => '/\bc\.?s\.?\b(?![a-z])/i',
			'LLB'       => '/\bl\.?l\.?b\.?\b/i',
			'LLM'       => '/\bl\.?l\.?m\.?\b/i',
			'MBBS'      => '/\bmbbs\b/i',
			'B.Pharm.'  => '/\bb\.?\s*pharm\.?\b/i',
			'PMP'       => '/\bpmp\b/i',
			'PGDCA'     => '/\bpgdca\b/i',
			'Tally'     => '/\btally\b/i',
		);

		$found = array();
		foreach ( $patterns as $label => $regex ) {
			if ( preg_match( $regex, $text ) ) {
				$found[] = $label;
			}
			if ( count( $found ) >= 4 ) {
				break;
			}
		}

		return implode( ', ', $found );
	}

	/**
	 * Extract total years of experience from explicit phrases or year ranges.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function extract_experience( $text ) {
		if ( preg_match( '/\bfresher\b/i', $text ) && ! preg_match( '/\b[1-9]\d?\s*\+?\s*(?:years?|yrs?)\b/i', $text ) ) {
			return 'Fresher';
		}

		if ( preg_match( '/\b(\d{1,2}(?:\.\d)?)\s*\+?\s*(?:years?|yrs?)\s*(?:of\s+)?(?:[\w\s]{0,20}experience|exp\.?)?/i', $text, $m ) ) {
			$num = (float) $m[1];
			if ( $num > 0 && $num <= 45 ) {
				$suffix = ( false !== strpos( $m[0], '+' ) ) ? '+ years' : ( 1.0 === $num ? ' year' : ' years' );
				return rtrim( rtrim( number_format( $num, 1, '.', '' ), '0' ), '.' ) . $suffix;
			}
		}

		// Fallback: infer span from earliest work year to latest/current year.
		$current_year = (int) gmdate( 'Y' );
		if ( preg_match_all( '/\b(199\d|20[0-2]\d)\s*(?:-|–|—|to)\s*(present|current|till\s*date|now|199\d|20[0-2]\d)\b/i', $text, $ranges, PREG_SET_ORDER ) ) {
			$total_span = 0;
			foreach ( $ranges as $r ) {
				$start = (int) $r[1];
				$end   = is_numeric( $r[2] ) ? (int) $r[2] : $current_year;
				if ( $end >= $start && ( $end - $start ) <= 35 ) {
					$total_span = max( $total_span, $end - $start );
				}
			}
			if ( $total_span > 0 && $total_span <= 40 ) {
				return '~' . $total_span . ( 1 === $total_span ? ' year' : ' years' );
			}
		}

		return '';
	}

	/**
	 * Best-effort current school / organisation extraction.
	 *
	 * @param string $text Resume text.
	 * @return string
	 */
	private static function extract_current_org( $text ) {
		$lines = explode( "\n", $text );
		$org_kw = '/\b(public school|international school|convent school|high school|senior secondary|school|vidyalaya|academy|college|institute|university|pvt\.?\s*ltd\.?|private limited)\b/i';
		$edu_skip = '/\b(b\.?ed|m\.?ed|b\.?sc|m\.?sc|b\.?a\.|m\.?a\.|b\.?com|m\.?com|b\.?tech|m\.?tech|graduat|passed|percentage|cgpa|marks|board|cbse|icse|affiliated)\b/i';

		$fallback = '';
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( strlen( $line ) < 6 || strlen( $line ) > 90 ) {
				continue;
			}
			if ( ! preg_match( $org_kw, $line ) ) {
				continue;
			}
			if ( preg_match( $edu_skip, $line ) ) {
				continue;
			}
			$cleaned = trim( preg_replace( '/\b(present|current|currently working at|working as.*at|since\s+\d{4}|\d{4}\s*[-–to]+\s*present)\b/i', '', $line ), " \t,-:|•" );
			if ( preg_match( '/\b(present|current|till\s*date|working)\b/i', $line ) && strlen( $cleaned ) >= 5 ) {
				return substr( $cleaned, 0, 80 );
			}
			if ( '' === $fallback && strlen( $cleaned ) >= 5 ) {
				$fallback = substr( $cleaned, 0, 80 );
			}
		}

		return $fallback;
	}

	/**
	 * Suggest best-matching vacancy ID using simple keyword overlap (no AI).
	 *
	 * @param string             $haystack Lower/mixed-case resume text + filename.
	 * @param array<int, object> $jobs     Vacancy objects.
	 * @return int Job ID or 0 if no clear match.
	 */
	private static function suggest_job_id( $haystack, $jobs ) {
		if ( empty( $jobs ) ) {
			return 0;
		}

		$lower      = strtolower( $haystack );
		$best_id    = 0;
		$best_score = 0;

		foreach ( $jobs as $job ) {
			$score = 0;

			if ( ! empty( $job->category ) ) {
				$cat = strtolower( $job->category );
				if ( in_array( $cat, array( 'pgt', 'tgt', 'prt' ), true ) && preg_match( '/\b' . preg_quote( $cat, '/' ) . '\b/i', $lower ) ) {
					$score += 4;
				}
			}

			if ( ! empty( $job->subject ) ) {
				foreach ( preg_split( '/[\s,\/]+/', strtolower( $job->subject ) ) as $w ) {
					if ( strlen( $w ) >= 4 && false !== strpos( $lower, $w ) ) {
						$score += 3;
					}
				}
			}

			if ( ! empty( $job->title ) ) {
				foreach ( preg_split( '/[\s,\/\-–]+/', strtolower( $job->title ) ) as $w ) {
					if ( strlen( $w ) >= 4 && ! in_array( $w, array( 'school', 'senior', 'junior', 'primary', 'educator', 'teacher' ), true ) && false !== strpos( $lower, $w ) ) {
						$score += 2;
					}
				}
			}

			if ( ! empty( $job->department ) && strlen( $job->department ) >= 5 && false !== strpos( $lower, strtolower( $job->department ) ) ) {
				$score += 1;
			}

			// Prefer open roles when tied.
			if ( 'open' === $job->status && $score > 0 ) {
				$score += 0.5;
			}

			if ( $score > $best_score ) {
				$best_score = $score;
				$best_id    = (int) $job->id;
			}
		}

		return $best_score >= 2 ? $best_id : (int) $jobs[0]->id;
	}
}
