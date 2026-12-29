<?php
/**
 * Inbuilt private document viewer helper for PDF, DOCX, and legacy DOC resumes.
 *
 * Zero external services or CDNs: candidate resumes never leave this WordPress server.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Viewer {

	/**
	 * Maximum uncompressed XML size allowed when reading a DOCX archive (zip-bomb guard).
	 */
	const MAX_DOCX_XML_BYTES = 5 * 1024 * 1024;

	/**
	 * Build a preview payload for an application record.
	 *
	 * @param object $app Application DB row.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function build_preview( $app ) {
		if ( ! $app || empty( $app->resume_filename ) ) {
			return new WP_Error( 'not_found', 'Resume record not found.' );
		}

		$path = OpenHire_Security::resolve_resume_path( $app->resume_filename );
		if ( ! $path ) {
			return new WP_Error( 'missing_file', 'Resume file could not be found in private storage.' );
		}

		$original_name = $app->resume_original_name ? $app->resume_original_name : $app->resume_filename;
		$ext           = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );
		$download_url  = add_query_arg(
			array(
				'action'   => 'openhire_download_resume',
				'id'       => (int) $app->id,
				'_wpnonce' => wp_create_nonce( 'openhire_download_' . (int) $app->id ),
			),
			admin_url( 'admin-post.php' )
		);

		$match_raw = ! empty( $app->match_details ) ? json_decode( (string) $app->match_details, true ) : array();
		if ( ! is_array( $match_raw ) ) {
			$match_raw = array();
		}

		$base = array(
			'id'            => (int) $app->id,
			'type'          => $ext,
			'filename'      => $original_name,
			'size'          => size_format( (int) $app->resume_size ),
			'download_url'  => $download_url,
			'inline_url'    => '',
			'html'          => '',
			'notice'        => '',
			'match'         => array(
				'score'    => isset( $app->match_score ) ? (int) $app->match_score : 0,
				'tier'     => isset( $match_raw['tier'] ) ? $match_raw['tier'] : OpenHire_Matcher::tier_for_score( isset( $app->match_score ) ? (int) $app->match_score : 0, ! empty( $match_raw['has_text'] ) ),
				'matched'  => isset( $match_raw['matched'] ) && is_array( $match_raw['matched'] ) ? $match_raw['matched'] : array(),
				'missing'  => isset( $match_raw['missing'] ) && is_array( $match_raw['missing'] ) ? $match_raw['missing'] : array(),
				'exp_note' => isset( $match_raw['exp_note'] ) ? (string) $match_raw['exp_note'] : '',
				'has_text' => isset( $match_raw['has_text'] ) ? (bool) $match_raw['has_text'] : true,
			),
			'candidate'     => array(
				'name'          => $app->applicant_name,
				'email'         => $app->email,
				'phone'         => $app->phone,
				'job_title'     => ! empty( $app->job_title ) ? $app->job_title : 'Deleted Role',
				'qualification' => $app->qualification,
				'experience'    => $app->experience_years,
				'current_org'   => $app->current_org,
				'cover_note'    => $app->cover_note,
				'status'        => $app->status,
				'source'        => ucfirst( $app->source ),
				'submitted'     => date_i18n( 'd M Y, h:i A', strtotime( $app->created_at ) ),
			),
		);

		if ( 'pdf' === $ext ) {
			$base['inline_url'] = add_query_arg(
				array(
					'action'   => 'openhire_view_resume',
					'id'       => (int) $app->id,
					'_wpnonce' => wp_create_nonce( 'openhire_view_' . (int) $app->id ),
				),
				admin_url( 'admin-post.php' )
			);
			return $base;
		}

		if ( 'docx' === $ext ) {
			$html = self::extract_docx_html( $path );
			if ( is_wp_error( $html ) ) {
				$base['notice'] = $html->get_error_message();
				return $base;
			}
			$base['html']   = $html;
			$base['notice'] = 'Rendered locally in WordPress (no external viewer or download required). Complex margins or embedded graphics may vary slightly.';
			return $base;
		}

		if ( 'doc' === $ext ) {
			$text = self::extract_doc_text( $path );
			if ( '' === $text ) {
				$base['notice'] = 'This legacy .doc file could not be previewed directly in the browser. You can use "Download copy" to open it in Microsoft Word.';
				return $base;
			}
			$paragraphs = preg_split( '/\n{2,}/', $text );
			$html_parts = array();
			foreach ( $paragraphs as $para ) {
				$para = trim( $para );
				if ( '' === $para ) {
					continue;
				}
				$html_parts[] = '<p>' . nl2br( esc_html( $para ) ) . '</p>';
			}
			$base['html']   = implode( "\n", $html_parts );
			$base['notice'] = 'Legacy .doc text preview — original formatting and tables are simplified. Ask candidates for PDF or .docx for full visual layout.';
			return $base;
		}

		$base['notice'] = 'Inline preview is available for PDF, DOCX, and DOC files.';
		return $base;
	}

	/**
	 * Parse a .docx file into safe escaped HTML using ZipArchive + DOMDocument.
	 *
	 * @param string $filepath Absolute path to .docx file.
	 * @return string|WP_Error
	 */
	public static function extract_docx_html( $filepath ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'no_zip', 'PHP ZipArchive extension is not enabled on this server, so .docx preview is unavailable. Ask your host to enable php-zip or use PDF.' );
		}
		if ( ! class_exists( 'DOMDocument' ) ) {
			return new WP_Error( 'no_dom', 'PHP DOM extension is not enabled on this server, so .docx preview is unavailable.' );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $filepath ) ) {
			return new WP_Error( 'invalid_docx', 'Could not open this .docx archive. The file may be corrupted or password-protected.' );
		}

		$stat = $zip->statName( 'word/document.xml' );
		if ( false === $stat ) {
			$zip->close();
			return new WP_Error( 'missing_xml', 'This file does not appear to be a valid Word (.docx) document.' );
		}
		if ( isset( $stat['size'] ) && (int) $stat['size'] > self::MAX_DOCX_XML_BYTES ) {
			$zip->close();
			return new WP_Error( 'too_large', 'This Word document is too large for inline preview. Please use "Download copy".' );
		}

		$xml = $zip->getFromName( 'word/document.xml' );
		$rels_xml = $zip->getFromName( 'word/_rels/document.xml.rels' );
		$zip->close();

		if ( false === $xml || '' === $xml ) {
			return new WP_Error( 'empty_docx', 'This Word document appears to be empty.' );
		}

		$links = self::parse_docx_links( is_string( $rels_xml ) ? $rels_xml : '' );

		$prev_errors = libxml_use_internal_errors( true );
		$dom         = new DOMDocument();
		$loaded      = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev_errors );

		if ( ! $loaded ) {
			return new WP_Error( 'parse_error', 'Could not parse this Word document XML for preview.' );
		}

		$w_ns  = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
		$xpath = new DOMXPath( $dom );
		$xpath->registerNamespace( 'w', $w_ns );

		$body = $xpath->query( '/w:document/w:body' );
		if ( ! $body || 0 === $body->length ) {
			return new WP_Error( 'no_body', 'No readable content was found in this Word document.' );
		}

		$out     = array();
		$in_list = false;

		foreach ( $body->item( 0 )->childNodes as $child ) {
			if ( XML_ELEMENT_NODE !== $child->nodeType ) {
				continue;
			}

			if ( 'p' === $child->localName ) {
				$is_list_item = $xpath->query( './w:pPr/w:numPr', $child )->length > 0;
				$tag          = self::detect_heading_tag( $xpath, $child );
				$inner_html   = self::render_docx_paragraph_inner( $xpath, $child, $links );

				if ( '' === trim( wp_strip_all_tags( $inner_html ) ) ) {
					if ( $in_list ) {
						$out[]   = '</ul>';
						$in_list = false;
					}
					continue;
				}

				if ( $is_list_item ) {
					if ( ! $in_list ) {
						$out[]   = '<ul class="oh-docx-list">';
						$in_list = true;
					}
					$out[] = '<li>' . $inner_html . '</li>';
				} else {
					if ( $in_list ) {
						$out[]   = '</ul>';
						$in_list = false;
					}
					$out[] = '<' . $tag . '>' . $inner_html . '</' . $tag . '>';
				}
			} elseif ( 'tbl' === $child->localName ) {
				if ( $in_list ) {
					$out[]   = '</ul>';
					$in_list = false;
				}
				$out[] = self::render_docx_table( $xpath, $child, $links );
			}
		}

		if ( $in_list ) {
			$out[] = '</ul>';
		}

		$html = implode( "\n", $out );
		if ( '' === trim( $html ) ) {
			return new WP_Error( 'no_text', 'No selectable text was found in this Word document (it may contain scanned images only).' );
		}

		return $html;
	}

	/**
	 * Parse external hyperlinks from word/_rels/document.xml.rels.
	 *
	 * @param string $rels_xml Relationship XML string.
	 * @return array<string, string>
	 */
	private static function parse_docx_links( $rels_xml ) {
		$map = array();
		if ( '' === $rels_xml || ! class_exists( 'DOMDocument' ) ) {
			return $map;
		}

		$prev_errors = libxml_use_internal_errors( true );
		$dom         = new DOMDocument();
		$loaded      = $dom->loadXML( $rels_xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev_errors );

		if ( ! $loaded ) {
			return $map;
		}

		foreach ( $dom->getElementsByTagName( 'Relationship' ) as $rel ) {
			$id     = $rel->getAttribute( 'Id' );
			$type   = $rel->getAttribute( 'Type' );
			$target = $rel->getAttribute( 'Target' );
			$mode   = $rel->getAttribute( 'TargetMode' );

			if ( $id && $target && 'External' === $mode && false !== strpos( $type, 'hyperlink' ) ) {
				$scheme = strtolower( (string) wp_parse_url( $target, PHP_URL_SCHEME ) );
				if ( in_array( $scheme, array( 'http', 'https', 'mailto' ), true ) ) {
					$map[ $id ] = $target;
				}
			}
		}

		return $map;
	}

	/**
	 * Map Word paragraph style to an HTML tag.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param DOMNode  $p     Paragraph node.
	 * @return string
	 */
	private static function detect_heading_tag( $xpath, $p ) {
		$nodes = $xpath->query( './w:pPr/w:pStyle/@w:val', $p );
		if ( ! $nodes || 0 === $nodes->length ) {
			return 'p';
		}

		$style = strtolower( (string) $nodes->item( 0 )->nodeValue );
		if ( 'title' === $style || 'heading1' === $style || 'heading 1' === $style ) {
			return 'h1';
		}
		if ( 'subtitle' === $style || 'heading2' === $style || 'heading 2' === $style ) {
			return 'h2';
		}
		if ( 'heading3' === $style || 'heading 3' === $style ) {
			return 'h3';
		}
		if ( 'heading4' === $style || 'heading 4' === $style ) {
			return 'h4';
		}
		return 'p';
	}

	/**
	 * Render inline runs and hyperlinks inside a paragraph node.
	 *
	 * @param DOMXPath              $xpath XPath instance.
	 * @param DOMNode               $p     Paragraph node.
	 * @param array<string, string> $links Hyperlink relationship map.
	 * @return string
	 */
	private static function render_docx_paragraph_inner( $xpath, $p, $links ) {
		$buf = '';

		foreach ( $p->childNodes as $node ) {
			if ( XML_ELEMENT_NODE !== $node->nodeType ) {
				continue;
			}
			if ( 'r' === $node->localName ) {
				$buf .= self::render_docx_run( $xpath, $node );
			} elseif ( 'hyperlink' === $node->localName ) {
				$r_ns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
				$rid  = $node->getAttributeNS( $r_ns, 'id' );
				$text = '';
				foreach ( $node->childNodes as $h_child ) {
					if ( XML_ELEMENT_NODE === $h_child->nodeType && 'r' === $h_child->localName ) {
						$text .= self::render_docx_run( $xpath, $h_child );
					}
				}
				if ( '' !== $text && isset( $links[ $rid ] ) ) {
					$buf .= '<a href="' . esc_url( $links[ $rid ] ) . '" target="_blank" rel="noopener noreferrer">' . $text . '</a>';
				} else {
					$buf .= $text;
				}
			}
		}

		return $buf;
	}

	/**
	 * Render a single Word run (w:r) with bold/italic/underline formatting.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param DOMNode  $run   Run node.
	 * @return string
	 */
	private static function render_docx_run( $xpath, $run ) {
		$text = '';
		foreach ( $run->childNodes as $child ) {
			if ( XML_ELEMENT_NODE !== $child->nodeType ) {
				continue;
			}
			if ( 't' === $child->localName ) {
				$text .= esc_html( $child->nodeValue );
			} elseif ( 'tab' === $child->localName ) {
				$text .= ' &emsp; ';
			} elseif ( 'br' === $child->localName || 'cr' === $child->localName ) {
				$text .= '<br>';
			}
		}

		if ( '' === $text ) {
			return '';
		}

		$is_bold      = self::run_flag_enabled( $xpath, $run, 'w:b' );
		$is_italic    = self::run_flag_enabled( $xpath, $run, 'w:i' );
		$is_underline = self::run_flag_enabled( $xpath, $run, 'w:u', true );

		if ( $is_underline ) {
			$text = '<u>' . $text . '</u>';
		}
		if ( $is_italic ) {
			$text = '<em>' . $text . '</em>';
		}
		if ( $is_bold ) {
			$text = '<strong>' . $text . '</strong>';
		}

		return $text;
	}

	/**
	 * Check whether a Word run property flag is enabled (handling w:val="0"/"false"/"none").
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param DOMNode  $run     Run node.
	 * @param string   $tag     Property tag (e.g. 'w:b').
	 * @param bool     $is_u    True when checking underline.
	 * @return bool
	 */
	private static function run_flag_enabled( $xpath, $run, $tag, $is_u = false ) {
		$nodes = $xpath->query( './w:rPr/' . $tag, $run );
		if ( ! $nodes || 0 === $nodes->length ) {
			return false;
		}

		$el  = $nodes->item( 0 );
		$val = strtolower( (string) $el->getAttributeNS( 'http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'val' ) );
		if ( '' === $val ) {
			$val = strtolower( (string) $el->getAttribute( 'w:val' ) );
		}

		if ( $is_u && 'none' === $val ) {
			return false;
		}
		if ( '0' === $val || 'false' === $val ) {
			return false;
		}

		return true;
	}

	/**
	 * Render a Word table (w:tbl) into clean escaped HTML.
	 *
	 * @param DOMXPath              $xpath XPath instance.
	 * @param DOMNode               $tbl   Table node.
	 * @param array<string, string> $links Hyperlink map.
	 * @return string
	 */
	private static function render_docx_table( $xpath, $tbl, $links ) {
		$rows_html = array();
		$rows      = $xpath->query( './w:tr', $tbl );
		if ( ! $rows ) {
			return '';
		}

		foreach ( $rows as $row ) {
			$cells_html = array();
			$cells      = $xpath->query( './w:tc', $row );
			if ( ! $cells ) {
				continue;
			}

			foreach ( $cells as $cell ) {
				$paras = array();
				foreach ( $cell->childNodes as $c_node ) {
					if ( XML_ELEMENT_NODE === $c_node->nodeType && 'p' === $c_node->localName ) {
						$p_html = self::render_docx_paragraph_inner( $xpath, $c_node, $links );
						if ( '' !== trim( wp_strip_all_tags( $p_html ) ) ) {
							$paras[] = $p_html;
						}
					}
				}
				$cells_html[] = '<td>' . implode( '<br>', $paras ) . '</td>';
			}

			if ( ! empty( $cells_html ) ) {
				$rows_html[] = '<tr>' . implode( '', $cells_html ) . '</tr>';
			}
		}

		if ( empty( $rows_html ) ) {
			return '';
		}

		return '<div class="oh-docx-table-wrap"><table class="oh-docx-table">' . implode( "\n", $rows_html ) . '</table></div>';
	}

	/**
	 * Best-effort readable text extractor for legacy binary Word 97–2003 (.doc) files.
	 *
	 * @param string $filepath Absolute path to .doc file.
	 * @return string
	 */
	public static function extract_doc_text( $filepath ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = @file_get_contents( $filepath, false, null, 0, 2 * 1024 * 1024 );
		if ( false === $data || '' === $data ) {
			return '';
		}

		// Extract contiguous readable ASCII segments (common in simple Word 97-2003 streams).
		$parts = explode( chr( 0x0D ), $data );
		$lines = array();
		foreach ( $parts as $chunk ) {
			// Skip binary noise segments containing nulls/control chars in high ratio.
			$clean = preg_replace( '/[^\x09\x20-\x7E]/', ' ', $chunk );
			$clean = preg_replace( '/\s{3,}/', ' ', (string) $clean );
			$clean = trim( (string) $clean );

			if ( strlen( $clean ) < 10 ) {
				continue;
			}
			// Require mostly alphanumeric + punctuation characters to avoid binary garbage.
			$alnum = preg_match_all( '/[A-Za-z0-9]/', $clean );
			if ( $alnum / max( 1, strlen( $clean ) ) < 0.65 ) {
				continue;
			}
			// Filter typical OLE/Word header markers.
			if ( preg_match( '/^(Microsoft Word|Normal\.dot|Root Entry|SummaryInformation|WordDocument|CompObj)/i', $clean ) ) {
				continue;
			}

			$lines[] = $clean;
		}

		$joined = trim( implode( "\n\n", $lines ) );
		if ( strlen( $joined ) < 40 ) {
			return '';
		}

		return substr( $joined, 0, 40000 );
	}
}
