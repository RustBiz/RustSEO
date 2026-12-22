<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Fields, Module, Plugin, Settings, Source, Variables};

use RustSEO\Schema\Types;

defined( 'ABSPATH' ) || exit;

/** Loads the SEO panel in the block editor, the classic editor and on term screens. */
class Editor extends Module {

	public function hooks() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_editor' ) );
		add_action( 'add_meta_boxes', array( $this, 'meta_box' ) );
		add_action( 'save_post', array( $this, 'save_classic' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'term_and_list_hooks' ) );
	}

	/** Shared scripts. Also used by the admin app. */
	public static function register_assets() {
		$base = RUSTSEO_URL . 'assets/';
		wp_register_style( 'rustseo', $base . 'css/rustseo.css', array(), RUSTSEO_VERSION );
		wp_register_script( 'rustseo-analysis', $base . 'js/analysis.js', array( 'wp-i18n' ), RUSTSEO_VERSION, true );
		wp_set_script_translations( 'rustseo-analysis', 'rustseo' );
		wp_register_script( 'rustseo-ui', $base . 'js/ui.js', array( 'wp-element', 'wp-i18n', 'wp-api-fetch', 'rustseo-analysis' ), RUSTSEO_VERSION, true );
		wp_set_script_translations( 'rustseo-ui', 'rustseo' );
	}

	private function enqueue( $data, $deps = array() ) {
		self::register_assets();
		wp_enqueue_media();
		wp_enqueue_style( 'rustseo' );
		wp_enqueue_script( 'rustseo-editor', RUSTSEO_URL . 'assets/js/editor.js', array_merge( array( 'rustseo-ui' ), $deps ), RUSTSEO_VERSION, true );
		wp_set_script_translations( 'rustseo-editor', 'rustseo' );
		wp_add_inline_script( 'rustseo-editor', 'window.rustseoEditor = ' . wp_json_encode( $data, JSON_HEX_TAG ) . ';', 'before' );
	}

	/** What the panel needs to preview and score this item. */
	private static function data( Context $ctx, $kind, $id, $mode ) {
		$vars = array();
		foreach ( Variables::labels() as $tag => $label ) {
			$vars[ $tag ] = $ctx->replace( '%%' . $tag . '%%' );
		}
		$vars['sep'] = Variables::sep();
		$type        = 'post' === $kind ? $ctx->object->post_type : $ctx->object->taxonomy;
		$setting     = ( 'post' === $kind ? ( $ctx->is_front() ? 'home' : "pt_$type" ) : "tax_$type" );
		$tax         = 'post' === $kind ? Variables::main_taxonomy( $type ) : '';
		$tax_object  = $tax ? get_taxonomy( $tax ) : null;
		return array(
			'mode'       => $mode,
			'kind'       => $kind,
			'id'         => $id,
			'published'  => 'post' === $kind && 'publish' === $ctx->object->post_status,
			'fields'     => Fields::all( $kind, $id ),
			'advanced'   => Fields::can_edit_advanced(),
			'vars'       => $vars,
			'templates'  => array( 'title' => Settings::get( $setting . '_title' ), 'description' => Settings::get( $setting . '_desc' ) ),
			'defaults'   => array(
				'noindex'        => (bool) Settings::get( $setting . '_noindex' ),
				'schema_page'    => Settings::get( $setting . '_schema_page' ) ?: 'WebPage',
				'schema_article' => Settings::get( $setting . '_schema_article' ) ?: 'None',
			),
			'pageTypes'    => Schema::PAGE_TYPES,
			'articleTypes' => Schema::ARTICLE_TYPES,
			'things'       => 'post' === $kind ? Types::all() : array(),
			'ai'           => Ai::available(),
			'home'       => home_url(),
			'url'        => $ctx->url(),
			'siteName'   => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'siteIcon'   => get_site_icon_url( 64 ),
			'locale'     => get_bloginfo( 'language' ),
			'image'      => $ctx->image()['url'] ?? '',
			'fallback'   => Settings::get( 'og_image' ),
			'xCard'      => Settings::get( 'x_card' ),
			'mainTax'    => $tax_object ? array( 'name' => $tax, 'rest' => $tax_object->rest_base ?: $tax, 'label' => $tax_object->labels->singular_name ) : null,
			'extra'      => 'post' === $kind ? Source::extra( $ctx->object ) : '',
			'moreTags'   => array_diff_key( Variables::labels(), Variables::LABELS ),
			'checks'     => array( 'readability' => (bool) Settings::get( 'check_readability' ), 'inclusive' => (bool) Settings::get( 'check_inclusive' ) ),
			'conflict'   => Plugin::conflict(),
		);
	}

	public function block_editor() {
		$post = get_post();
		if ( ! $post || ! isset( Plugin::post_types()[ $post->post_type ] ) || 'post' !== get_current_screen()->base ) {
			return;
		}
		$this->enqueue( self::data( Context::for_post( $post ), 'post', $post->ID, 'block' ), array( 'wp-plugins', 'wp-editor', 'wp-data', 'wp-core-data' ) );
	}

	/* ---------- Classic editor ---------- */

	public function meta_box( $type ) {
		if ( isset( Plugin::post_types()[ $type ] ) ) {
			// back_compat: hidden in the block editor, which has its own panel.
			add_meta_box( 'rustseo', __( 'SEO', 'rustseo' ), array( $this, 'render_box' ), $type, 'normal', 'high', array( '__back_compat_meta_box' => true ) );
		}
	}

	public function render_box( $post ) {
		if ( ! use_block_editor_for_post( $post ) ) {
			$this->enqueue( self::data( Context::for_post( $post ), 'post', $post->ID, 'classic' ) );
			$this->mount();
		}
	}

	private function mount() {
		wp_nonce_field( 'rustseo_save', 'rustseo_nonce' );
		echo '<input type="hidden" name="rustseo_fields" id="rustseo-fields" value=""><div id="rustseo-panel" class="rseo"></div>';
	}

	private function posted() {
		if ( ! isset( $_POST['rustseo_nonce'], $_POST['rustseo_fields'] ) || ! wp_verify_nonce( sanitize_key( $_POST['rustseo_nonce'] ), 'rustseo_save' ) ) {
			return array();
		}
		$values = json_decode( wp_unslash( $_POST['rustseo_fields'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is sanitised in Fields::save().
		return is_array( $values ) ? $values : array();
	}

	public function save_classic( $id, $post ) {
		$values = $this->posted();
		if ( $values && ! wp_is_post_revision( $id ) && ! wp_is_post_autosave( $id ) && isset( $_POST['post_ID'] ) && (int) $_POST['post_ID'] === $id && isset( Plugin::post_types()[ $post->post_type ] ) && current_user_can( 'edit_post', $id ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked in posted().
			Fields::save( 'post', $id, $values );
		}
	}

	/* ---------- Terms and list tables ---------- */

	public function term_and_list_hooks() {
		foreach ( array_keys( Plugin::taxonomies() ) as $tax ) {
			add_action( "{$tax}_edit_form", array( $this, 'term_form' ), 20, 2 );
		}
		add_action( 'edited_term', array( $this, 'save_term' ), 10, 3 );

		foreach ( array_keys( Plugin::post_types() ) as $type ) {
			add_filter( "manage_{$type}_posts_columns", static fn( $cols ) => $cols + array( 'rustseo' => __( 'SEO', 'rustseo' ) ) );
			add_action( "manage_{$type}_posts_custom_column", array( $this, 'column' ), 10, 2 );
		}
		add_action( 'admin_head-edit.php', static function () {
			echo '<style>.column-rustseo{width:70px}.rseo-chip{display:inline-block;min-width:30px;padding:1px 6px;border-radius:9px;text-align:center;font-weight:600;font-size:12px;background:#eceef0;color:#50575e}.rseo-chip.good{background:#d9f0e2;color:#12613a}.rseo-chip.ok{background:#fbe9c3;color:#754c00}.rseo-chip.poor{background:#fbdcd8;color:#9b1c10}</style>';
		} );
	}

	public function column( $column, $id ) {
		if ( 'rustseo' !== $column ) {
			return;
		}
		if ( Context::for_post( get_post( $id ) )->is_noindex() && 'publish' === get_post_status( $id ) ) {
			echo '<span class="rseo-chip">' . esc_html__( 'Hidden', 'rustseo' ) . '</span>';
			return;
		}
		$score = Fields::get( 'post', $id, 'score' );
		if ( '' === $score ) {
			echo '<span class="rseo-chip" aria-label="' . esc_attr__( 'Not checked yet', 'rustseo' ) . '">–</span>';
			return;
		}
		printf( '<span class="rseo-chip %s">%d</span>', esc_attr( $score >= 70 ? 'good' : ( $score >= 40 ? 'ok' : 'poor' ) ), (int) $score );
	}

	public function term_form( $term ) {
		$this->enqueue( self::data( Context::make( 'term', $term ), 'term', $term->term_id, 'term' ) );
		echo '<h2>' . esc_html__( 'SEO', 'rustseo' ) . '</h2>';
		$this->mount();
	}

	public function save_term( $id, $tt_id, $taxonomy ) {
		$values = $this->posted();
		if ( $values && isset( $_POST['tag_ID'] ) && (int) $_POST['tag_ID'] === (int) $id && current_user_can( 'edit_term', $id ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked in posted().
			Fields::save( 'term', $id, $values );
		}
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'site',
				'title'  => __( 'Writing checks', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'check_readability', 'type' => 'toggle', 'default' => true, 'label' => __( 'Check readability', 'rustseo' ), 'help' => __( 'Reading ease, linking words and passive voice only work for English so far. The other checks work in any language.', 'rustseo' ) ),
					array( 'id' => 'check_inclusive', 'type' => 'toggle', 'label' => __( 'Check for inclusive language', 'rustseo' ), 'help' => __( 'Points out phrases that may exclude people and suggests others. English only. Never affects your scores.', 'rustseo' ) ),
				),
			),
		);
	}
}
