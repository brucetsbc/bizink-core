<?php
/**
 * Client Hub: year-end checklist ([bz_year_end_checklist]).
 *
 * Interactive version of "what we need from you before {deadline}": filter pills (Step 1), grouped
 * checklist cards with checkbox / Upload / How to find this / Not applicable per item (Step 2), and a
 * notes + "I'm done" panel (Step 3) that emails the firm. Progress is kept in the visitor's own browser
 * (localStorage) - there is no login and nothing is ever uploaded to WordPress. See
 * docs/client-hub-spec.md section 6 for the full design.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The checklist master for a region (bz_core_tax_dates_country() country key, e.g. "au"), cached per request.
 * null when that region has no list yet.
 */
function bz_core_year_end_data( $country ) {
	static $cache = array();
	if ( array_key_exists( $country, $cache ) ) {
		return $cache[ $country ];
	}
	$path = dirname( __DIR__ ) . '/data/year-end-instructions/' . $country . '/master.json';
	$data = file_exists( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin data file.
	$cache[ $country ] = is_array( $data ) ? $data : null;
	return $cache[ $country ];
}

/**
 * The firm's year-end deadline as a Y-m-d string, or '' if not set.
 */
function bz_core_year_end_deadline() {
	$raw = bz_core_get( 'hub_docs_deadline' );
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
}

/**
 * The year used in the page's own wording and its localStorage key: the deadline's year, or this year.
 */
function bz_core_year_end_year() {
	$deadline = bz_core_year_end_deadline();
	return $deadline ? (int) substr( $deadline, 0, 4 ) : (int) current_datetime()->format( 'Y' );
}

/**
 * {deadline} in item titles/why text -> the firm's deadline, written out, or a safe fallback.
 */
function bz_core_year_end_fill( $text ) {
	$deadline = bz_core_year_end_deadline();
	$written  = $deadline ? gmdate( 'j F Y', strtotime( $deadline ) ) : 'the date your accountant gives you';
	return str_replace( '{deadline}', $written, $text );
}

/**
 * Where the checklist's Upload links go: the firm's own portal, or the Contact page if that isn't set yet.
 */
function bz_core_year_end_upload_url() {
	$url = bz_core_get( 'hub_upload_url' );
	return '' !== $url ? $url : bz_core_get( 'contact_url' );
}

/**
 * Next $count upcoming tax-date rows for the sidebar's key-dates list (same data as [bz_tax_dates view="upcoming"]).
 */
function bz_core_year_end_upcoming_dates( $country, $count ) {
	if ( ! function_exists( 'bz_core_tax_dates_rolling' ) ) {
		return array();
	}
	$months = bz_core_tax_dates_rolling( $country, 12 );
	$today  = bz_core_tax_dates_today_ts();
	$items  = array();
	foreach ( $months as $month ) {
		foreach ( $month['rows'] as $row ) {
			$ts = bz_core_tax_dates_row_ts( $month, $row );
			if ( $ts && $ts >= $today ) {
				$items[] = array( 'ts' => $ts, 'desc' => bz_core_tax_dates_desc( $row['desc'] ), 'label' => bz_core_tax_dates_text( $row['label'] ) );
			}
			if ( count( $items ) >= $count ) {
				return $items;
			}
		}
	}
	return $items;
}

add_shortcode(
	'bz_year_end_checklist',
	function () {
		$region  = bz_core_get( 'region' );
		$country = function_exists( 'bz_core_tax_dates_country' ) ? bz_core_tax_dates_country( $region ) : null;
		$data    = $country ? bz_core_year_end_data( $country ) : null;

		if ( ! $data ) {
			return '<p class="bz-ye-missing">The year-end checklist is not available for this region yet. Please contact us for what to send.</p>';
		}

		$firm     = bz_core_get( 'firm_name' );
		$year     = bz_core_year_end_year();
		$deadline = bz_core_year_end_deadline();
		$reply    = bz_core_get( 'hub_reply_time' );
		$reply    = '' !== $reply ? $reply : '2 business days';
		$upload   = bz_core_year_end_upload_url();
		$contact  = bz_core_get( 'contact_url' );

		/* Groups, in the order items first appear. */
		$groups = array();
		foreach ( $data['items'] as $item ) {
			$groups[ $item['group'] ][] = $item;
		}

		bz_core_year_end_enqueue();

		ob_start();
		?>
		<div class="bz-ye" data-year="<?php echo esc_attr( $year ); ?>" data-storage-key="bz_ye_<?php echo esc_attr( $year ); ?>"
			data-rest-url="<?php echo esc_url( rest_url( 'bizink/v1/year-end-checklist/submit' ) ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'bz_year_end_submit' ) ); ?>">

			<section class="bz-ye-hero">
				<div class="bz-ye-hero-main">
					<p class="bz-ye-eyebrow">Year-end <?php echo esc_html( $year ); ?></p>
					<h1 class="bz-ye-h1">Your <em>year-end</em> instructions</h1>
					<p class="bz-ye-intro">Tell us what applies to your business, then work through the list. Tick items as you go
						or mark them not applicable. Your progress is saved on this device.</p>
				</div>
				<div class="bz-ye-progress-card">
					<p class="bz-ye-progress-count"><span class="bz-ye-done-n">0</span> of <span class="bz-ye-total-n">0</span> items done</p>
					<div class="bz-ye-progress-bar"><div class="bz-ye-progress-fill"></div></div>
					<?php if ( $deadline ) : ?>
						<p class="bz-ye-progress-note">Please send everything by <?php echo esc_html( gmdate( 'j F Y', strtotime( $deadline ) ) ); ?>.</p>
					<?php endif; ?>
				</div>
			</section>

			<div class="bz-ye-body">
				<div class="bz-ye-main">

					<section class="bz-ye-step">
						<h2 class="bz-ye-step-h2">Step 1: What applies to your business?</h2>
						<div class="bz-ye-pills" role="group" aria-label="What applies to your business">
							<?php foreach ( $data['filters'] as $filter ) : ?>
								<button type="button" class="bz-ye-pill" data-filter="<?php echo esc_attr( $filter['key'] ); ?>"
									aria-pressed="<?php echo ! empty( $filter['default'] ) ? 'true' : 'false'; ?>">
									<?php echo esc_html( $filter['label'] ); ?>
								</button>
							<?php endforeach; ?>
						</div>
					</section>

					<section class="bz-ye-step">
						<h2 class="bz-ye-step-h2">Step 2: Gather and send</h2>
						<?php foreach ( $groups as $group_name => $items ) : ?>
							<div class="bz-ye-group">
								<div class="bz-ye-group-head">
									<h3><?php echo esc_html( $group_name ); ?></h3>
									<span class="bz-ye-group-count">0 / 0</span>
								</div>
								<ul class="bz-ye-items">
									<?php foreach ( $items as $item ) : ?>
										<li class="bz-ye-item" data-id="<?php echo esc_attr( $item['id'] ); ?>" data-tag="<?php echo esc_attr( (string) $item['tag'] ); ?>">
											<label class="bz-ye-item-label">
												<input type="checkbox" class="bz-ye-check">
												<span class="bz-ye-item-title"><?php echo esc_html( bz_core_year_end_fill( $item['title'] ) ); ?></span>
											</label>
											<p class="bz-ye-item-why"><?php echo esc_html( $item['why'] ); ?></p>
											<div class="bz-ye-item-actions">
												<a class="bz-ye-action" href="<?php echo esc_url( $upload ); ?>" target="_blank" rel="noopener">Upload</a>
												<?php if ( ! empty( $item['help_url'] ) ) : ?>
													<a class="bz-ye-action" href="<?php echo esc_url( $item['help_url'] ); ?>" target="_blank" rel="noopener">How to find this</a>
												<?php endif; ?>
												<button type="button" class="bz-ye-action bz-ye-na-toggle">Not applicable</button>
											</div>
											<span class="bz-ye-na-badge">N/A</span>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endforeach; ?>
					</section>

					<section class="bz-ye-step bz-ye-done-step">
						<div class="bz-ye-done-form">
							<h2 class="bz-ye-step-h2">Step 3: Let us know you're done</h2>
							<label class="bz-ye-field">Your name<input type="text" class="bz-ye-name" autocomplete="name"></label>
							<label class="bz-ye-field">Your email<input type="email" class="bz-ye-email" autocomplete="email"></label>
							<label class="bz-ye-field">Business name (optional)<input type="text" class="bz-ye-business"></label>
							<label class="bz-ye-field">Anything else we should know? (optional)<textarea class="bz-ye-notes" rows="3"></textarea></label>
							<input type="text" class="bz-ye-hp" name="bz_ye_website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px">
							<button type="button" class="bz-ye-submit">I'm done — send to <?php echo esc_html( $firm ); ?></button>
							<p class="bz-ye-submit-error" hidden>Sorry, that didn't go through. Please try again.</p>
						</div>
						<div class="bz-ye-thanks" hidden>
							<h2 class="bz-ye-step-h2">Thanks, we've got it.</h2>
							<p>Your team will confirm within <?php echo esc_html( $reply ); ?> and let you know if anything is missing.</p>
							<button type="button" class="bz-ye-edit-again">Edit my checklist</button>
						</div>
					</section>

				</div>

				<aside class="bz-ye-sidebar">
					<div class="bz-ye-side-card">
						<h3>Key dates</h3>
						<ul class="bz-ye-dates">
							<?php if ( $deadline ) : ?>
								<li class="bz-ye-date-row bz-ye-date-row-own">
									<span class="bz-ye-date-day"><?php echo esc_html( gmdate( 'j M', strtotime( $deadline ) ) ); ?></span>
									<span class="bz-ye-date-desc">Year-end documents to <?php echo esc_html( $firm ); ?></span>
								</li>
							<?php endif; ?>
							<?php foreach ( $country ? bz_core_year_end_upcoming_dates( $country, 3 ) : array() as $row ) : ?>
								<li class="bz-ye-date-row">
									<span class="bz-ye-date-day"><?php echo esc_html( gmdate( 'j M', $row['ts'] ) ); ?></span>
									<span class="bz-ye-date-desc"><?php echo wp_kses_post( $row['desc'] ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
					<div class="bz-ye-side-card bz-ye-side-grey">
						<h3>What happens next</h3>
						<ol class="bz-ye-next-list">
							<li>We review what you've sent and follow up on gaps.</li>
							<li>We prepare your financial statements and returns.</li>
							<li>We walk you through the results before filing.</li>
						</ol>
					</div>
					<div class="bz-ye-side-card">
						<h3>Stuck on something?</h3>
						<a class="bz-ye-message-btn" href="<?php echo esc_url( $contact ); ?>">Message us</a>
					</div>
				</aside>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
);

/**
 * "I'm done" submission: plain email to the firm (never a Bizink support ticket - the firm's own Client Details
 * email, with Reply-To the client so they can just hit reply).
 */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'bizink/v1',
			'/year-end-checklist/submit',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'bz_core_year_end_submit',
			)
		);
	}
);

