<?php
/**
 * Per-content SEO fields and editor integration.
 *
 * @package FFASSEOAutoAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FFASSEOAUTOAI_Editor {
	const DESCRIPTION_KEY = '_ffasseoautoai_meta_description';
	const KEYWORDS_KEY    = '_ffasseoautoai_meta_keywords';
	const INDEX_KEY       = '_ffasseoautoai_robots_index';
	const FOLLOW_KEY      = '_ffasseoautoai_robots_follow';
	const NONCE_ACTION    = 'ffasseoautoai_save_editor_meta';
	const NONCE_NAME      = 'ffasseoautoai_editor_meta_nonce';

	/**
	 * Register fields for the block editor and REST API.
	 */
	public static function register_post_meta() {
		$post_types = class_exists( 'FFASSEOAUTOAI_Meta_Importer' )
			? array_keys( FFASSEOAUTOAI_Meta_Importer::get_supported_post_types() )
			: array( 'post', 'page' );

		foreach ( $post_types as $post_type ) {
			register_post_meta(
				$post_type,
				self::DESCRIPTION_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_textarea_field',
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
				)
			);

			register_post_meta(
				$post_type,
				self::KEYWORDS_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
				)
			);

			foreach ( array( self::INDEX_KEY, self::FOLLOW_KEY ) as $key ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => 'sanitize_key',
						'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
					)
				);
			}
		}
	}

	/**
	 * Check whether the current user may edit the requested post metadata.
	 *
	 * @param bool   $allowed Existing permission result.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id Post ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed = false, $meta_key = '', $post_id = 0 ) {
		unset( $allowed, $meta_key );
		return $post_id ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
	}

	/**
	 * Load the document settings panel on supported block-editor screens.
	 *
	 * @param string $hook Current admin hook.
	 */
	public static function enqueue_editor_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! post_type_supports( $screen->post_type, 'editor' ) || ! use_block_editor_for_post_type( $screen->post_type ) ) {
			return;
		}

		$supported = class_exists( 'FFASSEOAUTOAI_Meta_Importer' )
			? array_keys( FFASSEOAUTOAI_Meta_Importer::get_supported_post_types() )
			: array( 'post', 'page' );
		if ( ! in_array( $screen->post_type, $supported, true ) ) {
			return;
		}

		global $post;
		$post_id = $post instanceof WP_Post ? absint( $post->ID ) : 0;

		wp_enqueue_script(
			'ffasseoautoai-editor',
			FFASSEOAUTOAI_PLUGIN_URL . 'assets/editor.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data' ),
			FFASSEOAUTOAI_VERSION,
			true
		);

		wp_localize_script(
			'ffasseoautoai-editor',
			'FFASSEOAUTOAI_PAGE_META',
			array(
				'enabled'  => true,
				'lite'     => false,
				'post_id'  => $post_id,
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'ffasseoautoai-ai-editor' ),
				'ai_url'   => admin_url( 'admin.php?page=ffasseoautoai-ai-helper' ),
				'strings'  => array(
					'disclosure'         => __( 'Generating a proposal sends this page’s title, text and metadata, including unsaved edits, to the AI provider configured for this site.', 'ffas-seo-auto-ai' ),
					'generate'           => __( 'Generate with AI', 'ffas-seo-auto-ai' ),
					'generating'         => __( 'Generating proposal...', 'ffas-seo-auto-ai' ),
					'generated'          => __( 'Proposal inserted. Review it, then save or update the page.', 'ffas-seo-auto-ai' ),
					'generate_keywords'  => __( 'Generate keywords with AI', 'ffas-seo-auto-ai' ),
					'keywords_generated' => __( 'Keyword proposal inserted. Review it, then save or update the page.', 'ffas-seo-auto-ai' ),
					'keywords_help'      => __( 'Comma-separated editorial keywords. Google Search does not use the meta-keywords tag for ranking.', 'ffas-seo-auto-ai' ),
					'error'              => __( 'AI Helper could not generate a proposal.', 'ffas-seo-auto-ai' ),
					'save_first'         => __( 'Save the draft before generating a proposal.', 'ffas-seo-auto-ai' ),
					'settings_label'     => __( 'AI Helper settings', 'ffas-seo-auto-ai' ),
				),
			)
		);
	}

	/**
	 * Add a fallback meta box when the Classic Editor is active.
	 */
	public static function add_classic_meta_box() {
		$post_types = class_exists( 'FFASSEOAUTOAI_Meta_Importer' )
			? array_keys( FFASSEOAUTOAI_Meta_Importer::get_supported_post_types() )
			: array( 'post', 'page' );

		foreach ( $post_types as $post_type ) {
			if ( use_block_editor_for_post_type( $post_type ) ) {
				continue;
			}
			add_meta_box(
				'ffasseoautoai-meta-fields',
				__( 'FFAS SEO Auto AI', 'ffas-seo-auto-ai' ),
				array( __CLASS__, 'render_classic_meta_box' ),
				$post_type,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Render Classic Editor fields.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_classic_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		$description = (string) get_post_meta( $post->ID, self::DESCRIPTION_KEY, true );
		$keywords    = (string) get_post_meta( $post->ID, self::KEYWORDS_KEY, true );
		?>
		<p>
			<label for="ffasseoautoai-meta-description"><strong><?php esc_html_e( 'Meta description', 'ffas-seo-auto-ai' ); ?></strong></label>
			<textarea class="widefat" rows="4" id="ffasseoautoai-meta-description" name="ffasseoautoai_meta_description"><?php echo esc_textarea( $description ); ?></textarea>
		</p>
		<p>
			<label for="ffasseoautoai-meta-keywords"><strong><?php esc_html_e( 'Meta keywords', 'ffas-seo-auto-ai' ); ?></strong></label>
			<input class="widefat" type="text" id="ffasseoautoai-meta-keywords" name="ffasseoautoai_meta_keywords" value="<?php echo esc_attr( $keywords ); ?>" />
			<span class="description"><?php esc_html_e( 'Use comma-separated editorial keywords.', 'ffas-seo-auto-ai' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Save Classic Editor fields.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_classic_meta( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$description = isset( $_POST['ffasseoautoai_meta_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ffasseoautoai_meta_description'] ) ) : '';
		$keywords    = isset( $_POST['ffasseoautoai_meta_keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['ffasseoautoai_meta_keywords'] ) ) : '';
		update_post_meta( $post_id, self::DESCRIPTION_KEY, $description );
		update_post_meta( $post_id, self::KEYWORDS_KEY, $keywords );
	}

	/**
	 * Output saved description and keywords when another metadata plugin is not active.
	 */
	public static function render_meta_tags() {
		if ( is_admin() || ! is_singular() || self::should_defer_output() ) {
			return;
		}

		$post_id     = get_queried_object_id();
		$description = trim( (string) get_post_meta( $post_id, self::DESCRIPTION_KEY, true ) );
		$keywords    = trim( (string) get_post_meta( $post_id, self::KEYWORDS_KEY, true ) );

		if ( '' !== $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		if ( '' !== $keywords ) {
			echo '<meta name="keywords" content="' . esc_attr( $keywords ) . '" />' . "\n";
		}
	}

	/**
	 * Apply per-content robots choices through WordPress core's robots API.
	 *
	 * @param array $robots Existing directives.
	 * @return array
	 */
	public static function filter_robots( $robots ) {
		if ( ! is_singular() || self::should_defer_output() ) {
			return $robots;
		}

		$post_id = get_queried_object_id();
		$index   = get_post_meta( $post_id, self::INDEX_KEY, true );
		$follow  = get_post_meta( $post_id, self::FOLLOW_KEY, true );

		if ( 'noindex' === $index ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
		} elseif ( 'index' === $index ) {
			$robots['index'] = true;
			unset( $robots['noindex'] );
		}

		if ( 'nofollow' === $follow ) {
			$robots['nofollow'] = true;
			unset( $robots['follow'] );
		} elseif ( 'follow' === $follow ) {
			$robots['follow'] = true;
			unset( $robots['nofollow'] );
		}

		return $robots;
	}

	/**
	 * Avoid duplicate metadata when a supported SEO plugin is active.
	 *
	 * @return bool
	 */
	private static function should_defer_output() {
		return class_exists( 'FFASSEOAUTOAI_Meta_Importer' ) && FFASSEOAUTOAI_Meta_Importer::has_active_source_plugin();
	}
}
