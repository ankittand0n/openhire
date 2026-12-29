<?php
/**
 * Public-facing shortcode [openhire_careers] for OpenHire POC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenHire_Frontend {

	/**
	 * Register hooks and shortcode.
	 */
	public static function init() {
		add_shortcode( 'openhire_careers', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Register frontend assets so they load only where the shortcode is used.
	 */
	public static function register_assets() {
		wp_register_style(
			'openhire-frontend',
			OPENHIRE_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			OPENHIRE_VERSION
		);

		wp_register_script(
			'openhire-frontend',
			OPENHIRE_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			OPENHIRE_VERSION,
			true
		);

		wp_localize_script(
			'openhire-frontend',
			'openHirePublic',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'openhire_public_apply' ),
				'maxBytes' => OPENHIRE_MAX_UPLOAD_BYTES,
			)
		);
	}

	/**
	 * Render [openhire_careers] shortcode.
	 *
	 * @param array<string, string> $atts Shortcode attributes (optional: job_id, department).
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		wp_enqueue_style( 'openhire-frontend' );
		wp_enqueue_script( 'openhire-frontend' );

		$brand = OpenHire_Branding::get_settings();
		$atts  = shortcode_atts(
			array(
				'department'  => '',
				'title'       => $brand['careers_title'],
				'subtitle'    => $brand['careers_sub'],
				'mode'        => '',
				'primary'     => '',
				'button'      => '',
				'button_text' => '',
				'highlight'   => '',
				'radius'      => '',
			),
			$atts,
			'openhire_careers'
		);

		$effective_colors = OpenHire_Appearance::get_effective_colors( $atts, 'frontend' );
		$inline_style     = OpenHire_Appearance::build_inline_style( $effective_colors, 'frontend' );

		$filters = array( 'status' => 'open' );
		if ( ! empty( $atts['department'] ) ) {
			$filters['department'] = sanitize_text_field( $atts['department'] );
		}

		$jobs = OpenHire_DB::get_jobs( $filters );

		$dept_counts = array();
		foreach ( $jobs as $job ) {
			if ( ! isset( $dept_counts[ $job->department ] ) ) {
				$dept_counts[ $job->department ] = 0;
			}
			$dept_counts[ $job->department ]++;
		}

		ob_start();
		?>
		<div class="oh-public" data-oh-portal style="<?php echo esc_attr( $inline_style ); ?>">
			<div class="oh-portal-header">
				<div class="oh-brand-badge"><?php echo esc_html( strtoupper( $brand['app_name'] ) ); ?> &middot; CAREERS</div>
				<h2 class="oh-portal-title"><?php echo esc_html( $atts['title'] ); ?></h2>
				<p class="oh-portal-subtitle"><?php echo esc_html( $atts['subtitle'] ); ?></p>
			</div>

			<?php if ( empty( $jobs ) ) : ?>
				<div class="oh-empty-state">
					<h3>No open vacancies right now</h3>
					<p>Please check back soon for upcoming opportunities at <?php echo esc_html( $brand['org_name'] ); ?>.</p>
				</div>
			<?php else : ?>
				<div class="oh-portal-controls">
					<div class="oh-search-wrap">
						<input type="search" class="oh-search-input" data-oh-search placeholder="Search by role, subject, or level (e.g. PGT, Maths, Accounts)..." aria-label="Search vacancies">
					</div>
					<div class="oh-filter-pills" role="group" aria-label="Filter by department">
						<button type="button" class="oh-pill is-active" data-oh-filter="all">All (<?php echo esc_html( (string) count( $jobs ) ); ?>)</button>
						<?php foreach ( $dept_counts as $dept => $count ) : ?>
							<button type="button" class="oh-pill" data-oh-filter="<?php echo esc_attr( strtolower( $dept ) ); ?>">
								<?php echo esc_html( $dept ); ?> (<?php echo esc_html( (string) $count ); ?>)
							</button>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="oh-job-grid" data-oh-job-grid>
					<?php foreach ( $jobs as $job ) : ?>
						<?php
						$search_blob = strtolower(
							implode(
								' ',
								array( $job->title, $job->department, $job->category, $job->subject, $job->qualifications, $job->description )
							)
						);
						?>
						<article
							class="oh-job-card"
							data-oh-job-card
							data-dept="<?php echo esc_attr( strtolower( $job->department ) ); ?>"
							data-search="<?php echo esc_attr( $search_blob ); ?>"
						>
							<div class="oh-job-card-top">
								<span class="oh-tag oh-tag-dept"><?php echo esc_html( $job->department ); ?></span>
								<?php if ( ! empty( $job->category ) ) : ?>
									<span class="oh-tag oh-tag-cat"><?php echo esc_html( $job->category ); ?></span>
								<?php endif; ?>
							</div>
							<h3 class="oh-job-title"><?php echo esc_html( $job->title ); ?></h3>
							<div class="oh-job-meta">
								<span><?php echo esc_html( $job->location ); ?></span>
								<span>&middot;</span>
								<span><?php echo esc_html( $job->employment_type ); ?></span>
								<?php if ( ! empty( $job->experience_min ) ) : ?>
									<span>&middot;</span>
									<span>Exp: <?php echo esc_html( $job->experience_min ); ?></span>
								<?php endif; ?>
							</div>
							<?php if ( ! empty( $job->description ) ) : ?>
								<p class="oh-job-desc"><?php echo esc_html( wp_trim_words( $job->description, 26, '…' ) ); ?></p>
							<?php endif; ?>
							<?php if ( ! empty( $job->qualifications ) ) : ?>
								<p class="oh-job-qual"><strong>Qualification:</strong> <?php echo esc_html( wp_trim_words( $job->qualifications, 20, '…' ) ); ?></p>
							<?php endif; ?>
							<div class="oh-job-actions">
								<button
									type="button"
									class="oh-btn oh-btn-primary"
									data-oh-apply
									data-job-id="<?php echo esc_attr( (string) $job->id ); ?>"
									data-job-title="<?php echo esc_attr( $job->title ); ?>"
									data-job-meta="<?php echo esc_attr( $job->department . ( $job->category ? ' · ' . $job->category : '' ) . ' · ' . $job->employment_type ); ?>"
									data-job-qual="<?php echo esc_attr( $job->qualifications ); ?>"
									data-job-desc="<?php echo esc_attr( $job->description ); ?>"
								>
									Apply Now
								</button>
							</div>
						</article>
					<?php endforeach; ?>
				</div>

				<div class="oh-empty-state" data-oh-no-results hidden>
					<h3>No matching roles</h3>
					<p>Try clearing your search or switching departments.</p>
				</div>
			<?php endif; ?>

			<!-- Application Modal -->
			<div class="oh-modal" data-oh-modal hidden role="dialog" aria-modal="true" aria-labelledby="oh-apply-modal-title">
				<div class="oh-modal-backdrop" data-oh-close-modal></div>
				<div class="oh-modal-dialog">
					<button type="button" class="oh-modal-close" data-oh-close-modal aria-label="Close modal">&times;</button>
					<div class="oh-modal-head">
						<span class="oh-tag oh-tag-dept" data-oh-modal-meta></span>
						<h3 id="oh-apply-modal-title" data-oh-modal-title>Apply for Role</h3>
						<p class="oh-modal-desc" data-oh-modal-desc></p>
						<p class="oh-modal-qual" data-oh-modal-qual></p>
					</div>

					<form class="oh-apply-form" data-oh-apply-form enctype="multipart/form-data" novalidate>
						<input type="hidden" name="action" value="openhire_submit_application">
						<input type="hidden" name="job_id" value="" data-oh-field-job-id>
						<!-- Honeypot field -->
						<div class="oh-hp-field" aria-hidden="true">
							<label>Company Website <input type="text" name="company_website" tabindex="-1" autocomplete="off"></label>
						</div>

						<div class="oh-form-grid">
							<label class="oh-field">
								<span>Full Name *</span>
								<input type="text" name="applicant_name" required placeholder="e.g. Priya Sharma">
							</label>
							<label class="oh-field">
								<span>Email Address *</span>
								<input type="email" name="email" required placeholder="name@example.com">
							</label>
							<label class="oh-field">
								<span>Phone Number *</span>
								<input type="tel" name="phone" required placeholder="+91 98XXXXXXXX">
							</label>
							<label class="oh-field">
								<span>Total Experience</span>
								<input type="text" name="experience_years" placeholder="e.g. 4 years">
							</label>
							<label class="oh-field">
								<span>Highest Qualification</span>
								<input type="text" name="qualification" placeholder="e.g. M.Sc. Maths, B.Ed.">
							</label>
							<label class="oh-field">
								<span>Current School / Organisation</span>
								<input type="text" name="current_org" placeholder="Optional">
							</label>
						</div>

						<label class="oh-field oh-field-full">
							<span>Short Note / Teaching Summary</span>
							<textarea name="cover_note" rows="3" placeholder="Briefly share your subject expertise or relevant achievements (optional)."></textarea>
						</label>

						<div class="oh-field oh-field-full">
							<span>Upload Resume (PDF, DOC, or DOCX · max 5 MB) *</span>
							<div class="oh-dropzone" data-oh-dropzone>
								<input type="file" name="resume" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required data-oh-file-input>
								<div class="oh-dropzone-text" data-oh-file-label>
									<strong>Click to select</strong> or drag and drop your resume here
								</div>
							</div>
						</div>

						<div class="oh-form-message" data-oh-form-message hidden></div>

						<div class="oh-modal-footer">
							<button type="button" class="oh-btn oh-btn-ghost" data-oh-close-modal>Cancel</button>
							<button type="submit" class="oh-btn oh-btn-primary" data-oh-submit-btn>Submit Application</button>
						</div>
					</form>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
