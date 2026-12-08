<?php
/**
 * "Write a post" composer (bizink-core 0.40.0): a modal on the Marketing assistant page with just a title, a
 * short formatting toolbar (headings, bold/italic, lists, link) and a featured image picker, for clients who
 * don't need Elementor's full page builder for routine blog posts. Saves a normal post (draft or published);
 * anyone who needs more (categories, excerpt, revisions) still has the regular Posts screen, which now opens in
 * the standard editor by default too - see bz_core_mkt_edit_url() in marketing.php, and tools\blog_editor.py for
 * fixing up existing sites that still default new posts into Elementor from an earlier version of that function.
 *
 * GET  /wp-json/bizink/v1/blog-editor   {elementor_active, post_in_support} - whether a site needs the fix.
 * POST /wp-json/bizink/v1/blog-editor   {} - removes 'post' from elementor_cpt_support if it's there.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	function () {
		$admin = function () {
			return current_user_can( 'manage_options' );
		};
		register_rest_route(
			'bizink/v1',
			'/blog-editor',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $admin,
					'callback'            => function () {
						$support = (array) get_option( 'elementor_cpt_support', array( 'page' ) );
						return rest_ensure_response(
							array(
								'elementor_active' => class_exists( '\Elementor\Plugin' ),
								'post_in_support'  => in_array( 'post', $support, true ),
							)
						);
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $admin,
					'callback'            => function () {
						$support = (array) get_option( 'elementor_cpt_support', array( 'page' ) );
						$had     = in_array( 'post', $support, true );
						if ( $had ) {
							update_option( 'elementor_cpt_support', array_values( array_diff( $support, array( 'post' ) ) ) );
						}
						return rest_ensure_response( array( 'removed' => $had ) );
					},
				),
			)
		);
	}
);

/* ---------- Admin: the composer ---------- */

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'toplevel_page_bz-marketing' === $hook && current_user_can( 'edit_posts' ) ) {
			wp_enqueue_editor();
			wp_enqueue_media();
		}
	}
);

add_action( 'bz_core_marketing_hero_actions', 'bz_core_blog_editor_button' );
function bz_core_blog_editor_button() {
	if ( current_user_can( 'edit_posts' ) ) {
		echo '<button type="button" class="bzm-btn accent" data-bz-blog-open>Write a post</button>';
	}
}

/* Appended to the Marketing assistant page's own inline <style> (bz_core_render_marketing). */
function bz_core_blog_editor_css() {
	/*
	 * A plain overlay div, not a native <dialog> - a native dialog's own box sits in the browser's top layer
	 * and always wins hit-testing over an ordinary positioned element wherever they overlap, even one with a
	 * huge z-index (wp.media's modal, TinyMCE's format-menu flyout), making those unusable while open on top
	 * of it. Normal z-index stacking (below wp.media's 160000 and TinyMCE's 100100) lets both work untouched.
	 */
	return '.bz-blog-overlay{position:fixed;inset:0;z-index:99999;background:rgba(20,24,40,.55);display:flex;align-items:center;justify-content:center;padding:16px;box-sizing:border-box}'
		. '.bz-blog-overlay[hidden]{display:none}'
		. '.bz-blog-dialog{padding:0}.bz-blog-dialog .bzl-body{padding:20px 24px 24px}'
		. '.bz-blog-field{margin:0 0 14px}.bz-blog-field label{display:block;font-weight:600;margin:0 0 4px;color:#1d2327}'
		. '.bz-blog-field input[type=text]{width:100%;font-size:16px;padding:8px 10px;box-sizing:border-box}'
		. '.bz-blog-thumb{display:flex;align-items:center;gap:12px;margin:0 0 14px}'
		. '.bz-blog-thumb img{width:80px;height:80px;object-fit:cover;border-radius:6px;border:1px solid #dcdcde;background:#f0f0f1;display:block}'
		. '.bz-blog-noimg{width:80px;height:80px;border-radius:6px;border:1px dashed #c3c4c7;display:flex;align-items:center;justify-content:center;color:#787c82;font-size:12px;text-align:center}'
		. '.bz-blog-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:4px}';
}