function bz_core_year_end_submit( WP_REST_Request $request ) {
	$body = (array) $request->get_json_params();

	if ( ! empty( $body['website'] ) || ! wp_verify_nonce( (string) ( $body['nonce'] ?? '' ), 'bz_year_end_submit' ) ) {
		return new WP_Error( 'bz_year_end_invalid', "Sorry, that didn't go through. Please try again.", array( 'status' => 400 ) );
	}

	$name     = sanitize_text_field( (string) ( $body['name'] ?? '' ) );
	$email    = sanitize_email( (string) ( $body['email'] ?? '' ) );
	$business = sanitize_text_field( (string) ( $body['business'] ?? '' ) );
	$notes    = sanitize_textarea_field( (string) ( $body['notes'] ?? '' ) );
	$summary  = sanitize_textarea_field( (string) ( $body['summary'] ?? '' ) );
	$year     = (int) ( $body['year'] ?? bz_core_year_end_year() );

	$to = bz_core_get( 'email' );
	$to = '' !== $to ? $to : get_option( 'admin_email' );

	$who  = $business ? $business : ( $name ? $name : 'a client' );
	$lines = array(
		sprintf( 'Year-end (%d) checklist submitted by %s%s.', $year, $name ? $name : 'a client', $email ? ' (' . $email . ')' : '' ),
		$business ? 'Business: ' . $business : '',
		'',
		$summary,
	);
	if ( '' !== $notes ) {
		$lines[] = '';
		$lines[] = 'Notes from the client:';
		$lines[] = $notes;
	}

	$headers = array();
	if ( is_email( $email ) ) {
		$headers[] = 'Reply-To: ' . ( $name ? $name . ' <' . $email . '>' : $email );
	}

	$sent = wp_mail( $to, 'Year-end documents: ' . $who, implode( "\n", array_filter( $lines, 'strlen' ) ), $headers );
	if ( ! $sent ) {
		return new WP_Error( 'bz_year_end_send_failed', "Sorry, that didn't go through. Please try again.", array( 'status' => 500 ) );
	}
	return rest_ensure_response( array( 'ok' => true ) );
}

