<?php
/**
 * Plugin Name: SBHS Horizontal Scroll Pro
 * Description: Scroll orizzontale dinamico tramite shortcode, con supporto per CPT e pagina di impostazioni.
 * Version: 2.0.9
 * Author: Stefano
 * License: GPL2+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SBHS_Horizontal_Scroll {

	private static $instance = null;
	private $option_name = 'sbhs_settings';
	private $rewrite_option_name = 'sbhs_rewrite_flushed_v2';

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function activate() {
		$instance = self::get_instance();
		$instance->register_cpt();
		flush_rewrite_rules( false );
		update_option( $instance->rewrite_option_name, 1 );
	}

	public static function deactivate() {
		flush_rewrite_rules( false );
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_cpt' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 20 );
		add_action( 'add_meta_boxes', array( $this, 'add_slide_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_slide_meta_boxes' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_shortcode( 'sbhs_horizontal_scroll', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Aggiunge Meta Box per il colore di sfondo della slide.
	 */
	public function add_slide_meta_boxes() {
		add_meta_box(
			'sbhs_slide_options',
			'Opzioni Slide',
			array( $this, 'render_slide_meta_box' ),
			'sbhs_slide',
			'side',
			'default'
		);
	}

	public function render_slide_meta_box( $post ) {
		$bg_color = get_post_meta( $post->ID, '_sbhs_bg_color', true );
		$text_color = get_post_meta( $post->ID, '_sbhs_text_color', true );
		$bg_image_id = (int) get_post_meta( $post->ID, '_sbhs_bg_image_id', true );
		$bg_image_url = $bg_image_id ? wp_get_attachment_image_url( $bg_image_id, 'large' ) : '';
		$bg_size = get_post_meta( $post->ID, '_sbhs_bg_size', true );
		$bg_position = get_post_meta( $post->ID, '_sbhs_bg_position', true );
		$bg_repeat = get_post_meta( $post->ID, '_sbhs_bg_repeat', true );
		$bg_attachment = get_post_meta( $post->ID, '_sbhs_bg_attachment', true );
		$bg_size = $bg_size ? $bg_size : 'cover';
		$bg_position = $bg_position ? $bg_position : 'center center';
		$bg_repeat = $bg_repeat ? $bg_repeat : 'no-repeat';
		$bg_attachment = $bg_attachment ? $bg_attachment : 'scroll';
		wp_nonce_field( 'sbhs_slide_meta_nonce', 'sbhs_slide_meta_nonce' );
		?>
		<p>
			<label for="sbhs_bg_color">Colore Sfondo:</label><br>
			<input type="color" id="sbhs_bg_color" name="sbhs_bg_color" value="<?php echo esc_attr( $bg_color ? $bg_color : '#ffffff' ); ?>" style="width:100%">
		</p>
		<p>
			<label for="sbhs_text_color">Colore Testo:</label><br>
			<input type="color" id="sbhs_text_color" name="sbhs_text_color" value="<?php echo esc_attr( $text_color ? $text_color : '#000000' ); ?>" style="width:100%">
		</p>
		<hr>
		<p><strong>Immagine di Sfondo</strong></p>
		<input type="hidden" id="sbhs_bg_image_id" name="sbhs_bg_image_id" value="<?php echo esc_attr( $bg_image_id ); ?>">
		<p>
			<button type="button" class="button" id="sbhs_bg_image_select">Seleziona immagine</button>
			<button type="button" class="button" id="sbhs_bg_image_remove">Rimuovi immagine</button>
		</p>
		<div id="sbhs_bg_image_preview" style="margin-bottom:10px;">
			<?php if ( $bg_image_url ) : ?>
				<img src="<?php echo esc_url( $bg_image_url ); ?>" alt="" style="display:block;max-width:100%;height:auto;">
			<?php endif; ?>
		</div>
		<p>
			<label for="sbhs_bg_size">Dimensione:</label><br>
			<select id="sbhs_bg_size" name="sbhs_bg_size" style="width:100%;">
				<option value="cover" <?php selected( $bg_size, 'cover' ); ?>>cover</option>
				<option value="contain" <?php selected( $bg_size, 'contain' ); ?>>contain</option>
				<option value="auto" <?php selected( $bg_size, 'auto' ); ?>>auto</option>
			</select>
		</p>
		<p>
			<label for="sbhs_bg_position">Posizione:</label><br>
			<select id="sbhs_bg_position" name="sbhs_bg_position" style="width:100%;">
				<option value="center center" <?php selected( $bg_position, 'center center' ); ?>>center center</option>
				<option value="top center" <?php selected( $bg_position, 'top center' ); ?>>top center</option>
				<option value="bottom center" <?php selected( $bg_position, 'bottom center' ); ?>>bottom center</option>
				<option value="center left" <?php selected( $bg_position, 'center left' ); ?>>center left</option>
				<option value="center right" <?php selected( $bg_position, 'center right' ); ?>>center right</option>
			</select>
		</p>
		<p>
			<label for="sbhs_bg_repeat">Ripetizione:</label><br>
			<select id="sbhs_bg_repeat" name="sbhs_bg_repeat" style="width:100%;">
				<option value="no-repeat" <?php selected( $bg_repeat, 'no-repeat' ); ?>>no-repeat</option>
				<option value="repeat" <?php selected( $bg_repeat, 'repeat' ); ?>>repeat</option>
				<option value="repeat-x" <?php selected( $bg_repeat, 'repeat-x' ); ?>>repeat-x</option>
				<option value="repeat-y" <?php selected( $bg_repeat, 'repeat-y' ); ?>>repeat-y</option>
			</select>
		</p>
		<p>
			<label for="sbhs_bg_attachment">Attachment:</label><br>
			<select id="sbhs_bg_attachment" name="sbhs_bg_attachment" style="width:100%;">
				<option value="scroll" <?php selected( $bg_attachment, 'scroll' ); ?>>scroll</option>
				<option value="fixed" <?php selected( $bg_attachment, 'fixed' ); ?>>fixed</option>
			</select>
		</p>
		<script>
			(function($){
				'use strict';
				let frame;
				const $id = $('#sbhs_bg_image_id');
				const $preview = $('#sbhs_bg_image_preview');

				$('#sbhs_bg_image_select').on('click', function(e){
					e.preventDefault();
					if(frame){
						frame.open();
						return;
					}
					frame = wp.media({
						title: 'Seleziona immagine di sfondo',
						button: { text: 'Usa immagine' },
						multiple: false
					});
					frame.on('select', function(){
						const attachment = frame.state().get('selection').first().toJSON();
						$id.val(attachment.id);
						$preview.html('<img src="' + attachment.url + '" alt="" style="display:block;max-width:100%;height:auto;">');
					});
					frame.open();
				});

				$('#sbhs_bg_image_remove').on('click', function(e){
					e.preventDefault();
					$id.val('');
					$preview.html('');
				});
			})(jQuery);
		</script>
		<?php
	}

	public function save_slide_meta_boxes( $post_id ) {
		if ( ! isset( $_POST['sbhs_slide_meta_nonce'] ) || ! wp_verify_nonce( $_POST['sbhs_slide_meta_nonce'], 'sbhs_slide_meta_nonce' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( isset( $_POST['sbhs_bg_color'] ) ) {
			update_post_meta( $post_id, '_sbhs_bg_color', sanitize_hex_color( $_POST['sbhs_bg_color'] ) );
		}
		if ( isset( $_POST['sbhs_text_color'] ) ) {
			update_post_meta( $post_id, '_sbhs_text_color', sanitize_hex_color( $_POST['sbhs_text_color'] ) );
		}
		if ( isset( $_POST['sbhs_bg_image_id'] ) ) {
			update_post_meta( $post_id, '_sbhs_bg_image_id', absint( $_POST['sbhs_bg_image_id'] ) );
		}

		$allowed_size = array( 'cover', 'contain', 'auto' );
		$allowed_position = array( 'center center', 'top center', 'bottom center', 'center left', 'center right' );
		$allowed_repeat = array( 'no-repeat', 'repeat', 'repeat-x', 'repeat-y' );
		$allowed_attachment = array( 'scroll', 'fixed' );

		$bg_size = isset( $_POST['sbhs_bg_size'] ) ? sanitize_text_field( $_POST['sbhs_bg_size'] ) : 'cover';
		$bg_position = isset( $_POST['sbhs_bg_position'] ) ? sanitize_text_field( $_POST['sbhs_bg_position'] ) : 'center center';
		$bg_repeat = isset( $_POST['sbhs_bg_repeat'] ) ? sanitize_text_field( $_POST['sbhs_bg_repeat'] ) : 'no-repeat';
		$bg_attachment = isset( $_POST['sbhs_bg_attachment'] ) ? sanitize_text_field( $_POST['sbhs_bg_attachment'] ) : 'scroll';

		update_post_meta( $post_id, '_sbhs_bg_size', in_array( $bg_size, $allowed_size, true ) ? $bg_size : 'cover' );
		update_post_meta( $post_id, '_sbhs_bg_position', in_array( $bg_position, $allowed_position, true ) ? $bg_position : 'center center' );
		update_post_meta( $post_id, '_sbhs_bg_repeat', in_array( $bg_repeat, $allowed_repeat, true ) ? $bg_repeat : 'no-repeat' );
		update_post_meta( $post_id, '_sbhs_bg_attachment', in_array( $bg_attachment, $allowed_attachment, true ) ? $bg_attachment : 'scroll' );
	}

	public function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'sbhs_slide' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_media();
	}

	/**
	 * Registra il Custom Post Type "SBHS Slide" per i contenuti dello scroll.
	 */
	public function register_cpt() {
		$labels = array(
			'name'               => 'SBHS Slides',
			'singular_name'      => 'SBHS Slide',
			'add_new'            => 'Aggiungi Nuova',
			'add_new_item'       => 'Aggiungi Nuova SBHS Slide',
			'edit_item'          => 'Modifica SBHS Slide',
			'new_item'           => 'Nuova SBHS Slide',
			'view_item'          => 'Vedi SBHS Slide',
			'search_items'       => 'Cerca SBHS Slides',
			'not_found'          => 'Nessuna SBHS Slide trovata',
			'not_found_in_trash' => 'Nessuna SBHS Slide trovata nel cestino',
		);

		$args = array(
			'labels'              => $labels,
			'public'              => true,
			'has_archive'         => false,
			'publicly_queryable'  => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'query_var'           => true,
			'rewrite'             => array( 'slug' => 'sbhs-slide' ),
			'capability_type'     => 'post',
			'hierarchical'        => false,
			'supports'            => array( 'title', 'editor', 'thumbnail', 'revisions', 'excerpt', 'page-attributes' ),
			'show_in_rest'        => true, // Supporto per Gutenberg
			'menu_icon'           => 'dashicons-leftright',
		);

		register_post_type( 'sbhs_slide', $args );
	}

	/**
	 * Flush rewrite rules once after plugin update/first load.
	 */
	public function maybe_flush_rewrite_rules() {
		if ( get_option( $this->rewrite_option_name ) ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( $this->rewrite_option_name, 1 );
	}

	/**
	 * Aggiunge la pagina delle impostazioni.
	 */
	public function add_settings_page() {
		add_submenu_page(
			'edit.php?post_type=sbhs_slide',
			'SBHS Horizontal Scroll Settings',
			'Impostazioni SBHS',
			'manage_options',
			'sbhs-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Registra le impostazioni.
	 */
	public function register_settings() {
		register_setting( $this->option_name, $this->option_name, array( $this, 'sanitize_settings' ) );

		add_settings_section(
			'sbhs_main_section',
			'Impostazioni Layout',
			null,
			'sbhs-settings'
		);

		add_settings_field(
			'header_offset',
			'Header Offset (px)',
			array( $this, 'render_number_field' ),
			'sbhs-settings',
			'sbhs_main_section',
			array( 'label_for' => 'header_offset', 'default' => 0 )
		);

		add_settings_field(
			'section_height_desktop',
			'Altezza Desktop (vh)',
			array( $this, 'render_number_field' ),
			'sbhs-settings',
			'sbhs_main_section',
			array( 'label_for' => 'section_height_desktop', 'default' => 100 )
		);

		add_settings_field(
			'section_height_mobile',
			'Altezza Mobile (vh)',
			array( $this, 'render_number_field' ),
			'sbhs-settings',
			'sbhs_main_section',
			array( 'label_for' => 'section_height_mobile', 'default' => 100 )
		);

		add_settings_field(
			'mobile_breakpoint',
			'Mobile Breakpoint (px)',
			array( $this, 'render_number_field' ),
			'sbhs-settings',
			'sbhs_main_section',
			array( 'label_for' => 'mobile_breakpoint', 'default' => 768 )
		);

		add_settings_field(
			'mobile_behavior',
			'Comportamento Mobile',
			array( $this, 'render_mobile_behavior_field' ),
			'sbhs-settings',
			'sbhs_main_section'
		);

		add_settings_field(
			'release_threshold',
			'Soglia extra-scroll (px)',
			array( $this, 'render_number_field' ),
			'sbhs-settings',
			'sbhs_main_section',
			array(
				'label_for'   => 'release_threshold',
				'default'     => 160,
				'description' => 'Scroll aggiuntivo richiesto sull’ultima o prima slide prima di tornare allo scroll verticale.',
			)
		);

		add_settings_field(
			'vertical_unlock_offset',
			'Offset uscita verticale (px)',
			array( $this, 'render_number_field' ),
			'sbhs-settings',
			'sbhs_main_section',
			array(
				'label_for'   => 'vertical_unlock_offset',
				'default'     => 0,
				'description' => 'Offset applicato quando si passa dalla sezione orizzontale allo scroll verticale successivo. Usa valori negativi se il contenuto finisce sotto l’header.',
			)
		);

		add_settings_field(
			'visual_debug',
			'Debug Visivo',
			array( $this, 'render_checkbox_field' ),
			'sbhs-settings',
			'sbhs_main_section',
			array(
				'label_for'   => 'visual_debug',
				'description' => 'Mostra overlay debug visivo nel frontend.',
			)
		);
	}

	public function sanitize_settings( $input ) {
		$output = is_array( $input ) ? $input : array();

		$legacy_section_height = isset( $output['section_height'] ) ? max( 10, (int) $output['section_height'] ) : 100;

		$output['header_offset']         = isset( $output['header_offset'] ) ? (int) $output['header_offset'] : 0;
		$output['section_height_desktop'] = isset( $output['section_height_desktop'] ) ? max( 10, (int) $output['section_height_desktop'] ) : $legacy_section_height;
		$output['section_height_mobile']  = isset( $output['section_height_mobile'] ) ? max( 10, (int) $output['section_height_mobile'] ) : $legacy_section_height;
		$output['mobile_breakpoint']      = isset( $output['mobile_breakpoint'] ) ? max( 320, (int) $output['mobile_breakpoint'] ) : 768;
		$output['release_threshold']      = isset( $output['release_threshold'] ) ? max( 0, (int) $output['release_threshold'] ) : 160;
		$output['vertical_unlock_offset'] = isset( $output['vertical_unlock_offset'] ) ? (int) $output['vertical_unlock_offset'] : 0;

		unset( $output['section_height'] );

		$allowed_behaviors = array( 'horizontal', 'stack' );
		$behavior          = isset( $output['mobile_behavior'] ) ? sanitize_key( $output['mobile_behavior'] ) : 'horizontal';
		$output['mobile_behavior'] = in_array( $behavior, $allowed_behaviors, true ) ? $behavior : 'horizontal';
		$output['visual_debug'] = ! empty( $output['visual_debug'] ) ? 1 : 0;

		return $output;
	}

	public function render_number_field( $args ) {
		$options = get_option( $this->option_name );
		$id      = $args['label_for'];
		$value   = isset( $options[ $id ] ) ? $options[ $id ] : $args['default'];
		echo "<input type='number' id='$id' name='{$this->option_name}[$id]' value='" . esc_attr( $value ) . "' class='small-text'> ";
		if ( strpos( $id, 'height' ) !== false ) {
			echo "vh";
		} else {
			echo "px";
		}
		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	public function render_mobile_behavior_field() {
		$options  = get_option( $this->option_name );
		$behavior = isset( $options['mobile_behavior'] ) ? $options['mobile_behavior'] : 'horizontal';
		?>
		<select id="mobile_behavior" name="<?php echo esc_attr( $this->option_name ); ?>[mobile_behavior]">
			<option value="horizontal" <?php selected( $behavior, 'horizontal' ); ?>>Orizzontale (come desktop)</option>
			<option value="stack" <?php selected( $behavior, 'stack' ); ?>>Stack verticale</option>
		</select>
		<p class="description">Su dispositivi mobile: scegli se mantenere lo scroll orizzontale o mostrare le sezioni in colonna.</p>
		<?php
	}

	public function render_checkbox_field( $args ) {
		$options     = get_option( $this->option_name );
		$id          = $args['label_for'];
		$is_checked  = ! empty( $options[ $id ] );
		$description = isset( $args['description'] ) ? $args['description'] : '';
		?>
		<label for="<?php echo esc_attr( $id ); ?>">
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->option_name ); ?>[<?php echo esc_attr( $id ); ?>]" value="1" <?php checked( $is_checked ); ?>>
			<?php if ( $description ) : ?>
				<span><?php echo esc_html( $description ); ?></span>
			<?php endif; ?>
		</label>
		<?php
	}

	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1>SBHS Horizontal Scroll Settings</h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( $this->option_name );
				do_settings_sections( 'sbhs-settings' );
				submit_button();
				?>
			</form>
			<h2>Utilizzo</h2>
			<p>Usa lo shortcode <code>[sbhs_horizontal_scroll]</code> per mostrare le slide registrate.</p>
			<p>Puoi filtrare per categoria (se aggiunta) o limitare il numero: <code>[sbhs_horizontal_scroll posts_per_page="5"]</code></p>
		</div>
		<?php
	}

	/**
	 * Carica gli asset.
	 */
	public function enqueue_assets() {
		if ( is_admin() ) {
			return;
		}

		$plugin_url  = plugin_dir_url( __FILE__ );
		$plugin_path = plugin_dir_path( __FILE__ );
		$options     = get_option( $this->option_name );

		wp_enqueue_style(
			'sbhs-horizontal-scroll-style',
			$plugin_url . 'assets/css/sbhs-horizontal-scroll.css',
			array(),
			time() // Anti-cache dinamico
		);

		wp_enqueue_script( 'sbhs-gsap', 'https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js', array(), '3.12.5', true );
		wp_enqueue_script( 'sbhs-gsap-scrolltrigger', 'https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js', array( 'sbhs-gsap' ), '3.12.5', true );

		wp_enqueue_script(
			'sbhs-horizontal-scroll-script',
			$plugin_url . 'assets/js/sbhs-horizontal-scroll.js',
			array( 'sbhs-gsap-scrolltrigger' ),
			time(), // Anti-cache dinamico
			true
		);

		// Passa le impostazioni al JS
		wp_localize_script( 'sbhs-horizontal-scroll-script', 'sbhsSettings', array(
			'headerOffset'         => isset( $options['header_offset'] ) ? (int)$options['header_offset'] : 0,
			'sectionHeight'        => isset( $options['section_height_desktop'] ) ? (int)$options['section_height_desktop'] : 100,
			'sectionHeightDesktop' => isset( $options['section_height_desktop'] ) ? (int)$options['section_height_desktop'] : 100,
			'sectionHeightMobile'  => isset( $options['section_height_mobile'] ) ? (int)$options['section_height_mobile'] : ( isset( $options['section_height_desktop'] ) ? (int)$options['section_height_desktop'] : 100 ),
			'mobileBreakpoint'     => isset( $options['mobile_breakpoint'] ) ? (int)$options['mobile_breakpoint'] : 768,
			'mobileBehavior'       => isset( $options['mobile_behavior'] ) ? sanitize_key( $options['mobile_behavior'] ) : 'horizontal',
			'releaseThreshold'     => isset( $options['release_threshold'] ) ? (int)$options['release_threshold'] : 160,
			'verticalUnlockOffset' => isset( $options['vertical_unlock_offset'] ) ? (int)$options['vertical_unlock_offset'] : 0,
			'visualDebug'          => ! empty( $options['visual_debug'] ),
		) );

		// Aggiungi CSS inline per le variabili dinamiche
		$section_height_desktop = isset( $options['section_height_desktop'] ) ? (int)$options['section_height_desktop'] : 100;
		$section_height_mobile  = isset( $options['section_height_mobile'] ) ? (int)$options['section_height_mobile'] : $section_height_desktop;
		$mobile_breakpoint      = isset( $options['mobile_breakpoint'] ) ? max( 320, (int)$options['mobile_breakpoint'] ) : 768;
		$mobile_max_width       = max( 0, $mobile_breakpoint - 1 );
		$custom_css = "
			:root {
				--sbhs-section-height: {$section_height_desktop}vh;
			}
			@media (max-width: {$mobile_max_width}px) {
				:root {
					--sbhs-section-height: {$section_height_mobile}vh;
				}
			}
		";
		wp_add_inline_style( 'sbhs-horizontal-scroll-style', $custom_css );
	}

	private function render_slide_content( $post_id ) {
		if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) ) {
			$elementor_document = \Elementor\Plugin::$instance->documents->get( $post_id );
			if ( $elementor_document && $elementor_document->is_built_with_elementor() ) {
				$content = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post_id, true );
				if ( '' !== trim( $content ) ) {
					return array(
						'content'      => $content,
						'is_elementor' => true,
					);
				}
			}
		}

		ob_start();
		?>
		<div class="sbhs-panel-content">
			<?php if ( has_post_thumbnail( $post_id ) ) : ?>
				<div class="sbhs-panel-image">
					<?php echo get_the_post_thumbnail( $post_id, 'full' ); ?>
				</div>
			<?php endif; ?>
			<div class="sbhs-panel-text">
				<h2><?php echo esc_html( get_the_title( $post_id ) ); ?></h2>
				<div class="sbhs-panel-body">
					<?php echo apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) ); ?>
				</div>
			</div>
		</div>
		<?php

		return array(
			'content'      => ob_get_clean(),
			'is_elementor' => false,
		);
	}

	/**
	 * Rendering dello shortcode.
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
		), $atts, 'sbhs_horizontal_scroll' );

		$query = new WP_Query( array(
			'post_type'      => 'sbhs_slide',
			'posts_per_page' => $atts['posts_per_page'],
			'orderby'        => $atts['orderby'],
			'order'          => $atts['order'],
		) );

		if ( ! $query->have_posts() ) {
			return '';
		}

		ob_start();
		?>
		<div class="sbhs-scroll-section">
			<div class="sbhs-scroll-track">
				<?php while ( $query->have_posts() ) : $query->the_post(); 
					$post_id = get_the_ID();
					$bg_color = get_post_meta( get_the_ID(), '_sbhs_bg_color', true );
					$text_color = get_post_meta( get_the_ID(), '_sbhs_text_color', true );
					$bg_image_id = (int) get_post_meta( get_the_ID(), '_sbhs_bg_image_id', true );
					$bg_image_url = $bg_image_id ? wp_get_attachment_image_url( $bg_image_id, 'full' ) : '';
					$bg_size = get_post_meta( get_the_ID(), '_sbhs_bg_size', true );
					$bg_position = get_post_meta( get_the_ID(), '_sbhs_bg_position', true );
					$bg_repeat = get_post_meta( get_the_ID(), '_sbhs_bg_repeat', true );
					$bg_attachment = get_post_meta( get_the_ID(), '_sbhs_bg_attachment', true );
					$style = "";
					if ( $bg_color ) $style .= "background-color: {$bg_color}; ";
					if ( $text_color ) $style .= "color: {$text_color}; ";
					if ( $bg_image_url ) {
						$style .= "background-image: url('" . esc_url_raw( $bg_image_url ) . "'); ";
						$style .= "background-size: " . esc_attr( $bg_size ? $bg_size : 'cover' ) . "; ";
						$style .= "background-position: " . esc_attr( $bg_position ? $bg_position : 'center center' ) . "; ";
						$style .= "background-repeat: " . esc_attr( $bg_repeat ? $bg_repeat : 'no-repeat' ) . "; ";
						$style .= "background-attachment: " . esc_attr( $bg_attachment ? $bg_attachment : 'scroll' ) . "; ";
					}
					$slide_content = $this->render_slide_content( $post_id );
					$panel_classes = 'sbhs-scroll-panel';
					if ( ! empty( $slide_content['is_elementor'] ) ) {
						$panel_classes .= ' sbhs-scroll-panel--elementor';
					}
				?>
					<div class="<?php echo esc_attr( $panel_classes ); ?>" style="<?php echo esc_attr($style); ?>">
						<?php echo $slide_content['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endwhile; wp_reset_postdata(); ?>
			</div>
		</div>
		<?php
		$options = get_option( $this->option_name );
		if ( ! empty( $options['visual_debug'] ) ) {
			echo '<div id="sbhs-debug" style="position:fixed; bottom:10px; right:10px; background:rgba(0,0,0,0.8); color:#0f0; padding:10px; font-family:monospace; font-size:12px; z-index:999999; pointer-events:none; border-radius:5px; border:1px solid #0f0; white-space:pre-wrap; max-width:300px;">DEBUG SBHS: Attesa caricamento...</div>';
		}
		return ob_get_clean();
	}
}

SBHS_Horizontal_Scroll::get_instance();
register_activation_hook( __FILE__, array( 'SBHS_Horizontal_Scroll', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SBHS_Horizontal_Scroll', 'deactivate' ) );
