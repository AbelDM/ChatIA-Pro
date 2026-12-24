<?php
/**
 * Renderizador Frontend de ChatIA Pro: widget flotante, burbuja configurable,
 * íconos personalizables, tipografía, cajas y shortcode embebible `[chatiapro]`.
 *
 * @package ChatIAPro\Frontend
 */

declare(strict_types=1);

namespace ChatIAPro\Frontend;

use ChatIAPro\Activator;
use ChatIAPro\API\RestController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Widget
 */
final class Widget {

	/**
	 * Evita registrar los assets más de una vez por carga de página.
	 *
	 * @var bool
	 */
	private bool $assets_enqueued = false;

	/**
	 * Registra los hooks de frontend y el shortcode `[chatiapro]`.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue_assets' ] );
		add_action( 'wp_footer', [ $this, 'render_floating_widget' ] );
		add_shortcode( 'chatiapro', [ $this, 'render_shortcode' ] );
	}

	/**
	 * Registra los assets y los encola automáticamente si el widget flotante está activo.
	 *
	 * @return void
	 */
	public function maybe_enqueue_assets(): void {
		if ( is_admin() ) {
			return;
		}

		$this->register_assets();

		$settings = $this->get_settings();
		if ( ! empty( $settings['widget_enabled'] ) ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Registra las hojas de estilo y el script Vanilla JS del frontend.
	 *
	 * @return void
	 */
	private function register_assets(): void {
		wp_register_style(
			'ciap-front',
			CIAP_PLUGIN_URL . 'assets/css/chatiapro-front.css',
			[],
			CIAP_VERSION
		);

		wp_register_script(
			'ciap-front',
			CIAP_PLUGIN_URL . 'assets/js/chatiapro-front.js',
			[],
			CIAP_VERSION,
			true
		);
	}

	/**
	 * Encola los assets e inyecta la configuración hacia JS.
	 *
	 * @return void
	 */
	private function enqueue_assets(): void {
		if ( $this->assets_enqueued ) {
			return;
		}

		if ( ! wp_style_is( 'ciap-front', 'registered' ) ) {
			$this->register_assets();
		}

		$settings      = $this->get_settings();
		$quick_replies = $this->normalize_quick_replies( $settings['quick_replies'] ?? [] );

		wp_enqueue_style( 'ciap-front' );
		wp_enqueue_script( 'ciap-front' );

		wp_localize_script(
			'ciap-front',
			'ciapConfig',
			[
				'restUrl'           => esc_url_raw( rest_url( RestController::REST_NAMESPACE . RestController::CHAT_ROUTE ) ),
				'assistantName'     => (string) $settings['assistant_name'],
				'assistantSubtitle' => (string) $settings['assistant_subtitle'],
				'welcomeMessage'    => (string) $settings['welcome_message'],
				'disclaimerText'    => (string) $settings['disclaimer_text'],
				'quickReplies'      => $quick_replies,
				'bubbleEnabled'     => ! empty( $settings['bubble_enabled'] ),
				'bubbleText'        => (string) $settings['bubble_text'],
				'bubbleHideMobile'  => ! empty( $settings['bubble_hide_mobile'] ),
				'i18n'              => [
					'placeholder'  => (string) ( $settings['input_placeholder'] ?: __( 'Escríbeme tu consulta aquí...', 'chatiapro' ) ),
					'send'         => __( 'Enviar', 'chatiapro' ),
					'thinking'     => (string) ( $settings['thinking_text'] ?: __( 'Un momento, estoy buscando esa info para ti...', 'chatiapro' ) ),
					'openChat'     => __( 'Abrir asistente virtual', 'chatiapro' ),
					'closeChat'    => __( 'Cerrar asistente', 'chatiapro' ),
					'resetChat'    => __( 'Reiniciar conversación', 'chatiapro' ),
					'closeBubble'  => __( 'Cerrar mensaje', 'chatiapro' ),
					'viewSource'   => (string) ( $settings['view_source_text'] ?: __( 'Ver fuente', 'chatiapro' ) ),
					'sourcesLabel' => (string) ( $settings['sources_label'] ?: __( 'Fuentes y lecturas relacionadas', 'chatiapro' ) ),
					'networkError' => __( 'No se pudo conectar con el servidor. Verifica tu conexión e inténtalo nuevamente.', 'chatiapro' ),
					'genericError' => __( 'Ocurrió un inconveniente al procesar tu consulta. Inténtalo nuevamente.', 'chatiapro' ),
					'statusPrefix' => __( 'Estado:', 'chatiapro' ),
				],
			]
		);

		$this->assets_enqueued = true;
	}

	/**
	 * Renderiza el widget flotante (botón + burbuja + ventana) en `wp_footer`.
	 *
	 * @return void
	 */
	public function render_floating_widget(): void {
		if ( is_admin() ) {
			return;
		}

		$settings = $this->get_settings();
		if ( empty( $settings['widget_enabled'] ) ) {
			return;
		}

		$this->enqueue_assets();

		$position        = 'bottom-left' === (string) $settings['position'] ? 'ciap-pos-left' : 'ciap-pos-right';
		$bubble_enabled  = ! empty( $settings['bubble_enabled'] ) && '' !== trim( (string) $settings['bubble_text'] );
		$bubble_hide_mob = ! empty( $settings['bubble_hide_mobile'] ) ? ' ciap-bubble-hide-mobile' : '';
		$inline_css_vars = $this->build_css_vars( $settings );
		?>
		<div
			id="ciap-floating-root"
			class="ciap-floating-root <?php echo esc_attr( $position ); ?>"
			style="<?php echo esc_attr( $inline_css_vars ); ?>"
			data-ciap-instance="floating"
		>
			<?php if ( $bubble_enabled ) : ?>
				<div class="ciap-bubble<?php echo esc_attr( $bubble_hide_mob ); ?>" role="status" aria-live="polite" data-ciap-bubble>
					<button
						type="button"
						class="ciap-bubble-trigger"
						data-ciap-open
						aria-label="<?php echo esc_attr( (string) $settings['bubble_text'] ); ?>"
					>
						<?php echo esc_html( (string) $settings['bubble_text'] ); ?>
					</button>
					<button
						type="button"
						class="ciap-bubble-close"
						data-ciap-bubble-close
						aria-label="<?php esc_attr_e( 'Cerrar burbuja', 'chatiapro' ); ?>"
					>&times;</button>
				</div>
			<?php endif; ?>

			<button
				type="button"
				class="ciap-launcher"
				data-ciap-toggle
				aria-expanded="false"
				aria-controls="ciap-floating-panel"
				aria-label="<?php esc_attr_e( 'Abrir asistente ChatIA Pro', 'chatiapro' ); ?>"
			>
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $this->render_icon_markup(
					(string) ( $settings['launcher_icon'] ?? 'chat' ),
					(string) ( $settings['launcher_icon_url'] ?? '' ),
					26,
					'ciap-icon-chat'
				);
				?>
				<svg class="ciap-icon-close" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<line x1="18" y1="6" x2="6" y2="18"/>
					<line x1="6" y1="6" x2="18" y2="18"/>
				</svg>
			</button>

			<section
				id="ciap-floating-panel"
				class="ciap-panel ciap-panel-floating"
				role="dialog"
				aria-modal="false"
				aria-label="<?php echo esc_attr( (string) $settings['assistant_name'] ); ?>"
				hidden
			>
				<?php $this->render_chat_inner_markup( $settings, true ); ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Renderiza el shortcode embebible `[chatiapro height="560px" title="..."]`.
	 *
	 * @param array<string, mixed>|string $atts Atributos del shortcode.
	 * @return string
	 */
	public function render_shortcode( array|string $atts = [] ): string {
		$settings = $this->get_settings();
		$atts     = shortcode_atts(
			[
				'height' => '560px',
				'title'  => (string) $settings['assistant_name'],
			],
			is_array( $atts ) ? $atts : [],
			'chatiapro'
		);

		$this->enqueue_assets();

		$height = preg_match( '/^\d+(px|vh|dvh|rem|em)$/', trim( (string) $atts['height'] ) )
			? trim( (string) $atts['height'] )
			: '560px';

		$override_settings                   = $settings;
		$override_settings['assistant_name'] = sanitize_text_field( (string) $atts['title'] );

		$style = $this->build_css_vars( $override_settings ) . sprintf( '--ciap-inline-height:%s;', $height );

		ob_start();
		?>
		<div
			class="ciap-inline-root"
			style="<?php echo esc_attr( $style ); ?>"
			data-ciap-instance="inline"
		>
			<section
				class="ciap-panel ciap-panel-inline"
				aria-label="<?php echo esc_attr( (string) $override_settings['assistant_name'] ); ?>"
			>
				<?php $this->render_chat_inner_markup( $override_settings, false ); ?>
			</section>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Imprime la estructura interna compartida de la ventana de chat (flotante o embebida).
	 *
	 * @param array<string, mixed> $settings    Configuración del asistente.
	 * @param bool                 $is_floating Verdadero si es el panel flotante.
	 * @return void
	 */
	private function render_chat_inner_markup( array $settings, bool $is_floating ): void {
		$placeholder = (string) ( $settings['input_placeholder'] ?: __( 'Escríbeme tu consulta aquí...', 'chatiapro' ) );
		?>
		<header class="ciap-header">
			<div class="ciap-header-brand">
				<span class="ciap-avatar" aria-hidden="true">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo $this->render_icon_markup(
						(string) ( $settings['avatar_icon'] ?? 'smile' ),
						(string) ( $settings['avatar_icon_url'] ?? '' ),
						20,
						'ciap-avatar-svg'
					);
					?>
				</span>
				<div class="ciap-header-text">
					<h2 class="ciap-title"><?php echo esc_html( (string) $settings['assistant_name'] ); ?></h2>
					<?php if ( ! empty( $settings['assistant_subtitle'] ) ) : ?>
						<p class="ciap-subtitle"><?php echo esc_html( (string) $settings['assistant_subtitle'] ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="ciap-header-actions">
				<button
					type="button"
					class="ciap-icon-btn"
					data-ciap-reset
					title="<?php esc_attr_e( 'Reiniciar conversación', 'chatiapro' ); ?>"
					aria-label="<?php esc_attr_e( 'Reiniciar conversación', 'chatiapro' ); ?>"
				>
					<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="23 4 23 10 17 10"/>
						<path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
					</svg>
				</button>
				<?php if ( $is_floating ) : ?>
					<button
						type="button"
						class="ciap-icon-btn ciap-close-btn"
						data-ciap-close
						title="<?php esc_attr_e( 'Cerrar asistente', 'chatiapro' ); ?>"
						aria-label="<?php esc_attr_e( 'Cerrar asistente', 'chatiapro' ); ?>"
					>
						<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<line x1="18" y1="6" x2="6" y2="18"/>
							<line x1="6" y1="6" x2="18" y2="18"/>
						</svg>
					</button>
				<?php endif; ?>
			</div>
		</header>

		<div class="ciap-messages" role="log" aria-live="polite" data-ciap-messages></div>

		<div class="ciap-quick-replies" data-ciap-quick-replies></div>

		<form class="ciap-form" data-ciap-form novalidate>
			<div class="ciap-hp-field" aria-hidden="true">
				<label>
					<span>Website</span>
					<input type="text" name="website" tabindex="-1" autocomplete="off" value="" />
				</label>
			</div>
			<div class="ciap-input-row">
				<textarea
					class="ciap-input"
					name="question"
					rows="1"
					maxlength="500"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					aria-label="<?php echo esc_attr( $placeholder ); ?>"
					required
					data-ciap-input
				></textarea>
				<button
					type="submit"
					class="ciap-send-btn"
					aria-label="<?php esc_attr_e( 'Enviar consulta', 'chatiapro' ); ?>"
					data-ciap-send
				>
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<line x1="22" y1="2" x2="11" y2="13"/>
						<polygon points="22 2 15 22 11 13 2 9 22 2"/>
					</svg>
				</button>
			</div>
			<?php if ( ! empty( $settings['disclaimer_text'] ) ) : ?>
				<p class="ciap-disclaimer"><?php echo esc_html( (string) $settings['disclaimer_text'] ); ?></p>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Genera las variables CSS dinámicas para tipografía, colores y cajas.
	 *
	 * @param array<string, mixed> $settings Configuración combinada.
	 * @return string
	 */
	private function build_css_vars( array $settings ): string {
		$font_stacks = [
			'system'    => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif',
			'inherit'   => 'inherit',
			'inter'     => '"Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			'poppins'   => '"Poppins", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			'nunito'    => '"Nunito", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			'roboto'    => '"Roboto", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			'open_sans' => '"Open Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			'georgia'   => 'Georgia, "Times New Roman", serif',
		];

		$shadows = [
			'soft'   => '0 6px 18px rgba(15, 35, 30, 0.10)',
			'medium' => '0 12px 32px rgba(15, 35, 30, 0.18)',
			'strong' => '0 18px 44px rgba(15, 35, 30, 0.28)',
			'none'   => 'none',
		];

		$font_key   = (string) ( $settings['font_family'] ?? 'system' );
		$shadow_key = (string) ( $settings['box_shadow_style'] ?? 'medium' );
		$font_size  = max( 12, min( 20, (int) ( $settings['font_size'] ?? 14 ) ) );
		$weight     = in_array( (string) ( $settings['font_weight'] ?? '400' ), [ '400', '500', '600', '700' ], true )
			? (string) $settings['font_weight']
			: '400';

		$vars = [
			'--ciap-primary'       => $this->sanitize_hex( (string) ( $settings['primary_color'] ?? '' ), '#0F5C4D' ),
			'--ciap-secondary'     => $this->sanitize_hex( (string) ( $settings['secondary_color'] ?? '' ), '#1B7A68' ),
			'--ciap-bg'            => $this->sanitize_hex( (string) ( $settings['panel_bg_color'] ?? '' ), '#FFFFFF' ),
			'--ciap-surface'       => $this->sanitize_hex( (string) ( $settings['messages_bg_color'] ?? '' ), '#F4F7F6' ),
			'--ciap-border'        => $this->sanitize_hex( (string) ( $settings['border_color'] ?? '' ), '#DCE5E2' ),
			'--ciap-text'          => $this->sanitize_hex( (string) ( $settings['text_color'] ?? '' ), '#1B2A27' ),
			'--ciap-muted'         => $this->sanitize_hex( (string) ( $settings['muted_text_color'] ?? '' ), '#5A6E69' ),
			'--ciap-user-bg'       => $this->sanitize_hex( (string) ( $settings['user_bubble_bg'] ?? '' ), '#0F5C4D' ),
			'--ciap-user-text'     => $this->sanitize_hex( (string) ( $settings['user_bubble_text'] ?? '' ), '#FFFFFF' ),
			'--ciap-bot-bg'        => $this->sanitize_hex( (string) ( $settings['bot_bubble_bg'] ?? '' ), '#FFFFFF' ),
			'--ciap-bot-text'      => $this->sanitize_hex( (string) ( $settings['bot_bubble_text'] ?? '' ), '#1B2A27' ),
			'--ciap-font-family'   => $font_stacks[ $font_key ] ?? $font_stacks['system'],
			'--ciap-font-size'     => $font_size . 'px',
			'--ciap-font-weight'   => $weight,
			'--ciap-radius'        => max( 0, min( 28, (int) ( $settings['panel_radius'] ?? 16 ) ) ) . 'px',
			'--ciap-bubble-radius' => max( 4, min( 24, (int) ( $settings['bubble_radius'] ?? 14 ) ) ) . 'px',
			'--ciap-panel-width'   => max( 320, min( 480, (int) ( $settings['panel_width'] ?? 380 ) ) ) . 'px',
			'--ciap-launcher-size' => max( 48, min( 72, (int) ( $settings['launcher_size'] ?? 56 ) ) ) . 'px',
			'--ciap-shadow'        => $shadows[ $shadow_key ] ?? $shadows['medium'],
		];

		$out = '';
		foreach ( $vars as $prop => $val ) {
			$out .= $prop . ':' . $val . ';';
		}

		return $out;
	}

	/**
	 * Devuelve el SVG o imagen personalizada del ícono elegido.
	 *
	 * @param string $preset      Nombre del preset o `custom_url`.
	 * @param string $custom_url  URL opcional para ícono personalizado.
	 * @param int    $size        Tamaño en píxeles.
	 * @param string $extra_class Clase CSS del elemento.
	 * @return string
	 */
	private function render_icon_markup( string $preset, string $custom_url, int $size, string $extra_class ): string {
		if ( 'custom_url' === $preset && '' !== trim( $custom_url ) ) {
			$safe_url = esc_url( $custom_url );
			if ( '' !== $safe_url ) {
				return sprintf(
					'<img src="%s" alt="" width="%d" height="%d" class="%s ciap-custom-icon" loading="lazy" decoding="async" aria-hidden="true" />',
					$safe_url,
					$size,
					$size,
					esc_attr( $extra_class )
				);
			}
		}

		$paths = [
			'chat'    => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
			'smile'   => '<circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/>',
			'heart'   => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
			'sparkle' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 16l.9 2.1L22 19l-2.1.9L19 22l-.9-2.1L16 19l2.1-.9L19 16z"/>',
			'book'    => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
			'headset' => '<path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>',
		];

		$inner = $paths[ $preset ] ?? $paths['chat'];

		return sprintf(
			'<svg class="%s" viewBox="0 0 24 24" width="%d" height="%d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>',
			esc_attr( $extra_class ),
			$size,
			$size,
			$inner
		);
	}

	/**
	 * Normaliza la lista de preguntas rápidas desde array o texto multilínea.
	 *
	 * @param mixed $raw Valor guardado en opciones.
	 * @return array<int, string>
	 */
	private function normalize_quick_replies( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/\r\n|\r|\n/', $raw ) ?: [];
		}

		if ( ! is_array( $raw ) ) {
			return [];
		}

		$clean = [];
		foreach ( $raw as $item ) {
			$text = trim( sanitize_text_field( (string) $item ) );
			if ( '' !== $text ) {
				$clean[] = $text;
			}
		}

		return array_slice( $clean, 0, 6 );
	}

	/**
	 * Valida un color hexadecimal para variables CSS seguras.
	 *
	 * @param string $color    Color ingresado.
	 * @param string $fallback Color por defecto.
	 * @return string
	 */
	private function sanitize_hex( string $color, string $fallback ): string {
		$hex = sanitize_hex_color( $color );
		return is_string( $hex ) && '' !== $hex ? $hex : $fallback;
	}

	/**
	 * Devuelve la configuración combinada con valores por defecto.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$defaults = Activator::get_default_options();
		$stored   = get_option( 'ciap_settings', [] );

		return is_array( $stored ) ? array_merge( $defaults, $stored ) : $defaults;
	}
}