function bz_core_year_end_enqueue() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_register_style( 'bz-year-end', false, array(), BZ_CORE_VERSION );
	wp_enqueue_style( 'bz-year-end' );
	wp_add_inline_style( 'bz-year-end', bz_core_year_end_css() );
	wp_enqueue_script( 'bz-year-end', plugins_url( 'assets/js/year-end-checklist.js', dirname( __FILE__ ) ), array(), BZ_CORE_VERSION, true );
}

function bz_core_year_end_css() {
	return '
.bz-ye{--bz-ye-gap:24px;font-family:var(--font-body),sans-serif;color:var(--color-text);max-width:var(--container-max,1240px);margin:0 auto}
.bz-ye-hero{display:flex;flex-wrap:wrap;gap:var(--bz-ye-gap);justify-content:space-between;align-items:flex-start;background:var(--color-primary);color:#fff;padding:48px 32px;border-radius:var(--radius-panel,20px)}
.bz-ye-hero-main{flex:1 1 360px;max-width:640px}
.bz-ye-eyebrow{font-size:13px;font-weight:600;text-transform:uppercase;letter-spacing:.08em;color:var(--color-accent);margin:0 0 8px}
.bz-ye-h1{font-family:var(--font-heading),sans-serif;font-weight:800;font-size:clamp(28px,4vw,40px);margin:0 0 12px;color:#fff}
.bz-ye-h1 em{font-style:normal;font-weight:200}
.bz-ye-intro{color:#ccc;font-size:16px;line-height:1.6;margin:0}
.bz-ye-progress-card{flex:0 1 280px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);border-radius:var(--radius-card,16px);padding:20px}
.bz-ye-progress-count{margin:0 0 10px;font-weight:600}
.bz-ye-progress-bar{height:8px;border-radius:4px;background:rgba(255,255,255,.2);overflow:hidden}
.bz-ye-progress-fill{height:100%;width:0;background:var(--color-accent);transition:width .25s}
.bz-ye-progress-note{margin:10px 0 0;font-size:13px;color:#ccc}
.bz-ye-body{display:flex;gap:var(--bz-ye-gap);align-items:flex-start;margin-top:var(--bz-ye-gap)}
.bz-ye-main{flex:1 1 640px;min-width:0}
.bz-ye-sidebar{flex:0 0 300px;display:flex;flex-direction:column;gap:16px}
.bz-ye-step{margin-bottom:32px}
.bz-ye-step-h2{font-family:var(--font-heading),sans-serif;font-weight:800;font-size:22px;margin:0 0 16px}
.bz-ye-pills{display:flex;flex-wrap:wrap;gap:10px;background:var(--color-surface-alt);padding:16px;border-radius:var(--radius-card,16px)}
.bz-ye-pill{border:1px solid var(--color-border);background:#fff;color:var(--color-text);border-radius:999px;padding:8px 16px;font-size:14px;cursor:pointer;min-height:44px}
.bz-ye-pill[aria-pressed="true"]{background:var(--color-primary);border-color:var(--color-primary);color:#fff}
.bz-ye-group{border:1px solid var(--color-border);border-radius:var(--radius-card,16px);margin-bottom:16px;overflow:hidden}
.bz-ye-group-head{display:flex;justify-content:space-between;align-items:center;background:var(--color-surface-alt);padding:12px 20px}
.bz-ye-group-head h3{margin:0;font-size:16px;font-weight:700}
.bz-ye-group-count{font-size:13px;color:var(--color-text-muted)}
.bz-ye-items{list-style:none;margin:0;padding:0}
.bz-ye-item{padding:16px 20px;border-top:1px solid var(--color-border)}
.bz-ye-item:first-child{border-top:0}
.bz-ye-item.bz-ye-hidden{display:none}
.bz-ye-item-label{display:flex;gap:10px;align-items:flex-start;cursor:pointer;font-weight:600}
.bz-ye-check{width:20px;height:20px;margin-top:2px;flex-shrink:0}
.bz-ye-item.is-done .bz-ye-item-title{text-decoration:line-through;color:var(--color-text-muted)}
.bz-ye-item-why{margin:4px 0 10px 30px;font-size:13px;color:var(--color-text-muted)}
.bz-ye-item-actions{display:flex;gap:16px;margin-left:30px;flex-wrap:wrap}
.bz-ye-action{background:none;border:0;padding:0;font-size:13px;font-weight:600;color:var(--color-primary);text-decoration:underline;cursor:pointer;min-height:auto}
.bz-ye-na-badge{display:none;margin-left:30px;margin-top:8px;font-size:11px;font-weight:700;text-transform:uppercase;background:var(--color-surface-alt);border-radius:4px;padding:2px 8px}
.bz-ye-item.is-na{opacity:.5}
.bz-ye-item.is-na .bz-ye-na-badge{display:inline-block}
.bz-ye-item.is-na .bz-ye-na-toggle{text-decoration:none;font-weight:800}
.bz-ye-done-step{background:var(--color-primary);color:#fff;border-radius:var(--radius-panel,20px);padding:32px}
.bz-ye-done-step .bz-ye-step-h2{color:#fff}
.bz-ye-field{display:block;font-size:13px;font-weight:600;margin-bottom:14px}
.bz-ye-field input,.bz-ye-field textarea{display:block;width:100%;margin-top:6px;border:0;border-radius:8px;padding:10px 12px;font-size:15px;font-family:inherit;box-sizing:border-box}
.bz-ye-submit{background:var(--color-accent);color:var(--color-accent-contrast,#000);border:0;border-radius:var(--radius-button,10px);padding:14px 24px;font-weight:700;font-size:15px;cursor:pointer;min-height:44px}
.bz-ye-submit[disabled]{opacity:.6;cursor:default}
.bz-ye-submit-error{color:#ffb4b4;font-size:13px}
.bz-ye-thanks p{color:#ccc}
.bz-ye-edit-again{background:none;border:1px solid rgba(255,255,255,.4);color:#fff;border-radius:var(--radius-button,10px);padding:10px 18px;cursor:pointer;margin-top:12px}
.bz-ye-side-card{border:1px solid var(--color-border);border-radius:var(--radius-card,16px);padding:20px}
.bz-ye-side-card h3{margin:0 0 12px;font-size:15px;font-weight:700}
.bz-ye-side-grey{background:var(--color-surface-alt)}
.bz-ye-dates{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:12px}
.bz-ye-date-row{display:flex;gap:12px;align-items:baseline;font-size:13px}
.bz-ye-date-day{font-family:var(--font-heading),sans-serif;font-weight:800;color:var(--color-primary);flex:0 0 52px}
.bz-ye-date-row-own{font-weight:700}
.bz-ye-date-row-own .bz-ye-date-day{color:var(--color-accent)}
.bz-ye-next-list{margin:0;padding-left:18px;font-size:13px;line-height:1.6}
.bz-ye-message-btn{display:inline-block;background:var(--color-accent);color:var(--color-accent-contrast,#000);border-radius:var(--radius-button,10px);padding:10px 18px;font-weight:700;font-size:14px;text-decoration:none;min-height:44px}
.bz-ye-missing{padding:16px 18px;background:#FFF7E3;border:1px solid #F3DFA6;border-radius:var(--radius-card,8px)}
@media (max-width:900px){.bz-ye-body{flex-direction:column}.bz-ye-sidebar{flex:1 1 auto}}
@media (max-width:600px){.bz-ye-hero{padding:32px 20px}}
';
}
