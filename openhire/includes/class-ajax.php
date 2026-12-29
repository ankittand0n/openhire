<?php
/**
 * AJAX and authenticated download handlers for OpenHire POC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Ajax {

	/**
	 * Register WordPress hooks.
	 */
	public static function init() {
		// Public application submission.
		add_action( 'wp_ajax_openhire_submit_application', array( __CLASS__, 'submit_application' ) );
		add_action( 'wp_ajax_nopriv_openhire_submit_application', array( __CLASS__, 'submit_application' ) );

		// Admin AJAX actions.
		add_action( 'wp_ajax_openhire_save_job', array( __CLASS__, 'save_job' ) );
		add_action( 'wp_ajax_openhire_delete_job', array( __CLASS__, 'delete_job' ) );
		add_action( 'wp_ajax_openhire_update_job_status', array( __CLASS__, 'update_job_status' ) );
		add_action( 'wp_ajax_openhire_update_application_status', array( __CLASS__, 'update_application_status' ) );
		add_action( 'wp_ajax_openhire_delete_application', array( __CLASS__, 'delete_application' ) );
		add_action( 'wp_ajax_openhire_admin_add_application', array( __CLASS__, 'admin_add_application' ) );
		add_action( 'wp_ajax_openhire_preview_resume', array( __CLASS__, 'preview_resume' ) );

		// Bulk upload & rule-based auto-fill endpoints (no AI API required).
		add_action( 'wp_ajax_openhire_bulk_parse_resume', array( __CLASS__, 'bulk_parse_resume' ) );
		add_action( 'wp_ajax_openhire_bulk_import_applications', array( __CLASS__, 'bulk_import_applications' ) );
		add_action( 'wp_ajax_openhire_bulk_discard_staged', array( __CLASS__, 'bulk_discard_staged' ) );

		// No-reload live filter, sample seeder & appearance AJAX endpoints.
		add_action( 'wp_ajax_openhire_filter_jobs', array( __CLASS__, 'filter_jobs' ) );
		add_action( 'wp_ajax_openhire_filter_applications', array( __CLASS__, 'filter_applications' ) );
		add_action( 'wp_ajax_openhire_seed_samples_ajax', array( __CLASS__, 'seed_samples_ajax' ) );
		add_action( 'wp_ajax_openhire_save_appearance_ajax', array( __CLASS__, 'save_appearance_ajax' ) );
		add_action( 'wp_ajax_openhire_save_branding_ajax', array( __CLASS__, 'save_branding_ajax' ) );
		add_action( 'wp_ajax_openhire_check_updates', array( __CLASS__, 'check_updates' ) );
		add_action( 'wp_ajax_openhire_recalculate_matches', array( __CLASS__, 'recalculate_matches' ) );

		// Secure authenticated resume view (inline) & download endpoints.
		add_action( 'admin_post_openhire_view_resume', array( __CLASS__, 'view_resume' ) );
		add_action( 'admin_post_openhire_download_resume', array( __CLASS__, 'download_resume' ) );

		// Seed sample vacancies & fallback settings actions.
		add_action( 'admin_post_openhire_seed_samples', array( __CLASS__, 'seed_samples' ) );
		add_action( 'admin_post_openhire_save_appearance', array( __CLASS__, 'save_appearance' ) );
		add_action( 'admin_post_openhire_save_branding', array( __CLASS__, 'save_branding' ) );
	}

	/**
	 * Public (and logged-in) applicant submission handler.
	 */
	public static function submit_application() {
		check_ajax_referer( 'openhire_public_apply', 'nonce' );

		// Simple honeypot check against bots.
		$honeypot = isset( $_POST['company_website'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['company_website'] ) ) ) : '';
		if ( ! empty( $honeypot ) ) {
			wp_send_json_success( array( 'message' => 'Thank you. Your application has been received.' ) );
		}

		$result = self::process_application_payload( 'portal', true );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		$brand = OpenHire_Branding::get_settings();
		wp_send_json_success(
			array(
				'message'        => sprintf( 'Application submitted successfully. The hiring team at %s will review your profile.', $brand['org_name'] ),
				'application_id' => $result,
			)
		);
	}

	/**
	 * Admin manual resume upload / add applicant.
	 */
	public static function admin_add_application() {
		self::require_admin_ajax();

		$result = self::process_application_payload( 'manual', false );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'message'        => 'Candidate and resume added successfully.',
				'application_id' => $result,
			)
		);
	}

	/**
	 * Shared validation + upload + insert helper.
	 *
	 * @param string $source         'portal' or 'manual'.
	 * @param bool   $require_open   Whether the target job must be open.
	 * @return int|WP_Error
	 */
	private static function process_application_payload( $source, $require_open ) {
		$job_id           = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		$applicant_name   = isset( $_POST['applicant_name'] ) ? sanitize_text_field( wp_unslash( $_POST['applicant_name'] ) ) : '';
		$email            = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone            = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$experience_years = isset( $_POST['experience_years'] ) ? sanitize_text_field( wp_unslash( $_POST['experience_years'] ) ) : '';
		$current_org      = isset( $_POST['current_org'] ) ? sanitize_text_field( wp_unslash( $_POST['current_org'] ) ) : '';
		$qualification    = isset( $_POST['qualification'] ) ? sanitize_text_field( wp_unslash( $_POST['qualification'] ) ) : '';
		$cover_note       = isset( $_POST['cover_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cover_note'] ) ) : '';

		$job = OpenHire_DB::get_job( $job_id );
		if ( ! $job ) {
			return new WP_Error( 'invalid_job', 'Selected vacancy could not be found.' );
		}
		if ( $require_open && 'open' !== $job->status ) {
			return new WP_Error( 'job_closed', 'This vacancy is no longer accepting applications.' );
		}

		if ( empty( $applicant_name ) || strlen( $applicant_name ) < 2 ) {
			return new WP_Error( 'invalid_name', 'Please enter the applicant full name.' );
		}
		if ( empty( $email ) || ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', 'Please enter a valid email address.' );
		}
		if ( empty( $phone ) ) {
			return new WP_Error( 'invalid_phone', 'Please enter a contact phone number.' );
		}

		if ( $require_open && OpenHire_DB::is_duplicate_application( $job_id, $email ) ) {
			return new WP_Error( 'duplicate_application', 'An application with this email has already been submitted for this role.' );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file   = isset( $_FILES['resume'] ) ? $_FILES['resume'] : array();
		$upload = OpenHire_Security::handle_resume_upload( $file );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}

		$stored_path = OpenHire_Security::resolve_resume_path( $upload['filename'] );
		$resume_text = '';
		if ( $stored_path ) {
			$ext         = strtolower( pathinfo( $upload['original_name'], PATHINFO_EXTENSION ) );
			$resume_text = substr( OpenHire_Parser::extract_text( $stored_path, $ext ), 0, OpenHire_Parser::MAX_TEXT_CHARS );
		}

		$inserted_id = OpenHire_DB::insert_application(
			array(
				'job_id'               => $job_id,
				'applicant_name'       => $applicant_name,
				'email'                => $email,
				'phone'                => $phone,
				'experience_years'     => $experience_years,
				'current_org'          => $current_org,
				'qualification'        => $qualification,
				'cover_note'           => $cover_note,
				'resume_filename'      => $upload['filename'],
				'resume_original_name' => $upload['original_name'],
				'resume_mime'          => $upload['mime'],
				'resume_size'          => $upload['size'],
				'resume_text'          => $resume_text,
				'source'               => $source,
			)
		);

		if ( ! $inserted_id ) {
			OpenHire_Security::delete_resume_file( $upload['filename'] );
			return new WP_Error( 'db_error', 'Could not save the application. Please try again.' );
		}

		return $inserted_id;
	}

	/**
	 * Admin: Create or update a job.
	 */
	public static function save_job() {
		self::require_admin_ajax();

		$job_id          = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		$title           = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$department      = isset( $_POST['department'] ) ? sanitize_text_field( wp_unslash( $_POST['department'] ) ) : 'Teaching';
		$category        = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : 'TGT';
		$subject         = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$brand           = OpenHire_Branding::get_settings();
		$location        = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : $brand['org_name'];
		$employment_type = isset( $_POST['employment_type'] ) ? sanitize_text_field( wp_unslash( $_POST['employment_type'] ) ) : 'Full-Time';
		$experience_min  = isset( $_POST['experience_min'] ) ? sanitize_text_field( wp_unslash( $_POST['experience_min'] ) ) : '';
		$qualifications  = isset( $_POST['qualifications'] ) ? sanitize_textarea_field( wp_unslash( $_POST['qualifications'] ) ) : '';
		$keywords        = isset( $_POST['keywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['keywords'] ) ) : '';
		$description     = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$status          = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'open';

		if ( empty( $title ) ) {
			wp_send_json_error( array( 'message' => 'Job title is required.' ), 400 );
		}

		$valid_statuses = array_keys( OpenHire_DB::job_statuses() );
		if ( ! in_array( $status, $valid_statuses, true ) ) {
			$status = 'open';
		}

		$saved_id = OpenHire_DB::save_job(
			array(
				'title'           => $title,
				'department'      => $department,
				'category'        => $category,
				'subject'         => $subject,
				'location'        => $location,
				'employment_type' => $employment_type,
				'experience_min'  => $experience_min,
				'qualifications'  => $qualifications,
				'keywords'        => $keywords,
				'description'     => $description,
				'status'          => $status,
			),
			$job_id
		);

		if ( false === $saved_id ) {
			wp_send_json_error( array( 'message' => 'Failed to save vacancy.' ), 500 );
		}

		// Re-score existing applications for this vacancy when edited.
		$rescored = $job_id > 0 ? OpenHire_DB::recalculate_job_matches( $saved_id ) : 0;

		wp_send_json_success(
			array(
				'message' => $job_id > 0
					? ( $rescored > 0 ? sprintf( 'Vacancy updated & %d match score(s) refreshed.', $rescored ) : 'Vacancy updated.' )
					: 'Vacancy created.',
				'job_id'  => $saved_id,
			)
		);
	}

	/**
	 * Admin: Quick status toggle for a job.
	 */
	public static function update_job_status() {
		self::require_admin_ajax();
		global $wpdb;

		$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

		if ( ! $job_id || ! array_key_exists( $status, OpenHire_DB::job_statuses() ) ) {
			wp_send_json_error( array( 'message' => 'Invalid vacancy or status.' ), 400 );
		}

		$updated = $wpdb->update(
			OpenHire_DB::jobs_table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $job_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			wp_send_json_error( array( 'message' => 'Could not update vacancy status.' ), 500 );
		}

		wp_send_json_success( array( 'message' => 'Status updated.' ) );
	}

	/**
	 * Admin: Delete a job (and its applications + resume files).
	 */
	public static function delete_job() {
		self::require_admin_ajax();

		$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		if ( ! $job_id ) {
			wp_send_json_error( array( 'message' => 'Invalid vacancy ID.' ), 400 );
		}

		if ( ! OpenHire_DB::delete_job( $job_id ) ) {
			wp_send_json_error( array( 'message' => 'Could not delete vacancy.' ), 500 );
		}

		wp_send_json_success( array( 'message' => 'Vacancy deleted.' ) );
	}

	/**
	 * Admin: Update application status.
	 */
	public static function update_application_status() {
		self::require_admin_ajax();
		global $wpdb;

		$app_id = isset( $_POST['app_id'] ) ? absint( $_POST['app_id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

		if ( ! $app_id || ! array_key_exists( $status, OpenHire_DB::application_statuses() ) ) {
			wp_send_json_error( array( 'message' => 'Invalid application or status.' ), 400 );
		}

		$updated = $wpdb->update(
			OpenHire_DB::applications_table(),
			array( 'status' => $status ),
			array( 'id' => $app_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			wp_send_json_error( array( 'message' => 'Could not update status.' ), 500 );
		}

		wp_send_json_success( array( 'message' => 'Application status updated.' ) );
	}

	/**
	 * Admin: Delete an application and its resume file.
	 */
	public static function delete_application() {
		self::require_admin_ajax();

		$app_id = isset( $_POST['app_id'] ) ? absint( $_POST['app_id'] ) : 0;
		if ( ! $app_id ) {
			wp_send_json_error( array( 'message' => 'Invalid application ID.' ), 400 );
		}

		if ( ! OpenHire_DB::delete_application( $app_id ) ) {
			wp_send_json_error( array( 'message' => 'Could not delete application.' ), 500 );
		}

		wp_send_json_success( array( 'message' => 'Application deleted.' ) );
	}

	/**
	 * Admin: Live-filter vacancies table without full page reload.
	 */
	public static function filter_jobs() {
		self::require_admin_ajax();

		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$dept   = isset( $_POST['department'] ) ? sanitize_text_field( wp_unslash( $_POST['department'] ) ) : '';
		$search = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';

		$jobs = OpenHire_DB::get_jobs(
			array(
				'status'     => $status,
				'department' => $dept,
				'search'     => $search,
			)
		);

		wp_send_json_success(
			array(
				'count'     => count( $jobs ),
				'rows_html' => OpenHire_Admin::get_jobs_rows_html( $jobs ),
			)
		);
	}

	/**
	 * Admin: Live-filter & rank applications table without full page reload.
	 */
	public static function filter_applications() {
		self::require_admin_ajax();

		$job_id  = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$search  = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';
		$orderby = isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : 'newest';

		$apps = OpenHire_DB::get_applications(
			array(
				'job_id'  => $job_id,
				'status'  => $status,
				'search'  => $search,
				'orderby' => $orderby,
			)
		);

		wp_send_json_success(
			array(
				'count'     => count( $apps ),
				'rows_html' => OpenHire_Admin::get_applications_rows_html( $apps ),
			)
		);
	}

	/**
	 * Admin: Recalculate ATS keyword match scores for filtered job or all applications.
	 */
	public static function recalculate_matches() {
		self::require_admin_ajax();

		$job_id = isset( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		$count  = OpenHire_DB::recalculate_job_matches( $job_id );

		wp_send_json_success(
			array(
				'rescored' => $count,
				'message'  => sprintf( 'Recalculated ATS match scores for %d application(s).', $count ),
			)
		);
	}

	/**
	 * Admin: Seed sample Your Organisation vacancies via AJAX (no reload).
	 */
	public static function seed_samples_ajax() {
		self::require_admin_ajax();

		$count = OpenHire_DB::seed_sample_jobs();
		$jobs  = OpenHire_DB::get_jobs();

		wp_send_json_success(
			array(
				'seeded'    => $count,
				'count'     => count( $jobs ),
				'rows_html' => OpenHire_Admin::get_jobs_rows_html( $jobs ),
				'message'   => sprintf( 'Loaded %d sample vacancies.', $count ),
			)
		);
	}

	/**
	 * Admin: Force-check GitHub Releases API for a newer plugin version.
	 */
	public static function check_updates() {
		self::require_admin_ajax();

		$status = OpenHire_Updater::get_status( true );
		if ( ! empty( $status['update_available'] ) && ! empty( $status['has_asset'] ) ) {
			delete_site_transient( 'update_plugins' );
			if ( function_exists( 'wp_update_plugins' ) ) {
				wp_update_plugins();
			}
		}

		wp_send_json_success( $status );
	}

	/**
	 * Admin: Save white-label branding settings via AJAX (no reload).
	 */
	public static function save_branding_ajax() {
		self::require_admin_ajax();

		$saved = OpenHire_Branding::save_settings( $_POST );
		wp_send_json_success(
			array(
				'message'  => 'Branding saved. Switch tabs or refresh to update the WordPress sidebar label.',
				'branding' => $saved,
			)
		);
	}

	/**
	 * Admin: Fallback POST handler for saving branding settings.
	 */
	public static function save_branding() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}
		check_admin_referer( 'openhire_save_branding' );

		OpenHire_Branding::save_settings( $_POST );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => 'openhire-settings',
					'brand_saved' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Admin: Save appearance settings via AJAX and return updated CSS variables.
	 */
	public static function save_appearance_ajax() {
		self::require_admin_ajax();

		OpenHire_Appearance::save_settings( $_POST );
		$admin_colors = OpenHire_Appearance::get_effective_colors( array(), 'admin' );
		$admin_style  = OpenHire_Appearance::build_inline_style( $admin_colors, 'admin' );

		wp_send_json_success(
			array(
				'message'     => 'Appearance settings saved.',
				'admin_style' => $admin_style,
			)
		);
	}

	/**
	 * Admin: Upload & locally parse a single resume in a bulk batch queue.
	 */
	public static function bulk_parse_resume() {
		self::require_admin_ajax();

		$default_job_id = isset( $_POST['default_job_id'] ) ? absint( $_POST['default_job_id'] ) : 0;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file   = isset( $_FILES['resume'] ) ? $_FILES['resume'] : array();
		$upload = OpenHire_Security::handle_resume_upload( $file );
		if ( is_wp_error( $upload ) ) {
			wp_send_json_error( array( 'message' => $upload->get_error_message() ), 400 );
		}

		$path = OpenHire_Security::resolve_resume_path( $upload['filename'] );
		if ( ! $path ) {
			OpenHire_Security::delete_resume_file( $upload['filename'] );
			wp_send_json_error( array( 'message' => 'Could not access uploaded file for parsing.' ), 500 );
		}

		$jobs   = OpenHire_DB::get_jobs();
		$parsed = OpenHire_Parser::parse_resume( $path, $upload['original_name'], $jobs, $default_job_id );

		$token = wp_generate_uuid4();
		set_transient(
			'openhire_staged_' . $token,
			array(
				'user_id'       => get_current_user_id(),
				'filename'      => $upload['filename'],
				'original_name' => $upload['original_name'],
				'mime'          => $upload['mime'],
				'size'          => $upload['size'],
				'resume_text'   => $parsed['resume_text'],
			),
			2 * HOUR_IN_SECONDS
		);

		$is_duplicate = ( ! empty( $parsed['job_id'] ) && ! empty( $parsed['email'] ) )
			? OpenHire_DB::is_duplicate_application( (int) $parsed['job_id'], $parsed['email'] )
			: false;

		wp_send_json_success(
			array(
				'token'            => $token,
				'filename'         => $upload['original_name'],
				'size'             => size_format( (int) $upload['size'] ),
				'ext'              => $parsed['ext'],
				'job_id'           => (int) $parsed['job_id'],
				'applicant_name'   => $parsed['applicant_name'],
				'email'            => $parsed['email'],
				'phone'            => $parsed['phone'],
				'qualification'    => $parsed['qualification'],
				'experience_years' => $parsed['experience_years'],
				'current_org'      => $parsed['current_org'],
				'confidence'       => $parsed['confidence'],
				'text_extracted'   => (bool) $parsed['text_extracted'],
				'warnings'         => $parsed['warnings'],
				'is_duplicate'     => $is_duplicate,
			)
		);
	}

	/**
	 * Admin: Import reviewed bulk resume rows into openhire_applications.
	 */
	public static function bulk_import_applications() {
		self::require_admin_ajax();

		$raw_rows = isset( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : '';
		$rows     = json_decode( (string) $raw_rows, true );
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			wp_send_json_error( array( 'message' => 'No candidate rows received to import.' ), 400 );
		}

		$allow_duplicates = ! empty( $_POST['allow_duplicates'] );
		$imported         = 0;
		$skipped          = 0;
		$errors           = array();
		$failed_tokens    = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$token = isset( $row['token'] ) ? sanitize_text_field( (string) $row['token'] ) : '';
			$key   = 'openhire_staged_' . $token;
			$stage = $token ? get_transient( $key ) : false;

			if ( ! is_array( $stage ) || (int) $stage['user_id'] !== get_current_user_id() ) {
				$skipped++;
				$failed_tokens[] = $token;
				$errors[]        = 'One staged file expired or was invalid.';
				continue;
			}

			$job_id           = isset( $row['job_id'] ) ? absint( $row['job_id'] ) : 0;
			$applicant_name   = isset( $row['applicant_name'] ) ? sanitize_text_field( (string) $row['applicant_name'] ) : '';
			$email            = isset( $row['email'] ) ? sanitize_email( (string) $row['email'] ) : '';
			$phone            = isset( $row['phone'] ) ? sanitize_text_field( (string) $row['phone'] ) : '';
			$qualification    = isset( $row['qualification'] ) ? sanitize_text_field( (string) $row['qualification'] ) : '';
			$experience_years = isset( $row['experience_years'] ) ? sanitize_text_field( (string) $row['experience_years'] ) : '';
			$current_org      = isset( $row['current_org'] ) ? sanitize_text_field( (string) $row['current_org'] ) : '';

			if ( ! $job_id || ! OpenHire_DB::get_job( $job_id ) ) {
				$skipped++;
				$failed_tokens[] = $token;
				$errors[]        = $stage['original_name'] . ': Invalid vacancy selected.';
				continue;
			}
			if ( '' === $applicant_name ) {
				$skipped++;
				$failed_tokens[] = $token;
				$errors[]        = $stage['original_name'] . ': Candidate name is required.';
				continue;
			}
			if ( '' === $email || ! is_email( $email ) ) {
				$skipped++;
				$failed_tokens[] = $token;
				$errors[]        = $stage['original_name'] . ': Valid email is required.';
				continue;
			}
			if ( ! $allow_duplicates && OpenHire_DB::is_duplicate_application( $job_id, $email ) ) {
				$skipped++;
				$failed_tokens[] = $token;
				$errors[]        = $stage['original_name'] . ': Duplicate application skipped.';
				continue;
			}

			$inserted_id = OpenHire_DB::insert_application(
				array(
					'job_id'               => $job_id,
					'applicant_name'       => $applicant_name,
					'email'                => $email,
					'phone'                => $phone,
					'experience_years'     => $experience_years,
					'current_org'          => $current_org,
					'qualification'        => $qualification,
					'cover_note'           => '',
					'resume_filename'      => $stage['filename'],
					'resume_original_name' => $stage['original_name'],
					'resume_mime'          => $stage['mime'],
					'resume_size'          => (int) $stage['size'],
					'resume_text'          => (string) $stage['resume_text'],
					'source'               => 'bulk',
				)
			);

			if ( $inserted_id ) {
				delete_transient( $key );
				$imported++;
			} else {
				$skipped++;
				$failed_tokens[] = $token;
				$errors[]        = $stage['original_name'] . ': Database insert failed.';
			}
		}

		wp_send_json_success(
			array(
				'imported'      => $imported,
				'skipped'       => $skipped,
				'errors'        => $errors,
				'failed_tokens' => $failed_tokens,
				'message'       => sprintf( 'Imported %d application(s)%s.', $imported, $skipped > 0 ? ', skipped ' . $skipped : '' ),
			)
		);
	}

	/**
	 * Admin: Remove a staged bulk resume file when HR deletes a row before importing.
	 */
	public static function bulk_discard_staged() {
		self::require_admin_ajax();

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$key   = 'openhire_staged_' . $token;
		$stage = $token ? get_transient( $key ) : false;

		if ( is_array( $stage ) && (int) $stage['user_id'] === get_current_user_id() ) {
			if ( ! empty( $stage['filename'] ) ) {
				OpenHire_Security::delete_resume_file( $stage['filename'] );
			}
			delete_transient( $key );
		}

		wp_send_json_success( array( 'discarded' => true ) );
	}

	/**
	 * Admin: Return JSON payload for the inbuilt PDF/DOCX/DOC viewer modal.
	 */
	public static function preview_resume() {
		self::require_admin_ajax();

		$app_id = isset( $_POST['app_id'] ) ? absint( $_POST['app_id'] ) : 0;
		if ( ! $app_id ) {
			wp_send_json_error( array( 'message' => 'Invalid application ID.' ), 400 );
		}

		$app     = OpenHire_DB::get_application( $app_id );
		$payload = OpenHire_Viewer::build_preview( $app );
		if ( is_wp_error( $payload ) ) {
			wp_send_json_error( array( 'message' => $payload->get_error_message() ), 404 );
		}

		wp_send_json_success( $payload );
	}

	/**
	 * Admin: Stream PDF resume inline for embedded iframe preview (same-origin only).
	 */
	public static function view_resume() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'You do not have permission to view resumes.', 'Forbidden', array( 'response' => 403 ) );
		}

		$app_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'openhire_view_' . $app_id );

		$app = OpenHire_DB::get_application( $app_id );
		if ( ! $app || empty( $app->resume_filename ) ) {
			wp_die( 'Resume record not found.', 'Not Found', array( 'response' => 404 ) );
		}

		$path = OpenHire_Security::resolve_resume_path( $app->resume_filename );
		if ( ! $path ) {
			wp_die( 'Resume file is missing from private storage.', 'Not Found', array( 'response' => 404 ) );
		}

		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( 'pdf' !== $ext ) {
			wp_die( 'Only PDF files can be streamed inline. Use the inbuilt preview modal for Word documents.', 'Unsupported Format', array( 'response' => 415 ) );
		}

		$display_name = sanitize_file_name( $app->resume_original_name ? $app->resume_original_name : $app->resume_filename );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $display_name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
	}

	/**
	 * Admin: Stream resume file securely after nonce + capability check.
	 */
	public static function download_resume() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'You do not have permission to download resumes.', 'Forbidden', array( 'response' => 403 ) );
		}

		$app_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'openhire_download_' . $app_id );

		$app = OpenHire_DB::get_application( $app_id );
		if ( ! $app || empty( $app->resume_filename ) ) {
			wp_die( 'Resume record not found.', 'Not Found', array( 'response' => 404 ) );
		}

		$path = OpenHire_Security::resolve_resume_path( $app->resume_filename );
		if ( ! $path ) {
			wp_die( 'Resume file is missing from private storage.', 'Not Found', array( 'response' => 404 ) );
		}

		$download_name = sanitize_file_name( $app->resume_original_name ? $app->resume_original_name : $app->resume_filename );
		$mime          = ! empty( $app->resume_mime ) ? $app->resume_mime : 'application/octet-stream';

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . $download_name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
	}

	/**
	 * Admin: Seed sample Your Organisation vacancies.
	 */
	public static function seed_samples() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}
		check_admin_referer( 'openhire_seed_samples' );

		$count = OpenHire_DB::seed_sample_jobs();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'openhire-jobs',
					'seeded' => $count,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Admin: Save appearance / theme color settings.
	 */
	public static function save_appearance() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}
		check_admin_referer( 'openhire_save_appearance' );

		OpenHire_Appearance::save_settings( $_POST );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => 'openhire-settings',
					'theme_saved' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Verify nonce and capability for admin AJAX calls.
	 */
	private static function require_admin_ajax() {
		check_ajax_referer( 'openhire_admin_nonce', 'nonce' );

		if ( ! OpenHire_Security::can_manage() ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
		}
	}
}
