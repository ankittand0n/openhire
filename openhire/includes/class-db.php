<?php
/**
 * Database schema and CRUD helpers for OpenHire POC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_DB {

	/**
	 * Available departments (configurable in Branding & Setup).
	 *
	 * @return string[]
	 */
	public static function departments() {
		return OpenHire_Branding::get_list( 'departments' );
	}

	/**
	 * Available role levels / categories (configurable in Branding & Setup).
	 *
	 * @return string[]
	 */
	public static function categories() {
		return OpenHire_Branding::get_list( 'categories' );
	}

	/**
	 * Employment types.
	 *
	 * @return string[]
	 */
	public static function employment_types() {
		return array(
			'Full-Time',
			'Part-Time',
			'Contract',
			'Visiting',
		);
	}

	/**
	 * Valid job statuses.
	 *
	 * @return array<string, string>
	 */
	public static function job_statuses() {
		return array(
			'open'   => 'Open',
			'draft'  => 'Draft',
			'closed' => 'Closed',
		);
	}

	/**
	 * Valid application statuses.
	 *
	 * @return array<string, string>
	 */
	public static function application_statuses() {
		return array(
			'new'         => 'New',
			'shortlisted' => 'Shortlisted',
			'rejected'    => 'Rejected',
		);
	}

	/**
	 * Jobs table name.
	 *
	 * @return string
	 */
	public static function jobs_table() {
		global $wpdb;
		return $wpdb->prefix . 'openhire_jobs';
	}

	/**
	 * Applications table name.
	 *
	 * @return string
	 */
	public static function applications_table() {
		global $wpdb;
		return $wpdb->prefix . 'openhire_applications';
	}

	/**
	 * Create custom tables using dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$jobs_table      = self::jobs_table();
		$apps_table      = self::applications_table();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql_jobs = "CREATE TABLE {$jobs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(190) NOT NULL,
			department varchar(100) NOT NULL DEFAULT 'Teaching',
			category varchar(80) NOT NULL DEFAULT 'TGT',
			subject varchar(120) NOT NULL DEFAULT '',
			location varchar(150) NOT NULL DEFAULT 'Your Organisation',
			employment_type varchar(50) NOT NULL DEFAULT 'Full-Time',
			experience_min varchar(60) NOT NULL DEFAULT '',
			qualifications text NOT NULL,
			keywords text NOT NULL,
			description longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY department (department)
		) {$charset_collate};";

		$sql_apps = "CREATE TABLE {$apps_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL,
			applicant_name varchar(160) NOT NULL,
			email varchar(190) NOT NULL,
			phone varchar(40) NOT NULL DEFAULT '',
			experience_years varchar(40) NOT NULL DEFAULT '',
			current_org varchar(190) NOT NULL DEFAULT '',
			qualification varchar(190) NOT NULL DEFAULT '',
			cover_note text NOT NULL,
			resume_filename varchar(190) NOT NULL,
			resume_original_name varchar(255) NOT NULL,
			resume_mime varchar(120) NOT NULL,
			resume_size bigint(20) unsigned NOT NULL DEFAULT 0,
			resume_text longtext NOT NULL,
			match_score smallint(5) unsigned NOT NULL DEFAULT 0,
			match_details text NOT NULL,
			source varchar(30) NOT NULL DEFAULT 'portal',
			status varchar(20) NOT NULL DEFAULT 'new',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id),
			KEY status (status),
			KEY email (email),
			KEY match_score (match_score)
		) {$charset_collate};";

		dbDelta( $sql_jobs );
		dbDelta( $sql_apps );
	}

	/**
	 * Fetch jobs with optional filters and application counts.
	 *
	 * @param array<string, string> $args Filter args (status, department, search).
	 * @return array<int, object>
	 */
	public static function get_jobs( $args = array() ) {
		global $wpdb;

		$jobs_table = self::jobs_table();
		$apps_table = self::applications_table();

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'j.status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['department'] ) ) {
			$where[]  = 'j.department = %s';
			$params[] = $args['department'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(j.title LIKE %s OR j.subject LIKE %s OR j.department LIKE %s OR j.category LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );

		$sql = "SELECT j.*, COUNT(a.id) AS application_count
			FROM {$jobs_table} j
			LEFT JOIN {$apps_table} a ON a.job_id = j.id
			WHERE {$where_sql}
			GROUP BY j.id
			ORDER BY j.created_at DESC, j.id DESC";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$sql = $wpdb->prepare( $sql, $params );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $sql );
	}

	/**
	 * Get single job by ID.
	 *
	 * @param int $job_id Job ID.
	 * @return object|null
	 */
	public static function get_job( $job_id ) {
		global $wpdb;
		$jobs_table = self::jobs_table();

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$jobs_table} WHERE id = %d", absint( $job_id ) )
		);
	}

	/**
	 * Insert or update a job.
	 *
	 * @param array<string, mixed> $data Sanitized job data.
	 * @param int                  $job_id Existing ID to update, or 0 to insert.
	 * @return int|false Job ID on success, false on error.
	 */
	public static function save_job( $data, $job_id = 0 ) {
		global $wpdb;
		$table = self::jobs_table();
		$now   = current_time( 'mysql' );

		$row = array(
			'title'           => $data['title'],
			'department'      => $data['department'],
			'category'        => $data['category'],
			'subject'         => $data['subject'],
			'location'        => $data['location'],
			'employment_type' => $data['employment_type'],
			'experience_min'  => $data['experience_min'],
			'qualifications'  => $data['qualifications'],
			'keywords'        => isset( $data['keywords'] ) ? $data['keywords'] : '',
			'description'     => $data['description'],
			'status'          => $data['status'],
			'updated_at'      => $now,
		);

		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		if ( $job_id > 0 ) {
			$updated = $wpdb->update( $table, $row, array( 'id' => absint( $job_id ) ), $formats, array( '%d' ) );
			return false === $updated ? false : absint( $job_id );
		}

		$row['created_by'] = get_current_user_id();
		$row['created_at'] = $now;
		$formats[]         = '%d';
		$formats[]         = '%s';

		$inserted = $wpdb->insert( $table, $row, $formats );
		return $inserted ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Delete a job and optionally its applications & resume files.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	public static function delete_job( $job_id ) {
		global $wpdb;
		$job_id = absint( $job_id );

		$apps = self::get_applications( array( 'job_id' => $job_id ) );
		foreach ( $apps as $app ) {
			self::delete_application( (int) $app->id );
		}

		$deleted = $wpdb->delete( self::jobs_table(), array( 'id' => $job_id ), array( '%d' ) );
		return false !== $deleted;
	}

	/**
	 * Fetch applications with joined job info.
	 *
	 * @param array<string, mixed> $args Filters (job_id, status, search, limit).
	 * @return array<int, object>
	 */
	public static function get_applications( $args = array() ) {
		global $wpdb;

		$apps_table = self::applications_table();
		$jobs_table = self::jobs_table();

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['job_id'] ) ) {
			$where[]  = 'a.job_id = %d';
			$params[] = absint( $args['job_id'] );
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'a.status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(a.applicant_name LIKE %s OR a.email LIKE %s OR a.phone LIKE %s OR a.qualification LIKE %s OR j.title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$limit_sql = '';
		if ( ! empty( $args['limit'] ) ) {
			$limit_sql = $wpdb->prepare( ' LIMIT %d', absint( $args['limit'] ) );
		}

		$order_sql = 'ORDER BY a.created_at DESC, a.id DESC';
		if ( ! empty( $args['orderby'] ) ) {
			if ( 'score_desc' === $args['orderby'] ) {
				$order_sql = 'ORDER BY a.match_score DESC, a.created_at DESC';
			} elseif ( 'score_asc' === $args['orderby'] ) {
				$order_sql = 'ORDER BY a.match_score ASC, a.created_at DESC';
			}
		}

		$sql = "SELECT a.*, j.title AS job_title, j.department AS job_department, j.category AS job_category
			FROM {$apps_table} a
			LEFT JOIN {$jobs_table} j ON j.id = a.job_id
			WHERE {$where_sql}
			{$order_sql}{$limit_sql}";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$sql = $wpdb->prepare( $sql, $params );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $sql );
	}

	/**
	 * Fetch a single application.
	 *
	 * @param int $app_id Application ID.
	 * @return object|null
	 */
	public static function get_application( $app_id ) {
		global $wpdb;

		$apps_table = self::applications_table();
		$jobs_table = self::jobs_table();

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.*, j.title AS job_title, j.department AS job_department, j.category AS job_category
				FROM {$apps_table} a
				LEFT JOIN {$jobs_table} j ON j.id = a.job_id
				WHERE a.id = %d",
				absint( $app_id )
			)
		);
	}

	/**
	 * Insert an application.
	 *
	 * @param array<string, mixed> $data Application row data.
	 * @return int|false Inserted ID or false.
	 */
	public static function insert_application( $data ) {
		global $wpdb;

		$row = array(
			'job_id'               => absint( $data['job_id'] ),
			'applicant_name'       => $data['applicant_name'],
			'email'                => $data['email'],
			'phone'                => $data['phone'],
			'experience_years'     => $data['experience_years'],
			'current_org'          => $data['current_org'],
			'qualification'        => $data['qualification'],
			'cover_note'           => $data['cover_note'],
			'resume_filename'      => $data['resume_filename'],
			'resume_original_name' => $data['resume_original_name'],
			'resume_mime'          => $data['resume_mime'],
			'resume_size'          => absint( $data['resume_size'] ),
			'resume_text'          => isset( $data['resume_text'] ) ? (string) $data['resume_text'] : '',
			'match_score'          => isset( $data['match_score'] ) ? absint( $data['match_score'] ) : 0,
			'match_details'        => isset( $data['match_details'] ) ? (string) $data['match_details'] : '',
			'source'               => isset( $data['source'] ) ? $data['source'] : 'portal',
			'status'               => 'new',
			'created_at'           => current_time( 'mysql' ),
		);

		$inserted = $wpdb->insert(
			self::applications_table(),
			$row,
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( $inserted ) {
			$app_id = (int) $wpdb->insert_id;
			if ( ! isset( $data['match_score'] ) ) {
				self::recalculate_match( $app_id );
			}
			return $app_id;
		}

		return false;
	}

	/**
	 * Compute and store ATS keyword match score for a single application.
	 *
	 * @param int $app_id Application ID.
	 * @return array<string, mixed>|null Match breakdown or null.
	 */
	public static function recalculate_match( $app_id ) {
		global $wpdb;
		$app = self::get_application( $app_id );
		if ( ! $app ) {
			return null;
		}
		$job = self::get_job( (int) $app->job_id );
		if ( ! $job ) {
			return null;
		}

		$resume_text = isset( $app->resume_text ) ? (string) $app->resume_text : '';
		// Lazily extract text for older applications uploaded before v0.4.0.
		if ( '' === trim( $resume_text ) && ! empty( $app->resume_filename ) ) {
			$path = OpenHire_Security::resolve_resume_path( $app->resume_filename );
			if ( $path ) {
				$ext         = strtolower( pathinfo( $app->resume_original_name ? $app->resume_original_name : $app->resume_filename, PATHINFO_EXTENSION ) );
				$resume_text = substr( OpenHire_Parser::extract_text( $path, $ext ), 0, OpenHire_Parser::MAX_TEXT_CHARS );
			}
		}

		$result = OpenHire_Matcher::score(
			$job,
			$resume_text,
			array(
				'qualification'    => $app->qualification,
				'experience_years' => $app->experience_years,
				'current_org'      => $app->current_org,
				'cover_note'       => $app->cover_note,
			)
		);

		$wpdb->update(
			self::applications_table(),
			array(
				'resume_text'   => $resume_text,
				'match_score'   => (int) $result['score'],
				'match_details' => wp_json_encode( $result ),
			),
			array( 'id' => absint( $app_id ) ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		return $result;
	}

	/**
	 * Recalculate match scores for all applications of a job (or all jobs when 0).
	 *
	 * @param int $job_id Job ID (0 = all applications).
	 * @return int Number of applications re-scored.
	 */
	public static function recalculate_job_matches( $job_id = 0 ) {
		$args = $job_id > 0 ? array( 'job_id' => absint( $job_id ) ) : array();
		$apps = self::get_applications( $args );
		$n    = 0;
		foreach ( $apps as $app ) {
			if ( null !== self::recalculate_match( (int) $app->id ) ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Check if email already applied for the same job.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $email  Email address.
	 * @return bool
	 */
	public static function is_duplicate_application( $job_id, $email ) {
		global $wpdb;
		$table = self::applications_table();

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE job_id = %d AND LOWER(email) = LOWER(%s)",
				absint( $job_id ),
				$email
			)
		);

		return (int) $count > 0;
	}

	/**
	 * Delete an application and its stored resume file.
	 *
	 * @param int $app_id Application ID.
	 * @return bool
	 */
	public static function delete_application( $app_id ) {
		global $wpdb;
		$app = self::get_application( $app_id );
		if ( ! $app ) {
			return false;
		}

		if ( ! empty( $app->resume_filename ) ) {
			OpenHire_Security::delete_resume_file( $app->resume_filename );
		}

		$deleted = $wpdb->delete( self::applications_table(), array( 'id' => absint( $app_id ) ), array( '%d' ) );
		return false !== $deleted;
	}

	/**
	 * Compute dashboard overview statistics.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_stats() {
		global $wpdb;
		$jobs_table = self::jobs_table();
		$apps_table = self::applications_table();

		$total_jobs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$jobs_table}" );
		$open_jobs  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$jobs_table} WHERE status = %s", 'open' ) );
		$total_apps = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$apps_table}" );
		$shortlist  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$apps_table} WHERE status = %s", 'shortlisted' ) );
		$new_apps   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$apps_table} WHERE status = %s", 'new' ) );

		$by_dept = $wpdb->get_results(
			"SELECT j.department, COUNT(a.id) AS total
			FROM {$jobs_table} j
			LEFT JOIN {$apps_table} a ON a.job_id = j.id
			GROUP BY j.department
			ORDER BY total DESC, j.department ASC"
		);

		return array(
			'total_jobs'  => $total_jobs,
			'open_jobs'   => $open_jobs,
			'total_apps'  => $total_apps,
			'shortlisted' => $shortlist,
			'new_apps'    => $new_apps,
			'by_dept'     => is_array( $by_dept ) ? $by_dept : array(),
		);
	}

	/**
	 * Seed neutral sample vacancies using the user's configured Organisation Name.
	 *
	 * @return int Number of jobs inserted.
	 */
	public static function seed_sample_jobs() {
		$brand = OpenHire_Branding::get_settings();
		$org   = $brand['org_name'];

		$samples = array(
			array(
				'title'           => 'Operations Manager',
				'department'      => 'Operations',
				'category'        => 'Manager / Lead',
				'subject'         => 'Process & Logistics',
				'location'        => $org,
				'employment_type' => 'Full-Time',
				'experience_min'  => '4+ years',
				'qualifications'  => 'Bachelor’s degree or MBA in Operations / Management.',
				'description'     => 'Coordinate daily operations, manage vendor schedules, track KPIs, and improve cross-team workflows.',
				'status'          => 'open',
			),
			array(
				'title'           => 'Software Engineer',
				'department'      => 'Engineering',
				'category'        => 'Mid-Level',
				'subject'         => 'Web / Backend',
				'location'        => $org,
				'employment_type' => 'Full-Time',
				'experience_min'  => '2+ years',
				'qualifications'  => 'B.Tech. / B.E. / MCA or equivalent practical experience.',
				'description'     => 'Build and maintain reliable web applications, APIs, and automated tests in collaboration with product and design.',
				'status'          => 'open',
			),
			array(
				'title'           => 'Accounts Executive',
				'department'      => 'Finance',
				'category'        => 'Executive',
				'subject'         => 'Accounting & Compliance',
				'location'        => $org,
				'employment_type' => 'Full-Time',
				'experience_min'  => '2–4 years',
				'qualifications'  => 'B.Com. / M.Com. with experience in bookkeeping, billing, and tax reconciliation.',
				'description'     => 'Handle daily ledgers, invoicing, vendor payouts, payroll coordination, and audit-ready financial reports.',
				'status'          => 'open',
			),
			array(
				'title'           => 'HR & Talent Coordinator',
				'department'      => 'Human Resources',
				'category'        => 'Mid-Level',
				'subject'         => 'Recruitment',
				'location'        => $org,
				'employment_type' => 'Full-Time',
				'experience_min'  => '1–3 years',
				'qualifications'  => 'Graduate in any discipline; strong verbal and written communication.',
				'description'     => 'Screen incoming applications, schedule interviews, coordinate onboarding, and maintain accurate candidate records.',
				'status'          => 'open',
			),
			array(
				'title'           => 'Customer Support Specialist',
				'department'      => 'Support',
				'category'        => 'Junior / Entry',
				'subject'         => 'Client Success',
				'location'        => $org,
				'employment_type' => 'Full-Time',
				'experience_min'  => '1+ year',
				'qualifications'  => 'Graduate with strong problem-solving and customer communication skills.',
				'description'     => 'Respond to customer inquiries promptly, document recurring issues, and ensure high satisfaction across channels.',
				'status'          => 'open',
			),
		);

		$count = 0;
		foreach ( $samples as $job ) {
			if ( self::save_job( $job ) ) {
				$count++;
			}
		}

		return $count;
	}
}
