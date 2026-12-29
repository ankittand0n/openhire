<?php
/**
 * WordPress Admin UI for OpenHire.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Admin {

	/**
	 * Page hook suffixes registered by this plugin.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Register OpenHire admin menu and submenus.
	 */
	public static function register_menu() {
		$cap      = current_user_can( 'openhire_manage' ) ? 'openhire_manage' : 'manage_options';
		$brand    = OpenHire_Branding::get_settings();
		$app_name = $brand['app_name'];

		self::$hooks[] = add_menu_page(
			$app_name . ' – Recruitment Dashboard',
			$app_name,
			$cap,
			'openhire',
			array( __CLASS__, 'render_overview' ),
			'dashicons-groups',
			26
		);

		self::$hooks[] = add_submenu_page(
			'openhire',
			'Overview – ' . $app_name,
			'Overview',
			$cap,
			'openhire',
			array( __CLASS__, 'render_overview' )
		);

		self::$hooks[] = add_submenu_page(
			'openhire',
			'Vacancies – ' . $app_name,
			'Vacancies',
			$cap,
			'openhire-jobs',
			array( __CLASS__, 'render_jobs' )
		);

		self::$hooks[] = add_submenu_page(
			'openhire',
			'Applications – ' . $app_name,
			'Applications',
			$cap,
			'openhire-applications',
			array( __CLASS__, 'render_applications' )
		);

		self::$hooks[] = add_submenu_page(
			'openhire',
			'Bulk Upload CVs – ' . $app_name,
			'Bulk Upload',
			$cap,
			'openhire-bulk-upload',
			array( __CLASS__, 'render_bulk_upload' )
		);

		self::$hooks[] = add_submenu_page(
			'openhire',
			'Branding & Settings – ' . $app_name,
			'Branding & Setup',
			$cap,
			'openhire-settings',
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Load admin CSS/JS only on OpenHire pages.
	 *
	 * @param string $hook_suffix Current admin screen hook.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, self::$hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'openhire-admin',
			OPENHIRE_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			OPENHIRE_VERSION
		);

		wp_enqueue_script(
			'openhire-admin',
			OPENHIRE_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			OPENHIRE_VERSION,
			true
		);

		$brand = OpenHire_Branding::get_settings();
		wp_localize_script(
			'openhire-admin',
			'openHireAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'openhire_admin_nonce' ),
				'maxBytes' => OPENHIRE_MAX_UPLOAD_BYTES,
				'orgName'  => $brand['org_name'],
			)
		);
	}

	/**
	 * Render shared top header / tabs.
	 *
	 * @param string $active Active page slug.
	 * @param string $title  Page title.
	 * @param string $sub    Subtitle text.
	 */
	private static function render_header( $active, $title, $sub ) {
		$brand = OpenHire_Branding::get_settings();
		$cached_release = get_transient( OpenHire_Updater::CACHE_KEY );
		$has_update     = is_array( $cached_release ) && ! empty( $cached_release['version'] ) && version_compare( $cached_release['version'], OPENHIRE_VERSION, '>' );
		$tabs           = array(
			'openhire'              => 'Overview',
			'openhire-jobs'         => 'Vacancies',
			'openhire-applications' => 'Applications',
			'openhire-bulk-upload'  => 'Bulk Upload',
			'openhire-settings'     => 'Branding & Setup',
		);
		?>
		<div class="oh-header">
			<div class="oh-header-brand">
				<div class="oh-logo-mark" data-oh-header-logo>
					<?php if ( ! empty( $brand['logo_url'] ) ) : ?>
						<img src="<?php echo esc_url( $brand['logo_url'] ); ?>" alt="<?php echo esc_attr( $brand['app_name'] ); ?>">
					<?php else : ?>
						<?php echo esc_html( $brand['monogram'] ); ?>
					<?php endif; ?>
				</div>
				<div>
					<div class="oh-brand-eyebrow">
						<span data-oh-header-app><?php echo esc_html( strtoupper( $brand['app_name'] ) ); ?></span> &middot;
						<span data-oh-header-org><?php echo esc_html( strtoupper( $brand['org_name'] ) ); ?></span>
						<span class="oh-poc-badge">v<?php echo esc_html( OPENHIRE_VERSION ); ?></span>
					</div>
					<h1 class="oh-page-title"><?php echo esc_html( $title ); ?></h1>
					<p class="oh-page-subtitle"><?php echo esc_html( $sub ); ?></p>
				</div>
			</div>
			<nav class="oh-tabs" aria-label="<?php echo esc_attr( $brand['app_name'] ); ?> Navigation">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a
						href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"
						class="oh-tab <?php echo $active === $slug ? 'is-active' : ''; ?>"
					>
						<?php echo esc_html( $label ); ?>
						<?php if ( 'openhire-settings' === $slug && $has_update ) : ?>
							<span class="oh-update-dot" title="Update available"></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
		<div class="oh-toast-container" id="oh-toast-container" aria-live="polite"></div>
		<?php
	}

	/**
	 * Render Vacancies table rows HTML (shared by SSR and AJAX live filtering).
	 *
	 * @param array<int, object> $jobs Job rows.
	 * @return string
	 */
	public static function get_jobs_rows_html( $jobs ) {
		ob_start();
		foreach ( $jobs as $job ) {
			$job_json = wp_json_encode(
				array(
					'id'              => (int) $job->id,
					'title'           => $job->title,
					'department'      => $job->department,
					'category'        => $job->category,
					'subject'         => $job->subject,
					'location'        => $job->location,
					'employment_type' => $job->employment_type,
					'experience_min'  => $job->experience_min,
					'qualifications'  => $job->qualifications,
					'keywords'        => isset( $job->keywords ) ? $job->keywords : '',
					'description'     => $job->description,
					'status'          => $job->status,
				)
			);
			?>
			<tr data-oh-job-row="<?php echo esc_attr( (string) $job->id ); ?>">
				<td>
					<strong><?php echo esc_html( $job->title ); ?></strong>
					<div class="oh-cell-sub">
						<?php echo esc_html( $job->employment_type ); ?>
						<?php if ( ! empty( $job->subject ) ) : ?>
							&middot; <?php echo esc_html( $job->subject ); ?>
						<?php endif; ?>
					</div>
				</td>
				<td><?php echo esc_html( $job->department ); ?></td>
				<td><span class="oh-tag"><?php echo esc_html( $job->category ); ?></span></td>
				<td><?php echo esc_html( $job->experience_min ? $job->experience_min : '—' ); ?></td>
				<td>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-applications&job_id=' . (int) $job->id ) ); ?>" class="oh-count-pill">
						<?php echo esc_html( (string) (int) $job->application_count ); ?>
					</a>
				</td>
				<td>
					<select
						class="oh-status-select oh-status-<?php echo esc_attr( $job->status ); ?>"
						data-oh-job-status
						data-job-id="<?php echo esc_attr( (string) $job->id ); ?>"
					>
						<?php foreach ( OpenHire_DB::job_statuses() as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $job->status, $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
				<td class="oh-actions-cell">
					<button
						type="button"
						class="oh-btn oh-btn-sm oh-btn-ghost"
						data-oh-edit-job="<?php echo esc_attr( (string) $job_json ); ?>"
					>Edit</button>
					<button
						type="button"
						class="oh-btn oh-btn-sm oh-btn-danger"
						data-oh-delete-job="<?php echo esc_attr( (string) $job->id ); ?>"
						data-job-title="<?php echo esc_attr( $job->title ); ?>"
					>Delete</button>
				</td>
			</tr>
			<?php
		}
		return (string) ob_get_clean();
	}

	/**
	 * Render Applications table rows HTML (shared by SSR and AJAX live filtering).
	 *
	 * @param array<int, object> $apps Application rows.
	 * @return string
	 */
	public static function get_applications_rows_html( $apps ) {
		ob_start();
		foreach ( $apps as $app ) {
			$dl_url   = add_query_arg(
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
			$m_score    = isset( $app->match_score ) ? (int) $app->match_score : 0;
			$m_has_text = isset( $match_raw['has_text'] ) ? (bool) $match_raw['has_text'] : true;
			$m_tier     = isset( $match_raw['tier'] ) ? $match_raw['tier'] : OpenHire_Matcher::tier_for_score( $m_score, $m_has_text );
			$m_matched  = isset( $match_raw['matched'] ) && is_array( $match_raw['matched'] ) ? count( $match_raw['matched'] ) : 0;
			$m_missing  = isset( $match_raw['missing'] ) && is_array( $match_raw['missing'] ) ? count( $match_raw['missing'] ) : 0;
			$m_total    = $m_matched + $m_missing;
			$app_json   = wp_json_encode(
				array(
					'id'                   => (int) $app->id,
					'applicant_name'       => $app->applicant_name,
					'email'                => $app->email,
					'phone'                => $app->phone,
					'job_title'            => $app->job_title ? $app->job_title : 'Deleted Role',
					'job_department'       => $app->job_department,
					'experience_years'     => $app->experience_years,
					'current_org'          => $app->current_org,
					'qualification'        => $app->qualification,
					'cover_note'           => $app->cover_note,
					'resume_original_name' => $app->resume_original_name,
					'resume_size'          => size_format( (int) $app->resume_size ),
					'download_url'         => $dl_url,
					'created_at'           => date_i18n( 'd M Y, h:i A', strtotime( $app->created_at ) ),
					'status'               => ucfirst( $app->status ),
					'source'               => ucfirst( $app->source ),
					'match_score'          => $m_has_text ? ( $m_score . '%' ) : 'No text',
				)
			);
			?>
			<tr data-oh-app-row="<?php echo esc_attr( (string) $app->id ); ?>">
				<td>
					<strong><?php echo esc_html( $app->applicant_name ); ?></strong>
					<div class="oh-cell-sub"><?php echo esc_html( $app->email ); ?> &middot; <?php echo esc_html( $app->phone ); ?></div>
				</td>
				<td>
					<strong><?php echo esc_html( $app->job_title ? $app->job_title : 'Deleted Role' ); ?></strong>
					<?php if ( ! empty( $app->job_department ) ) : ?>
						<div class="oh-cell-sub"><?php echo esc_html( $app->job_department ); ?></div>
					<?php endif; ?>
				</td>
				<td>
					<button
						type="button"
						class="oh-match-btn oh-match-<?php echo esc_attr( $m_tier ); ?>"
						data-oh-preview-resume="<?php echo esc_attr( (string) $app->id ); ?>"
						title="Click to inspect matched and missing keywords"
					>
						<span class="oh-match-pct"><?php echo $m_has_text ? esc_html( $m_score . '%' ) : 'N/A'; ?></span>
						<span class="oh-match-bar"><span style="width:<?php echo esc_attr( (string) ( $m_has_text ? $m_score : 0 ) ); ?>%;"></span></span>
					</button>
					<div class="oh-cell-sub">
						<?php if ( ! $m_has_text ) : ?>
							Scanned / no text
						<?php elseif ( $m_total > 0 ) : ?>
							<?php echo esc_html( $m_matched . '/' . $m_total . ' keywords' ); ?>
						<?php else : ?>
							Click Recalculate
						<?php endif; ?>
					</div>
				</td>
				<td>
					<div><?php echo esc_html( $app->qualification ? $app->qualification : '—' ); ?></div>
					<?php if ( ! empty( $app->experience_years ) ) : ?>
						<div class="oh-cell-sub">Exp: <?php echo esc_html( $app->experience_years ); ?></div>
					<?php endif; ?>
				</td>
				<td><span class="oh-tag"><?php echo esc_html( ucfirst( $app->source ) ); ?></span></td>
				<td>
					<select
						class="oh-status-select oh-status-<?php echo esc_attr( $app->status ); ?>"
						data-oh-app-status
						data-app-id="<?php echo esc_attr( (string) $app->id ); ?>"
					>
						<?php foreach ( OpenHire_DB::application_statuses() as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $app->status, $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
				<td><?php echo esc_html( date_i18n( 'd M Y', strtotime( $app->created_at ) ) ); ?></td>
				<td class="oh-actions-cell">
					<button type="button" class="oh-btn oh-btn-sm oh-btn-primary" data-oh-preview-resume="<?php echo esc_attr( (string) $app->id ); ?>">Preview CV</button>
					<button type="button" class="oh-btn oh-btn-sm oh-btn-ghost" data-oh-view-app="<?php echo esc_attr( (string) $app_json ); ?>">Info</button>
					<button
						type="button"
						class="oh-btn oh-btn-sm oh-btn-danger"
						data-oh-delete-app="<?php echo esc_attr( (string) $app->id ); ?>"
						data-app-name="<?php echo esc_attr( $app->applicant_name ); ?>"
					>Delete</button>
				</td>
			</tr>
			<?php
		}
		return (string) ob_get_clean();
	}

	/**
	 * Compute inline CSS custom-property string for admin wrapper.
	 *
	 * @return string
	 */
	private static function admin_inline_style() {
		$colors = OpenHire_Appearance::get_effective_colors( array(), 'admin' );
		return OpenHire_Appearance::build_inline_style( $colors, 'admin' );
	}

	/**
	 * Overview dashboard screen.
	 */
	public static function render_overview() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}

		$stats  = OpenHire_DB::get_stats();
		$recent = OpenHire_DB::get_applications( array( 'limit' => 6 ) );
		$max_d  = 1;
		foreach ( $stats['by_dept'] as $row ) {
			if ( (int) $row->total > $max_d ) {
				$max_d = (int) $row->total;
			}
		}
		?>
		<div class="wrap oh-wrap" style="<?php echo esc_attr( self::admin_inline_style() ); ?>">
			<?php self::render_header( 'openhire', 'Recruitment Dashboard', 'Live overview of open vacancies and candidate resumes.' ); ?>

			<div class="oh-kpi-grid">
				<div class="oh-kpi-card">
					<div class="oh-kpi-label">Total Vacancies</div>
					<div class="oh-kpi-value"><?php echo esc_html( (string) $stats['total_jobs'] ); ?></div>
					<div class="oh-kpi-meta"><?php echo esc_html( (string) $stats['open_jobs'] ); ?> currently open</div>
				</div>
				<div class="oh-kpi-card">
					<div class="oh-kpi-label">Total Applications</div>
					<div class="oh-kpi-value"><?php echo esc_html( (string) $stats['total_apps'] ); ?></div>
					<div class="oh-kpi-meta">Stored privately</div>
				</div>
				<div class="oh-kpi-card">
					<div class="oh-kpi-label">New / Unreviewed</div>
					<div class="oh-kpi-value oh-kpi-accent"><?php echo esc_html( (string) $stats['new_apps'] ); ?></div>
					<div class="oh-kpi-meta">Awaiting HR review</div>
				</div>
				<div class="oh-kpi-card">
					<div class="oh-kpi-label">Shortlisted</div>
					<div class="oh-kpi-value oh-kpi-success"><?php echo esc_html( (string) $stats['shortlisted'] ); ?></div>
					<div class="oh-kpi-meta">Ready for interview</div>
				</div>
			</div>

			<div class="oh-dashboard-grid">
				<section class="oh-panel">
					<div class="oh-panel-head">
						<h2>Applications by Department</h2>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-jobs' ) ); ?>" class="oh-link">Manage Vacancies &rarr;</a>
					</div>
					<?php if ( empty( $stats['by_dept'] ) ) : ?>
						<div class="oh-empty">
							<p>No vacancies created yet.</p>
							<div class="oh-empty-actions">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-jobs' ) ); ?>" class="oh-btn oh-btn-primary">Create First Vacancy</a>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=openhire_seed_samples' ), 'openhire_seed_samples' ) ); ?>" class="oh-btn oh-btn-ghost">Load 5 Sample Roles</a>
							</div>
						</div>
					<?php else : ?>
						<div class="oh-bar-list">
							<?php foreach ( $stats['by_dept'] as $row ) : ?>
								<?php $pct = $max_d > 0 ? round( ( (int) $row->total / $max_d ) * 100 ) : 0; ?>
								<div class="oh-bar-row">
									<div class="oh-bar-labels">
										<span><?php echo esc_html( $row->department ); ?></span>
										<strong><?php echo esc_html( (string) $row->total ); ?></strong>
									</div>
									<div class="oh-bar-track">
										<div class="oh-bar-fill" style="width: <?php echo esc_attr( (string) max( $pct, (int) $row->total > 0 ? 4 : 0 ) ); ?>%;"></div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</section>

				<section class="oh-panel">
					<div class="oh-panel-head">
						<h2>Quick Actions</h2>
					</div>
					<div class="oh-quick-actions">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-jobs&new=1' ) ); ?>" class="oh-quick-btn">
							<strong>+ Create Vacancy</strong>
							<span>Post a new open position in any department</span>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-applications&upload=1' ) ); ?>" class="oh-quick-btn">
							<strong>+ Upload Resume Manually</strong>
							<span>Log a CV received via email or walk-in</span>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-bulk-upload' ) ); ?>" class="oh-quick-btn">
							<strong>+ Bulk Upload Resumes</strong>
							<span>Drop PDF/DOCX/DOC files &amp; auto-fill details (no AI API)</span>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-settings' ) ); ?>" class="oh-quick-btn">
							<strong>Embed Public Careers Page</strong>
							<span>Copy shortcode <code>[openhire_careers]</code></span>
						</a>
					</div>
					<div class="oh-note-box">
						<strong>Active Features:</strong> Vacancies, public careers board, private resume storage, inbuilt PDF/DOCX/DOC viewer, zero-AI bulk upload, and white-label branding &amp; theme colors.
					</div>
				</section>
			</div>

			<section class="oh-panel oh-mt">
				<div class="oh-panel-head">
					<h2>Recent Applications</h2>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-applications' ) ); ?>" class="oh-link">View All &rarr;</a>
				</div>
				<?php if ( empty( $recent ) ) : ?>
					<p class="oh-muted">No candidate resumes uploaded yet. Share a page with <code>[openhire_careers]</code> or add one manually.</p>
				<?php else : ?>
					<div class="oh-table-wrap">
						<table class="oh-table">
							<thead>
								<tr>
									<th>Candidate</th>
									<th>Role</th>
									<th>Experience</th>
									<th>Status</th>
									<th>Submitted</th>
									<th>Resume</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $recent as $app ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $app->applicant_name ); ?></strong>
											<div class="oh-cell-sub"><?php echo esc_html( $app->email ); ?></div>
										</td>
										<td><?php echo esc_html( $app->job_title ? $app->job_title : 'Deleted Role' ); ?></td>
										<td><?php echo esc_html( $app->experience_years ? $app->experience_years : '—' ); ?></td>
										<td><span class="oh-badge oh-badge-<?php echo esc_attr( $app->status ); ?>" data-oh-overview-badge="<?php echo esc_attr( (string) $app->id ); ?>"><?php echo esc_html( ucfirst( $app->status ) ); ?></span></td>
										<td><?php echo esc_html( date_i18n( 'd M Y', strtotime( $app->created_at ) ) ); ?></td>
										<td><button type="button" class="oh-btn oh-btn-sm oh-btn-primary" data-oh-preview-resume="<?php echo esc_attr( (string) $app->id ); ?>">Preview CV</button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>
			<?php self::render_viewer_modal(); ?>
		</div>
		<?php
	}

	/**
	 * Vacancies CRUD screen.
	 */
	public static function render_jobs() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}

		$filter_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$filter_dept   = isset( $_GET['department'] ) ? sanitize_text_field( wp_unslash( $_GET['department'] ) ) : '';
		$search        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$seeded        = isset( $_GET['seeded'] ) ? absint( $_GET['seeded'] ) : 0;

		$jobs = OpenHire_DB::get_jobs(
			array(
				'status'     => $filter_status,
				'department' => $filter_dept,
				'search'     => $search,
			)
		);
		?>
		<div class="wrap oh-wrap" style="<?php echo esc_attr( self::admin_inline_style() ); ?>">
			<?php self::render_header( 'openhire-jobs', 'Vacancies', 'Create, edit, publish, or close open positions.' ); ?>

			<?php if ( $seeded > 0 ) : ?>
				<div class="oh-notice oh-notice-success">
					Loaded <?php echo esc_html( (string) $seeded ); ?> sample vacancies.
				</div>
			<?php endif; ?>

			<section class="oh-panel">
				<div class="oh-toolbar">
					<form method="get" class="oh-filter-form" data-oh-live-filter="jobs">
						<input type="hidden" name="page" value="openhire-jobs">
						<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search title or subject…" class="oh-input">
						<select name="department" class="oh-select">
							<option value="">All Departments</option>
							<?php foreach ( OpenHire_DB::departments() as $dept ) : ?>
								<option value="<?php echo esc_attr( $dept ); ?>" <?php selected( $filter_dept, $dept ); ?>><?php echo esc_html( $dept ); ?></option>
							<?php endforeach; ?>
						</select>
						<select name="status" class="oh-select">
							<option value="">All Statuses</option>
							<?php foreach ( OpenHire_DB::job_statuses() as $val => $label ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $filter_status, $val ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="oh-btn oh-btn-ghost oh-btn-sm" data-oh-clear-filters hidden>Clear</button>
						<span class="oh-filter-count" data-oh-count-label><?php echo esc_html( count( $jobs ) . ' result' . ( 1 === count( $jobs ) ? '' : 's' ) ); ?></span>
					</form>
					<div class="oh-toolbar-right">
						<button type="button" class="oh-btn oh-btn-ghost" data-oh-seed-samples>Load Sample Roles</button>
						<button type="button" class="oh-btn oh-btn-primary" data-oh-open-job-modal>+ Create Vacancy</button>
					</div>
				</div>

				<div class="oh-empty" data-oh-empty-state="jobs" <?php echo ! empty( $jobs ) ? 'hidden' : ''; ?>>
					<h3>No vacancies found</h3>
					<p>Create your first vacancy, adjust filters, or load sample roles to test right away.</p>
				</div>

				<div class="oh-table-wrap" data-oh-table-wrap="jobs" <?php echo empty( $jobs ) ? 'hidden' : ''; ?>>
					<table class="oh-table">
						<thead>
							<tr>
								<th>Vacancy</th>
								<th>Department</th>
								<th>Level</th>
								<th>Experience</th>
								<th>Applications</th>
								<th>Status</th>
								<th>Actions</th>
							</tr>
						</thead>
						<tbody id="oh-jobs-tbody">
							<?php echo self::get_jobs_rows_html( $jobs ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</tbody>
					</table>
				</div>
			</section>

			<!-- Job Create/Edit Modal -->
			<div class="oh-modal" id="oh-job-modal" hidden role="dialog" aria-modal="true" aria-labelledby="oh-job-modal-title">
				<div class="oh-modal-backdrop" data-oh-close-modal></div>
				<div class="oh-modal-dialog">
					<button type="button" class="oh-modal-close" data-oh-close-modal aria-label="Close">&times;</button>
					<h2 id="oh-job-modal-title" data-oh-job-modal-title>Create Vacancy</h2>
					<form id="oh-job-form" class="oh-form">
						<input type="hidden" name="action" value="openhire_save_job">
						<input type="hidden" name="job_id" value="0">

						<div class="oh-form-grid">
							<label class="oh-field oh-span-2">
								<span>Job Title *</span>
								<input type="text" name="title" required placeholder="e.g. Operations Manager or Software Engineer" class="oh-input">
							</label>
							<label class="oh-field">
								<span>Department</span>
								<select name="department" class="oh-select">
									<?php foreach ( OpenHire_DB::departments() as $dept ) : ?>
										<option value="<?php echo esc_attr( $dept ); ?>"><?php echo esc_html( $dept ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="oh-field">
								<span>Level / Category</span>
								<select name="category" class="oh-select">
									<?php foreach ( OpenHire_DB::categories() as $cat ) : ?>
										<option value="<?php echo esc_attr( $cat ); ?>"><?php echo esc_html( $cat ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="oh-field">
								<span>Subject / Specialisation</span>
								<input type="text" name="subject" placeholder="e.g. Mathematics, English, Tally" class="oh-input">
							</label>
							<label class="oh-field">
								<span>Employment Type</span>
								<select name="employment_type" class="oh-select">
									<?php foreach ( OpenHire_DB::employment_types() as $type ) : ?>
										<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $type ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="oh-field">
								<span>Minimum Experience</span>
								<input type="text" name="experience_min" placeholder="e.g. 3+ years" class="oh-input">
							</label>
							<label class="oh-field">
								<span>Status</span>
								<select name="status" class="oh-select">
									<?php foreach ( OpenHire_DB::job_statuses() as $val => $label ) : ?>
										<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="oh-field oh-span-2">
								<span>Location / Branch</span>
								<input type="text" name="location" value="<?php echo esc_attr( OpenHire_Branding::get_settings()['org_name'] ); ?>" class="oh-input">
							</label>
							<label class="oh-field oh-span-2">
								<span>Required Qualifications</span>
								<textarea name="qualifications" rows="2" placeholder="e.g. Bachelor's degree or relevant certifications" class="oh-textarea"></textarea>
							</label>
							<label class="oh-field oh-span-2">
								<span>ATS Match Keywords <small style="font-weight:400;color:var(--oh-muted);">(optional, comma-separated — weighted highest when ranking resumes)</small></span>
								<textarea name="keywords" rows="2" placeholder="e.g. Python, SQL, REST API, Docker, PostgreSQL" class="oh-textarea"></textarea>
							</label>
							<label class="oh-field oh-span-2">
								<span>Role Description</span>
								<textarea name="description" rows="4" placeholder="Key responsibilities, classes taught, expectations..." class="oh-textarea"></textarea>
							</label>
						</div>

						<div class="oh-form-message" data-oh-form-message hidden></div>

						<div class="oh-modal-footer">
							<button type="button" class="oh-btn oh-btn-ghost" data-oh-close-modal>Cancel</button>
							<button type="submit" class="oh-btn oh-btn-primary">Save Vacancy</button>
						</div>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Applications & Resumes screen.
	 */
	public static function render_applications() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}

		$filter_job    = isset( $_GET['job_id'] ) ? absint( $_GET['job_id'] ) : 0;
		$filter_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$orderby       = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'newest';
		$search        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$jobs = OpenHire_DB::get_jobs();
		$apps = OpenHire_DB::get_applications(
			array(
				'job_id'  => $filter_job,
				'status'  => $filter_status,
				'search'  => $search,
				'orderby' => $orderby,
			)
		);
		?>
		<div class="wrap oh-wrap" style="<?php echo esc_attr( self::admin_inline_style() ); ?>">
			<?php self::render_header( 'openhire-applications', 'Applications & Resumes', 'Rank applicants by ATS keyword match %, review CVs inline, and shortlist fast.' ); ?>

			<section class="oh-panel">
				<div class="oh-toolbar">
					<form method="get" class="oh-filter-form" data-oh-live-filter="applications">
						<input type="hidden" name="page" value="openhire-applications">
						<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search name, email, qualification…" class="oh-input">
						<select name="job_id" class="oh-select">
							<option value="0">All Vacancies</option>
							<?php foreach ( $jobs as $job ) : ?>
								<option value="<?php echo esc_attr( (string) $job->id ); ?>" <?php selected( $filter_job, (int) $job->id ); ?>><?php echo esc_html( $job->title ); ?></option>
							<?php endforeach; ?>
						</select>
						<select name="status" class="oh-select">
							<option value="">All Statuses</option>
							<?php foreach ( OpenHire_DB::application_statuses() as $val => $label ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $filter_status, $val ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<select name="orderby" class="oh-select" aria-label="Sort applications">
							<option value="newest" <?php selected( $orderby, 'newest' ); ?>>Newest First</option>
							<option value="score_desc" <?php selected( $orderby, 'score_desc' ); ?>>Highest Match %</option>
							<option value="score_asc" <?php selected( $orderby, 'score_asc' ); ?>>Lowest Match %</option>
						</select>
						<button type="button" class="oh-btn oh-btn-ghost oh-btn-sm" data-oh-clear-filters hidden>Clear</button>
						<span class="oh-filter-count" data-oh-count-label><?php echo esc_html( count( $apps ) . ' result' . ( 1 === count( $apps ) ? '' : 's' ) ); ?></span>
					</form>
					<div class="oh-toolbar-right">
						<button type="button" class="oh-btn oh-btn-ghost" data-oh-recalc-matches title="Re-score resumes using current vacancy keywords & JD">Recalculate Scores</button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-bulk-upload' ) ); ?>" class="oh-btn oh-btn-ghost">Bulk Upload CVs</a>
						<button type="button" class="oh-btn oh-btn-primary" data-oh-open-upload-modal <?php disabled( empty( $jobs ) ); ?>>+ Add Candidate / Upload CV</button>
					</div>
				</div>

				<div class="oh-empty" data-oh-empty-state="applications" <?php echo ! empty( $apps ) ? 'hidden' : ''; ?>>
					<h3>No matching applications</h3>
					<p>Try clearing filters, or upload resumes via <code>[openhire_careers]</code> / <strong>Bulk Upload</strong>.</p>
				</div>

				<div class="oh-table-wrap" data-oh-table-wrap="applications" <?php echo empty( $apps ) ? 'hidden' : ''; ?>>
					<table class="oh-table">
						<thead>
							<tr>
								<th>Candidate</th>
								<th>Vacancy</th>
								<th>ATS Match</th>
								<th>Qualification / Exp</th>
								<th>Source</th>
								<th>Status</th>
								<th>Received</th>
								<th>Actions</th>
							</tr>
						</thead>
						<tbody id="oh-apps-tbody">
							<?php echo self::get_applications_rows_html( $apps ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</tbody>
					</table>
				</div>
			</section>

			<!-- Manual Upload Modal -->
			<div class="oh-modal" id="oh-upload-modal" hidden role="dialog" aria-modal="true" aria-labelledby="oh-upload-modal-title">
				<div class="oh-modal-backdrop" data-oh-close-modal></div>
				<div class="oh-modal-dialog">
					<button type="button" class="oh-modal-close" data-oh-close-modal aria-label="Close">&times;</button>
					<h2 id="oh-upload-modal-title">Add Candidate &amp; Upload Resume</h2>
					<form id="oh-upload-form" class="oh-form" enctype="multipart/form-data">
						<input type="hidden" name="action" value="openhire_admin_add_application">
						<div class="oh-form-grid">
							<label class="oh-field oh-span-2">
								<span>Vacancy *</span>
								<select name="job_id" class="oh-select" required>
									<?php foreach ( $jobs as $job ) : ?>
										<option value="<?php echo esc_attr( (string) $job->id ); ?>"><?php echo esc_html( $job->title . ' (' . ucfirst( $job->status ) . ')' ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="oh-field">
								<span>Full Name *</span>
								<input type="text" name="applicant_name" required class="oh-input">
							</label>
							<label class="oh-field">
								<span>Email Address *</span>
								<input type="email" name="email" required class="oh-input">
							</label>
							<label class="oh-field">
								<span>Phone Number *</span>
								<input type="tel" name="phone" required class="oh-input">
							</label>
							<label class="oh-field">
								<span>Experience</span>
								<input type="text" name="experience_years" placeholder="e.g. 5 years" class="oh-input">
							</label>
							<label class="oh-field">
								<span>Qualification</span>
								<input type="text" name="qualification" placeholder="e.g. MBA, B.Tech., B.Ed." class="oh-input">
							</label>
							<label class="oh-field">
								<span>Current Organisation</span>
								<input type="text" name="current_org" class="oh-input">
							</label>
							<label class="oh-field oh-span-2">
								<span>Resume File (PDF, DOC, DOCX · max 5 MB) *</span>
								<input type="file" name="resume" accept=".pdf,.doc,.docx" required class="oh-input">
							</label>
							<label class="oh-field oh-span-2">
								<span>HR Notes</span>
								<textarea name="cover_note" rows="3" class="oh-textarea" placeholder="Optional notes about the candidate or referral source."></textarea>
							</label>
						</div>

						<div class="oh-form-message" data-oh-form-message hidden></div>

						<div class="oh-modal-footer">
							<button type="button" class="oh-btn oh-btn-ghost" data-oh-close-modal>Cancel</button>
							<button type="submit" class="oh-btn oh-btn-primary">Upload Candidate</button>
						</div>
					</form>
				</div>
			</div>

			<!-- Candidate Detail Modal -->
			<div class="oh-modal" id="oh-detail-modal" hidden role="dialog" aria-modal="true" aria-labelledby="oh-detail-name">
				<div class="oh-modal-backdrop" data-oh-close-modal></div>
				<div class="oh-modal-dialog">
					<button type="button" class="oh-modal-close" data-oh-close-modal aria-label="Close">&times;</button>
					<h2 id="oh-detail-name" data-oh-detail="applicant_name">Candidate</h2>
					<p class="oh-cell-sub" data-oh-detail="job_title"></p>
					<div class="oh-detail-grid">
						<div><span>Email</span><strong data-oh-detail="email"></strong></div>
						<div><span>Phone</span><strong data-oh-detail="phone"></strong></div>
						<div><span>Qualification</span><strong data-oh-detail="qualification"></strong></div>
						<div><span>Experience</span><strong data-oh-detail="experience_years"></strong></div>
						<div><span>Current Org</span><strong data-oh-detail="current_org"></strong></div>
						<div><span>Status / Source</span><strong><span data-oh-detail="status"></span> &middot; <span data-oh-detail="source"></span></strong></div>
						<div><span>Submitted</span><strong data-oh-detail="created_at"></strong></div>
						<div><span>Resume File</span><strong><span data-oh-detail="resume_original_name"></span> (<span data-oh-detail="resume_size"></span>)</strong></div>
					</div>
					<div class="oh-detail-note">
						<span>Summary / Notes</span>
						<p data-oh-detail="cover_note"></p>
					</div>
					<div class="oh-modal-footer">
						<button type="button" class="oh-btn oh-btn-ghost" data-oh-close-modal>Close</button>
						<button type="button" class="oh-btn oh-btn-primary" data-oh-detail-preview>Preview CV</button>
						<a href="#" class="oh-btn oh-btn-ghost" data-oh-detail-download>Download Copy</a>
					</div>
				</div>
			</div>
			<?php self::render_viewer_modal(); ?>
		</div>
		<?php
	}

	/**
	 * Shared inbuilt PDF / Word resume viewer modal (zero external services).
	 */
	private static function render_viewer_modal() {
		?>
		<div class="oh-modal oh-viewer-modal" id="oh-viewer-modal" hidden role="dialog" aria-modal="true" aria-labelledby="oh-viewer-name">
			<div class="oh-modal-backdrop" data-oh-close-viewer></div>
			<div class="oh-viewer-shell">
				<header class="oh-viewer-topbar">
					<div class="oh-viewer-title-group">
						<h2 id="oh-viewer-name" data-oh-v="name">Resume Preview</h2>
						<div class="oh-viewer-meta">
							<span data-oh-v="job"></span>
							<span>&middot;</span>
							<span class="oh-viewer-type-badge" data-oh-v="ext">FILE</span>
							<span data-oh-v="filename"></span>
							<span>(<span data-oh-v="size"></span>)</span>
						</div>
					</div>
					<div class="oh-viewer-controls">
						<div class="oh-viewer-zoom" data-oh-v-zoom-wrap hidden>
							<button type="button" class="oh-btn oh-btn-sm oh-btn-ghost" data-oh-v-zoom="-10" title="Zoom out">&minus;</button>
							<span class="oh-viewer-zoom-label" data-oh-v-zoom-label>100%</span>
							<button type="button" class="oh-btn oh-btn-sm oh-btn-ghost" data-oh-v-zoom="10" title="Zoom in">+</button>
						</div>
						<select class="oh-status-select oh-status-new" data-oh-v-status aria-label="Candidate status">
							<?php foreach ( OpenHire_DB::application_statuses() as $val => $label ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<a href="#" target="_blank" rel="noopener noreferrer" class="oh-btn oh-btn-sm oh-btn-ghost" data-oh-v-newtab hidden>Open Tab</a>
						<a href="#" class="oh-btn oh-btn-sm oh-btn-ghost" data-oh-v-download>Download Copy</a>
						<button type="button" class="oh-viewer-close" data-oh-close-viewer aria-label="Close viewer">&times;</button>
					</div>
				</header>

				<div class="oh-viewer-body">
					<aside class="oh-viewer-sidebar">
						<div class="oh-viewer-match-box" data-oh-v-match-box>
							<div class="oh-viewer-match-head">
								<span>ATS Keyword Match</span>
								<strong data-oh-v-match-pct>—</strong>
							</div>
							<div class="oh-match-bar oh-match-bar-lg"><span data-oh-v-match-fill style="width:0%;"></span></div>
							<div class="oh-cell-sub" data-oh-v-match-exp></div>
							<div class="oh-viewer-chip-group" data-oh-v-matched-wrap hidden>
								<span class="oh-chip-label">Matched</span>
								<div class="oh-chip-list" data-oh-v-matched></div>
							</div>
							<div class="oh-viewer-chip-group" data-oh-v-missing-wrap hidden>
								<span class="oh-chip-label">Missing</span>
								<div class="oh-chip-list" data-oh-v-missing></div>
							</div>
						</div>
						<div class="oh-viewer-info-item"><span>Email</span><strong data-oh-v="email">—</strong></div>
						<div class="oh-viewer-info-item"><span>Phone</span><strong data-oh-v="phone">—</strong></div>
						<div class="oh-viewer-info-item"><span>Qualification</span><strong data-oh-v="qualification">—</strong></div>
						<div class="oh-viewer-info-item"><span>Experience</span><strong data-oh-v="experience">—</strong></div>
						<div class="oh-viewer-info-item"><span>Current Org</span><strong data-oh-v="current_org">—</strong></div>
						<div class="oh-viewer-info-item"><span>Source</span><strong data-oh-v="source">—</strong></div>
						<div class="oh-viewer-info-item"><span>Submitted</span><strong data-oh-v="submitted">—</strong></div>
						<div class="oh-viewer-info-note"><span>Candidate Note</span><p data-oh-v="cover_note">—</p></div>
					</aside>

					<main class="oh-viewer-stage">
						<div class="oh-viewer-loading" data-oh-v-loading>Loading resume preview…</div>
						<div class="oh-viewer-notice" data-oh-v-notice hidden></div>
						<iframe class="oh-doc-iframe" data-oh-v-iframe title="PDF Resume Preview" hidden></iframe>
						<div class="oh-docx-scroll" data-oh-v-doc-wrap hidden>
							<article class="oh-docx-paper" data-oh-v-doc-content></article>
						</div>
						<div class="oh-viewer-error" data-oh-v-error hidden></div>
					</main>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Bulk Resume Upload & Rule-Based Auto-Fill screen (no AI API required).
	 */
	public static function render_bulk_upload() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}

		$jobs      = OpenHire_DB::get_jobs();
		$jobs_data = array();
		foreach ( $jobs as $job ) {
			$jobs_data[] = array(
				'id'     => (int) $job->id,
				'title'  => $job->title,
				'status' => ucfirst( $job->status ),
			);
		}
		?>
		<div class="wrap oh-wrap" style="<?php echo esc_attr( self::admin_inline_style() ); ?>">
			<?php self::render_header( 'openhire-bulk-upload', 'Bulk Upload Resumes', 'Upload multiple PDF, DOC, or DOCX files and auto-fill candidate details locally — no AI API needed.' ); ?>

			<?php if ( empty( $jobs ) ) : ?>
				<section class="oh-panel">
					<div class="oh-empty">
						<h3>Create a vacancy first</h3>
						<p>You need at least one vacancy so uploaded resumes can be assigned to a role.</p>
						<div class="oh-empty-actions">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=openhire-jobs&new=1' ) ); ?>" class="oh-btn oh-btn-primary">Create Vacancy</a>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=openhire_seed_samples' ), 'openhire_seed_samples' ) ); ?>" class="oh-btn oh-btn-ghost">Load 5 Sample Roles</a>
						</div>
					</div>
				</section>
			<?php else : ?>
				<section class="oh-panel" id="oh-bulk-root" data-jobs="<?php echo esc_attr( (string) wp_json_encode( $jobs_data ) ); ?>" data-apps-url="<?php echo esc_url( admin_url( 'admin.php?page=openhire-applications' ) ); ?>">
					<div class="oh-bulk-setup">
						<label class="oh-field">
							<span>Default Vacancy Assignment</span>
							<select id="oh-bulk-default-job" class="oh-select">
								<option value="0">Auto-suggest vacancy from resume keywords</option>
								<?php foreach ( $jobs as $job ) : ?>
									<option value="<?php echo esc_attr( (string) $job->id ); ?>"><?php echo esc_html( $job->title . ' (' . ucfirst( $job->status ) . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<div class="oh-bulk-note">
							<strong>100% Local Parsing:</strong> Extracts email, phone, name, common degrees/certifications, experience, and current organisation directly on your WordPress server. Full text is saved to prepare for future AI Match % ranking.
						</div>
					</div>

					<div class="oh-bulk-dropzone" id="oh-bulk-dropzone">
						<input type="file" id="oh-bulk-files" multiple accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
						<div class="oh-bulk-drop-icon">&#128196;</div>
						<p><strong>Click to choose resumes</strong> or drag &amp; drop multiple PDF, DOC, or DOCX files here</p>
						<span>Up to 5 MB per file &middot; Processed one by one to avoid server timeouts</span>
					</div>

					<div class="oh-bulk-progress" id="oh-bulk-progress" hidden>
						<div class="oh-bulk-progress-head">
							<strong id="oh-bulk-progress-label">Preparing files…</strong>
							<span id="oh-bulk-progress-count">0 / 0</span>
						</div>
						<div class="oh-bar-track">
							<div class="oh-bar-fill" id="oh-bulk-progress-bar" style="width:0%;"></div>
						</div>
					</div>

					<div id="oh-bulk-summary" class="oh-notice oh-notice-success" hidden></div>
					<div id="oh-bulk-error-list" class="oh-form-message is-error" hidden></div>

					<div id="oh-bulk-review" hidden>
						<div class="oh-toolbar oh-mt">
							<div>
								<h2 style="margin:0;">Review &amp; Edit Extracted Details</h2>
								<p class="oh-cell-sub" style="margin:2px 0 0;">Verify highlighted fields before importing. Unchecked rows will be discarded.</p>
							</div>
							<div class="oh-toolbar-right">
								<label class="oh-checkbox-row" style="margin:0 8px 0 0;">
									<input type="checkbox" id="oh-bulk-allow-dups">
									<span>Allow duplicates</span>
								</label>
								<button type="button" class="oh-btn oh-btn-ghost" id="oh-bulk-clear-all">Clear All</button>
								<button type="button" class="oh-btn oh-btn-primary" id="oh-bulk-import-btn">Import Selected (0)</button>
							</div>
						</div>

						<div class="oh-table-wrap oh-bulk-table-wrap">
							<table class="oh-table oh-bulk-table">
								<thead>
									<tr>
										<th style="width:32px;"><input type="checkbox" id="oh-bulk-check-all" checked aria-label="Select all"></th>
										<th>File / Status</th>
										<th>Vacancy *</th>
										<th>Full Name *</th>
										<th>Email *</th>
										<th>Phone</th>
										<th>Qualification</th>
										<th>Experience</th>
										<th>Current Org</th>
										<th></th>
									</tr>
								</thead>
								<tbody id="oh-bulk-tbody"></tbody>
							</table>
						</div>
					</div>
				</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Shortcode, Appearance & Setup info screen.
	 */
	public static function render_settings() {
		if ( ! OpenHire_Security::can_manage() ) {
			wp_die( 'Unauthorized', 'Forbidden', array( 'response' => 403 ) );
		}

		$dir_ok      = OpenHire_Security::ensure_private_upload_dir();
		$private_dir = OpenHire_Security::get_private_upload_dir();
		$htaccess_ok = file_exists( trailingslashit( $private_dir ) . '.htaccess' );
		$index_ok    = file_exists( trailingslashit( $private_dir ) . 'index.php' );

		$settings       = OpenHire_Appearance::get_settings();
		$defaults       = OpenHire_Appearance::defaults();
		$theme_detected = OpenHire_Appearance::detect_theme_colors();
		$presets        = OpenHire_Appearance::presets();
		$theme_saved    = isset( $_GET['theme_saved'] ) ? absint( $_GET['theme_saved'] ) : 0;

		$color_fields = array(
			'primary_color'   => 'Primary / Header Start',
			'primary_dark'    => 'Primary Gradient End',
			'button_bg'       => 'Button Color (Apply / Save)',
			'button_hover'    => 'Button Hover Color',
			'button_text'     => 'Button Text Color',
			'highlight_color' => 'Accent / Badge Highlight',
			'surface_color'   => 'Card Background',
			'text_color'      => 'Body Text Color',
			'muted_color'     => 'Muted / Meta Text',
			'border_color'    => 'Border Color',
		);

		$brand          = OpenHire_Branding::get_settings();
		$brand_saved    = isset( $_GET['brand_saved'] ) ? absint( $_GET['brand_saved'] ) : 0;
		$preview_colors = OpenHire_Appearance::get_effective_colors( array(), 'frontend' );
		$preview_style  = OpenHire_Appearance::build_inline_style( $preview_colors, 'frontend' );
		?>
		<div class="wrap oh-wrap" style="<?php echo esc_attr( self::admin_inline_style() ); ?>">
			<?php self::render_header( 'openhire-settings', 'Branding, Appearance & Setup', 'Rename the plugin for your organisation, match your theme colors, and grab the embed shortcode.' ); ?>

			<?php if ( $brand_saved ) : ?>
				<div class="oh-notice oh-notice-success">
					Branding settings saved.
				</div>
			<?php endif; ?>

			<?php if ( $theme_saved ) : ?>
				<div class="oh-notice oh-notice-success">
					Appearance settings saved. Your careers board now reflects the updated colors.
				</div>
			<?php endif; ?>

			<section class="oh-panel" style="margin-bottom:18px;">
				<h2>Branding &amp; Identity (White-Label)</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="oh-branding-form">
					<input type="hidden" name="action" value="openhire_save_branding">
					<?php wp_nonce_field( 'openhire_save_branding' ); ?>

					<div class="oh-form-grid">
						<label class="oh-field">
							<span>Plugin / App Name (Admin menu &amp; badges)</span>
							<input type="text" name="app_name" value="<?php echo esc_attr( $brand['app_name'] ); ?>" maxlength="60" class="oh-input" placeholder="e.g. OpenHire or Acme Careers">
						</label>
						<label class="oh-field">
							<span>Organisation Name</span>
							<input type="text" name="org_name" value="<?php echo esc_attr( $brand['org_name'] ); ?>" maxlength="120" class="oh-input" placeholder="Your company, school, or team name">
						</label>
						<label class="oh-field">
							<span>Logo Monogram (1–3 letters)</span>
							<input type="text" name="monogram" value="<?php echo esc_attr( $brand['monogram'] ); ?>" maxlength="3" class="oh-input" placeholder="OH">
						</label>
						<label class="oh-field">
							<span>Custom Logo Image URL (optional, overrides monogram)</span>
							<input type="url" name="logo_url" value="<?php echo esc_attr( $brand['logo_url'] ); ?>" class="oh-input" placeholder="https://example.com/logo.png">
						</label>
						<label class="oh-field oh-span-2">
							<span>Public Careers Page Title</span>
							<input type="text" name="careers_title" value="<?php echo esc_attr( $brand['careers_title'] ); ?>" maxlength="120" class="oh-input">
						</label>
						<label class="oh-field oh-span-2">
							<span>Public Careers Page Subtitle</span>
							<textarea name="careers_sub" rows="2" maxlength="260" class="oh-textarea"><?php echo esc_textarea( $brand['careers_sub'] ); ?></textarea>
						</label>
						<label class="oh-field">
							<span>Departments (one per line)</span>
							<textarea name="departments" rows="5" class="oh-textarea" data-oh-departments><?php echo esc_textarea( $brand['departments'] ); ?></textarea>
						</label>
						<label class="oh-field">
							<span>Role Levels / Categories (one per line)</span>
							<textarea name="categories" rows="5" class="oh-textarea" data-oh-categories><?php echo esc_textarea( $brand['categories'] ); ?></textarea>
						</label>
					</div>

					<div class="oh-presets-row oh-mt">
						<span class="oh-muted">Quick department presets:</span>
						<button type="button" class="oh-preset-chip" data-oh-dept-preset="corporate">General / Corporate</button>
						<button type="button" class="oh-preset-chip" data-oh-dept-preset="tech">Tech / Startup</button>
						<button type="button" class="oh-preset-chip" data-oh-dept-preset="education">Education / School</button>
						<button type="button" class="oh-preset-chip" data-oh-dept-preset="healthcare">Healthcare</button>
					</div>

					<div class="oh-appearance-actions">
						<button type="submit" class="oh-btn oh-btn-primary">Save Branding</button>
					</div>
				</form>
			</section>

			<section class="oh-panel">
				<h2>Appearance &amp; Brand Colors</h2>
				<div class="oh-dashboard-grid">
					<form
						method="post"
						action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
						id="oh-appearance-form"
						data-defaults="<?php echo esc_attr( (string) wp_json_encode( $defaults ) ); ?>"
						data-theme-colors="<?php echo esc_attr( (string) wp_json_encode( $theme_detected ) ); ?>"
					>
						<input type="hidden" name="action" value="openhire_save_appearance">
						<?php wp_nonce_field( 'openhire_save_appearance' ); ?>

						<div class="oh-mode-switch">
							<label class="oh-mode-option <?php echo 'theme' === $settings['mode'] ? 'is-selected' : ''; ?>" data-oh-mode-card="theme">
								<input type="radio" name="mode" value="theme" <?php checked( $settings['mode'], 'theme' ); ?>>
								<div>
									<strong>Auto-match Active Theme</strong>
									<span>Pulls colors from your WordPress theme palette &amp; global button styles.</span>
								</div>
							</label>
							<label class="oh-mode-option <?php echo 'custom' === $settings['mode'] ? 'is-selected' : ''; ?>" data-oh-mode-card="custom">
								<input type="radio" name="mode" value="custom" <?php checked( $settings['mode'], 'custom' ); ?>>
								<div>
									<strong>Custom Brand Colors</strong>
									<span>Pick exact colors for headers, buttons, text, borders, and cards.</span>
								</div>
							</label>
						</div>

						<div id="oh-custom-color-panel" <?php echo 'theme' === $settings['mode'] ? 'style="display:none;"' : ''; ?>>
							<div class="oh-presets-row">
								<span class="oh-muted">Presets:</span>
								<?php foreach ( $presets as $slug => $preset ) : ?>
									<button
										type="button"
										class="oh-preset-chip"
										data-oh-preset="<?php echo esc_attr( (string) wp_json_encode( $preset ) ); ?>"
									>
										<span class="oh-swatch-dot" style="background: <?php echo esc_attr( $preset['primary_color'] ); ?>;"></span>
										<span class="oh-swatch-dot" style="background: <?php echo esc_attr( $preset['button_bg'] ); ?>;"></span>
										<?php echo esc_html( $preset['label'] ); ?>
									</button>
								<?php endforeach; ?>
							</div>

							<div class="oh-color-grid">
								<?php foreach ( $color_fields as $key => $label ) : ?>
									<label class="oh-color-field">
										<span><?php echo esc_html( $label ); ?></span>
										<div class="oh-color-input-wrap">
											<input
												type="color"
												value="<?php echo esc_attr( $settings[ $key ] ); ?>"
												data-oh-color-picker="<?php echo esc_attr( $key ); ?>"
											>
											<input
												type="text"
												name="<?php echo esc_attr( $key ); ?>"
												value="<?php echo esc_attr( $settings[ $key ] ); ?>"
												maxlength="7"
												pattern="^#[0-9a-fA-F]{6}$"
												data-oh-color-hex="<?php echo esc_attr( $key ); ?>"
											>
										</div>
									</label>
								<?php endforeach; ?>
							</div>
						</div>

						<div class="oh-form-grid">
							<label class="oh-field">
								<span>Corner Radius</span>
								<select name="border_radius" class="oh-select" data-oh-radius-select>
									<option value="4" <?php selected( $settings['border_radius'], '4' ); ?>>Sharp (4px)</option>
									<option value="8" <?php selected( $settings['border_radius'], '8' ); ?>>Balanced (8px)</option>
									<option value="12" <?php selected( $settings['border_radius'], '12' ); ?>>Rounded (12px)</option>
									<option value="16" <?php selected( $settings['border_radius'], '16' ); ?>>Soft (16px)</option>
								</select>
							</label>
							<label class="oh-checkbox-row">
								<input type="checkbox" name="apply_to_admin" value="1" <?php checked( (int) $settings['apply_to_admin'], 1 ); ?>>
								<span>Also apply colors inside WP Admin pages</span>
							</label>
						</div>

						<div class="oh-appearance-actions">
							<button type="submit" class="oh-btn oh-btn-primary">Save Appearance</button>
							<button type="button" class="oh-btn oh-btn-ghost" id="oh-reset-colors">Reset Classic Navy Defaults</button>
						</div>
					</form>

					<div>
						<h3 style="margin:0 0 10px;font-size:13px;color:var(--oh-muted);text-transform:uppercase;letter-spacing:0.4px;">Live Preview</h3>
						<div class="oh-preview-box" id="oh-appearance-preview" style="<?php echo esc_attr( $preview_style ); ?>">
							<div class="oh-preview-header">
								<span class="oh-preview-badge" data-oh-preview-badge><?php echo esc_html( strtoupper( $brand['app_name'] ) ); ?> &middot; CAREERS</span>
								<h3 data-oh-preview-title><?php echo esc_html( $brand['careers_title'] ); ?></h3>
								<p>Preview of header gradient, badges, pills, and action buttons.</p>
							</div>
							<div class="oh-preview-pills">
								<span class="oh-preview-pill is-active">All (5)</span>
								<span class="oh-preview-pill">Operations</span>
								<span class="oh-preview-pill">Engineering</span>
							</div>
							<div class="oh-preview-card">
								<span class="oh-tag">Operations</span>
								<h4>Operations Manager</h4>
								<p>Full-Time &middot; Exp: 4+ years &middot; Bachelor&rsquo;s / MBA</p>
								<button type="button" class="oh-btn oh-btn-primary oh-btn-sm">Apply Now</button>
								<button type="button" class="oh-btn oh-btn-ghost oh-btn-sm" style="margin-left:6px;">Details</button>
							</div>
						</div>
						<p class="oh-cell-sub oh-mt">Tip: You can also override colors per page using shortcode attributes like <code>[openhire_careers mode="custom" primary="#1e3a8a" button="#d97706"]</code>.</p>
					</div>
				</div>
			</section>

			<div class="oh-dashboard-grid oh-mt">
				<section class="oh-panel">
					<h2>Embed Public Careers Page</h2>
					<p class="oh-muted">Create any WordPress page (for example, <strong>Careers</strong>) and paste the shortcode below:</p>
					<div class="oh-code-box">
						<code id="oh-shortcode-text">[openhire_careers]</code>
						<button type="button" class="oh-btn oh-btn-sm oh-btn-primary" data-oh-copy="#oh-shortcode-text">Copy</button>
					</div>
					<p class="oh-muted oh-mt">Optional department filter:</p>
					<div class="oh-code-box">
						<code id="oh-shortcode-dept">[openhire_careers department="Operations"]</code>
						<button type="button" class="oh-btn oh-btn-sm oh-btn-ghost" data-oh-copy="#oh-shortcode-dept">Copy</button>
					</div>
				</section>

				<section class="oh-panel">
					<h2>Private Resume Storage Check</h2>
					<ul class="oh-check-list">
						<li class="<?php echo $dir_ok ? 'is-ok' : 'is-warn'; ?>">
							<span>Storage directory writable</span>
							<strong><?php echo $dir_ok ? 'Ready' : 'Needs Fix'; ?></strong>
						</li>
						<li class="<?php echo $htaccess_ok ? 'is-ok' : 'is-warn'; ?>">
							<span>Apache <code>.htaccess</code> deny rule</span>
							<strong><?php echo $htaccess_ok ? 'Active' : 'Missing'; ?></strong>
						</li>
						<li class="<?php echo $index_ok ? 'is-ok' : 'is-warn'; ?>">
							<span>Directory listing guard (<code>index.php</code>)</span>
							<strong><?php echo $index_ok ? 'Active' : 'Missing'; ?></strong>
						</li>
						<li class="is-ok">
							<span>Allowed formats &amp; max size</span>
							<strong>PDF, DOC, DOCX &middot; 5 MB</strong>
						</li>
					</ul>
					<p class="oh-cell-sub oh-mt"><strong>Note for Nginx servers:</strong> Add a location rule blocking direct HTTP requests to <code>/wp-content/uploads/openhire-private/</code> (since Nginx ignores <code>.htaccess</code>).</p>
				</section>
			</div>

			<?php $update_status = OpenHire_Updater::get_status( false ); ?>
			<section class="oh-panel oh-mt" id="oh-updates-panel">
				<div class="oh-panel-head">
					<h2>Plugin Updates (GitHub Releases)</h2>
					<button type="button" class="oh-btn oh-btn-sm oh-btn-ghost" id="oh-check-updates-btn">Check for Updates</button>
				</div>
				<div class="oh-update-summary">
					<div class="oh-update-versions">
						<div><span>Installed</span><strong>v<?php echo esc_html( $update_status['installed'] ); ?></strong></div>
						<div><span>Latest Release</span><strong id="oh-upd-latest"><?php echo ! empty( $update_status['latest'] ) ? 'v' . esc_html( $update_status['latest'] ) : '—'; ?></strong></div>
						<div><span>Source</span><strong><a href="<?php echo esc_url( 'https://github.com/' . OPENHIRE_GITHUB_REPO . '/releases' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( OPENHIRE_GITHUB_REPO ); ?></a></strong></div>
						<div><span>Last Checked</span><strong id="oh-upd-checked"><?php echo esc_html( $update_status['checked_at'] ); ?></strong></div>
					</div>

					<div id="oh-upd-status" class="oh-update-message <?php echo ! empty( $update_status['update_available'] ) ? 'is-available' : ( ! empty( $update_status['ok'] ) ? 'is-current' : 'is-warn' ); ?>">
						<?php echo esc_html( $update_status['message'] ); ?>
					</div>

					<div id="oh-upd-notes" class="oh-update-notes" <?php echo empty( $update_status['notes'] ) ? 'hidden' : ''; ?>><?php echo esc_html( $update_status['notes'] ); ?></div>

					<div class="oh-appearance-actions">
						<a
							href="<?php echo esc_url( $update_status['upgrade_url'] ? $update_status['upgrade_url'] : '#' ); ?>"
							id="oh-upd-install-btn"
							class="oh-btn oh-btn-primary"
							<?php echo empty( $update_status['upgrade_url'] ) ? 'hidden' : ''; ?>
						>Update Now</a>
						<a
							href="<?php echo esc_url( $update_status['release_url'] ); ?>"
							id="oh-upd-release-link"
							target="_blank"
							rel="noopener noreferrer"
							class="oh-btn oh-btn-ghost"
						>View GitHub Releases</a>
					</div>
					<p class="oh-cell-sub oh-mt">Updates use WordPress&rsquo;s built-in plugin upgrader and preserve all vacancies, applications, branding settings, and uploaded resumes.</p>
				</div>
			</section>
		</div>
		<?php
	}
}
