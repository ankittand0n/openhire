<?php
/**
 * Security helpers: capability checks, private resume storage, validation, and safe downloads.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Security {

	/**
	 * Folder name inside wp-content/uploads/.
	 */
	const UPLOAD_FOLDER = 'openhire-private';

	/**
	 * Check whether the current user can manage OpenHire.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'openhire_manage' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Get absolute path to the private resume upload directory.
	 *
	 * @return string
	 */
	public static function get_private_upload_dir() {
		$upload_dir = wp_upload_dir();
		return trailingslashit( $upload_dir['basedir'] ) . self::UPLOAD_FOLDER;
	}

	/**
	 * Create private upload dir and write web-server denial files.
	 *
	 * @return bool
	 */
	public static function ensure_private_upload_dir() {
		$dir = self::get_private_upload_dir();

		if ( ! file_exists( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return false;
			}
		}

		$htaccess_path = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess_path ) ) {
			$rules = "# Deny direct public access to candidate resumes\n"
				. "<IfModule mod_authz_core.c>\n"
				. "    Require all denied\n"
				. "</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n"
				. "    Order deny,allow\n"
				. "    Deny from all\n"
				. "</IfModule>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $htaccess_path, $rules );
		}

		$web_config = trailingslashit( $dir ) . 'web.config';
		if ( ! file_exists( $web_config ) ) {
			$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
				. "<configuration>\n"
				. "  <system.webServer>\n"
				. "    <authorization>\n"
				. "      <deny users=\"*\" />\n"
				. "    </authorization>\n"
				. "  </system.webServer>\n"
				. "</configuration>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $web_config, $xml );
		}

		$index_php = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index_php ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $index_php, "<?php\n// Silence is golden.\n" );
		}

		return is_dir( $dir ) && is_writable( $dir );
	}

	/**
	 * Allowed resume extensions and MIME types.
	 *
	 * @return array<string, string>
	 */
	public static function allowed_mimes() {
		return array(
			'pdf'  => 'application/pdf',
			'doc'  => 'application/msword',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		);
	}

	/**
	 * Validate and store an uploaded resume file in the private directory.
	 *
	 * @param array<string, mixed> $file Single entry from $_FILES.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function handle_resume_upload( $file ) {
		if ( empty( $file ) || ! isset( $file['error'] ) ) {
			return new WP_Error( 'missing_file', 'Please upload your resume (PDF, DOC, or DOCX).' );
		}

		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'upload_error', self::upload_error_message( (int) $file['error'] ) );
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $size <= 0 ) {
			return new WP_Error( 'empty_file', 'The uploaded file appears to be empty.' );
		}
		if ( $size > OPENHIRE_MAX_UPLOAD_BYTES ) {
			return new WP_Error( 'file_too_large', 'Resume file must be 5 MB or smaller.' );
		}

		$original_name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		$tmp_name      = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';

		if ( empty( $original_name ) || empty( $tmp_name ) || ! is_uploaded_file( $tmp_name ) ) {
			return new WP_Error( 'invalid_upload', 'Invalid file upload received.' );
		}

		$allowed  = self::allowed_mimes();
		$checked  = wp_check_filetype_and_ext( $tmp_name, $original_name, $allowed );
		$ext      = isset( $checked['ext'] ) ? strtolower( (string) $checked['ext'] ) : '';
		$mime     = isset( $checked['type'] ) ? (string) $checked['type'] : '';

		if ( empty( $ext ) || ! array_key_exists( $ext, $allowed ) ) {
			return new WP_Error( 'invalid_type', 'Only PDF, DOC, and DOCX resume files are allowed.' );
		}

		// Extra server-side MIME sniff when fileinfo is available.
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$detected = finfo_file( $finfo, $tmp_name );
				finfo_close( $finfo );

				$accepted_detected = array(
					'application/pdf',
					'application/x-pdf',
					'application/msword',
					'application/vnd.ms-office',
					'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
					'application/zip', // Many .docx files report as zip.
					'application/octet-stream',
				);

				if ( $detected && ! in_array( $detected, $accepted_detected, true ) ) {
					return new WP_Error( 'mime_mismatch', 'The file contents do not match an allowed resume format (PDF, DOC, DOCX).' );
				}
			}
		}

		if ( ! self::ensure_private_upload_dir() ) {
			return new WP_Error( 'storage_unavailable', 'Private resume storage directory could not be created. Please contact the site administrator.' );
		}

		$stored_name = wp_generate_uuid4() . '.' . $ext;
		$dest_path   = trailingslashit( self::get_private_upload_dir() ) . $stored_name;

		if ( ! @move_uploaded_file( $tmp_name, $dest_path ) ) {
			return new WP_Error( 'move_failed', 'Could not save the uploaded resume. Please try again.' );
		}

		@chmod( $dest_path, 0640 );

		return array(
			'filename'      => $stored_name,
			'original_name' => $original_name,
			'mime'          => $mime ? $mime : $allowed[ $ext ],
			'size'          => $size,
		);
	}

	/**
	 * Safely resolve a stored resume filename inside the private upload directory.
	 *
	 * @param string $filename Stored filename.
	 * @return string|false Absolute path if valid and exists, false otherwise.
	 */
	public static function resolve_resume_path( $filename ) {
		$basename = basename( (string) $filename );
		if ( empty( $basename ) || $basename !== $filename ) {
			return false;
		}

		$dir      = realpath( self::get_private_upload_dir() );
		$filepath = realpath( trailingslashit( self::get_private_upload_dir() ) . $basename );

		if ( false === $dir || false === $filepath ) {
			return false;
		}

		if ( strpos( $filepath, $dir . DIRECTORY_SEPARATOR ) !== 0 ) {
			return false;
		}

		return is_file( $filepath ) ? $filepath : false;
	}

	/**
	 * Delete a stored resume file.
	 *
	 * @param string $filename Stored filename.
	 */
	public static function delete_resume_file( $filename ) {
		$path = self::resolve_resume_path( $filename );
		if ( $path ) {
			@unlink( $path );
		}
	}

	/**
	 * Human-readable PHP upload error message.
	 *
	 * @param int $code PHP upload error constant.
	 * @return string
	 */
	private static function upload_error_message( $code ) {
		switch ( $code ) {
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return 'The uploaded resume exceeds the maximum allowed file size.';
			case UPLOAD_ERR_PARTIAL:
				return 'The resume upload was interrupted. Please try again.';
			case UPLOAD_ERR_NO_FILE:
				return 'Please choose a resume file to upload.';
			default:
				return 'An unexpected error occurred while uploading the resume.';
		}
	}
}