function bz_core_blog_editor_dialog() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	?>
	<div class="bz-blog-overlay" id="bz-blog-overlay" hidden>
		<div class="bzl-dialog bz-blog-dialog" id="bz-blog-dialog" role="dialog" aria-modal="true" aria-labelledby="bz-blog-dialog-title">
			<header><span id="bz-blog-dialog-title">Write a post</span><button type="button" aria-label="Close" data-bz-blog-close>&times;</button></header>
			<div class="bzl-body">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bz-blog-form">
					<?php wp_nonce_field( 'bz_blog_save' ); ?>
					<input type="hidden" name="action" value="bz_blog_save">
					<input type="hidden" name="featured_image_id" id="bz-blog-thumb-id" value="0">
					<div class="bz-blog-field">
						<label for="bz-blog-title">Title</label>
						<input type="text" name="title" id="bz-blog-title" required>
					</div>
					<div class="bz-blog-thumb">
						<span id="bz-blog-thumb-preview"><span class="bz-blog-noimg">No image</span></span>
						<button type="button" class="bzm-btn ghost" data-bz-blog-pick-image>Choose featured image</button>
						<button type="button" class="bzm-btn link" data-bz-blog-clear-image hidden>Remove</button>
					</div>
					<div class="bz-blog-field">
						<label for="bz-blog-content">Post</label>
						<textarea name="content" id="bz-blog-content" rows="10"></textarea>
					</div>
					<div class="bz-blog-actions">
						<button type="button" class="bzm-btn ghost" data-bz-blog-close>Cancel</button>
						<button type="submit" name="bz_blog_status" value="draft" class="bzm-btn ghost">Save draft</button>
						<button type="submit" name="bz_blog_status" value="publish" class="bzm-btn primary">Publish</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	<script>
	(function () {
		var o = document.getElementById( 'bz-blog-overlay' );
		var d = document.getElementById( 'bz-blog-dialog' );
		if ( ! o || ! d ) {
			return;
		}
		var editorReady = false;
		function openEditor() {
			if ( editorReady || ! window.wp || ! wp.editor ) {
				return;
			}
			wp.editor.initialize( 'bz-blog-content', {
				tinymce: {
					wpautop: true,
					toolbar1: 'formatselect,bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo',
					toolbar2: '',
					block_formats: 'Paragraph=p;Heading 2=h2;Heading 3=h3;Heading 4=h4'
				},
				quicktags: false,
				mediaButtons: false
			} );
			editorReady = true;
		}
		function closeEditor() {
			if ( ! editorReady || ! window.wp || ! wp.editor ) {
				return;
			}
			wp.editor.remove( 'bz-blog-content' );
			editorReady = false;
		}
		function openDialog() {
			o.hidden = false;
			openEditor();
			document.getElementById( 'bz-blog-title' ).focus();
		}
		function closeDialog() {
			o.hidden = true;
			closeEditor();
		}
		document.querySelectorAll( '[data-bz-blog-open]' ).forEach( function ( b ) {
			b.addEventListener( 'click', openDialog );
		} );
		d.querySelectorAll( '[data-bz-blog-close]' ).forEach( function ( b ) {
			b.addEventListener( 'click', closeDialog );
		} );
		o.addEventListener( 'click', function ( e ) { if ( e.target === o ) closeDialog(); } );
		var mediaOpen = false;
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && ! o.hidden && ! mediaOpen ) {
				closeDialog();
			}
		} );

		document.getElementById( 'bz-blog-form' ).addEventListener( 'submit', function () {
			if ( window.tinymce && tinymce.get( 'bz-blog-content' ) ) {
				tinymce.triggerSave();
			}
		} );

		var frame = null;
		d.querySelector( '[data-bz-blog-pick-image]' ).addEventListener( 'click', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			if ( ! frame ) {
				frame = wp.media( { title: 'Choose a featured image', library: { type: 'image' }, multiple: false } );
				frame.on( 'open', function () { mediaOpen = true; } );
				frame.on( 'close', function () { mediaOpen = false; } );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					document.getElementById( 'bz-blog-thumb-id' ).value = a.id;
					var url = ( a.sizes && a.sizes.thumbnail ) ? a.sizes.thumbnail.url : a.url;
					document.getElementById( 'bz-blog-thumb-preview' ).innerHTML = '<img src="' + url + '" alt="">';
					d.querySelector( '[data-bz-blog-clear-image]' ).hidden = false;
				} );
			}
			frame.open();
		} );
		d.querySelector( '[data-bz-blog-clear-image]' ).addEventListener( 'click', function () {
			document.getElementById( 'bz-blog-thumb-id' ).value = 0;
			document.getElementById( 'bz-blog-thumb-preview' ).innerHTML = '<span class="bz-blog-noimg">No image</span>';
			this.hidden = true;
		} );
	})();
	</script>
	<?php
}
add_action( 'admin_footer-toplevel_page_bz-marketing', 'bz_core_blog_editor_dialog' );

add_action(
	'admin_post_bz_blog_save',
	function () {
		check_admin_referer( 'bz_blog_save' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Not allowed.' );
		}
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$status  = isset( $_POST['bz_blog_status'] ) && 'publish' === $_POST['bz_blog_status'] ? 'publish' : 'draft';
		$thumb   = isset( $_POST['featured_image_id'] ) ? absint( $_POST['featured_image_id'] ) : 0;
		if ( '' === $title ) {
			bz_core_mkt_back( 'A title is needed for the post.' );
		}
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_status'  => $status,
				'post_author'  => get_current_user_id(),
				'post_title'   => $title,
				'post_content' => $content,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			bz_core_mkt_back( 'Could not save the post: ' . $post_id->get_error_message() );
		}
		if ( $thumb ) {
			set_post_thumbnail( $post_id, $thumb );
		}
		bz_core_mkt_back( 'publish' === $status ? 'Post published.' : 'Draft saved.' );
	}
);
