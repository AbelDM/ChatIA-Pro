<?php
/**
 * Renderizador Frontend de ChatIA Pro: widget flotante, burbuja "¿Tienes alguna duda?"
 * y shortcode embebible `[chatiapro]`.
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
	 * Encola los assets e inyecta la configuración segura hacia JS.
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
				'nonce'             => wp_create_nonce( 'ciap_chat_nonce' ),
				'assistantName'     => (string) $settings['assistant_name'],
				'assistantSubtitle' => (string) $settings['assistant_subtitle'],
				'welcomeMessage'    => (string) $settings['welcome_message'],
				'disclaimerText'    => (string) $settings['disclaimer_text'],
				'quickReplies'      => $quick_replies,
				'bubbleEnabled'     => ! empty( $settings['bubble_enabled'] ),
				'bubbleText'        => (string) $settings['bubble_text'],
				'bubbleHideMobile'  => ! empty( $settings['bubble_hide_mobile'] ),
				'i18n'              => [
					'placeholder'    => __( 'Escribe tu consulta sobre INFANT o derechos...', 'chatiapro' ),
					'send'           => __( 'Enviar', 'chatiapro' ),
					'thinking'       => __( 'Consultando repositorio documental...', 'chatiapro' ),
					'openChat'       => __( 'Abrir asistente virtual', 'chatiapro' ),
					'closeChat'      => __( 'Cerrar asistente', 'chatiapro' ),
					'resetChat'      => __( 'Reiniciar conversación', 'chatiapro' ),
					'closeBubble'    => __( 'Cerrar mensaje', 'chatiapro' ),
					'viewSource'     => __( 'Ver documento', 'chatiapro' ),
					'sourcesLabel'   => __( 'Fuentes consultadas', 'chatiapro' ),
					'networkError'   => __( 'No se pudo conectar con el servidor. Verifica tu conexión e inténtalo nuevamente.', 'chatiapro' ),
					'genericError'   => __( 'Ocurrió un inconveniente al procesar tu consulta. Inténtalo nuevamente.', 'chatiapro' ),
					'statusPrefix'   => __( 'Estado:', 'chatiapro' ),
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

		$position         = 'bottom-left' === (string) $settings['position'] ? 'ciap-pos-left' : 'ciap-pos-right';
		$primary_color    = $this->sanitize_hex( (string) $settings['primary_color'], '#0F5C4D' );
		$secondary_color  = $this->sanitize_hex( (string) $settings['secondary_color'], '#1B7A68' );
		$bubble_enabled   = ! empty( $settings['bubble_enabled'] ) && '' !== trim( (string) $settings['bubble_text'] );
		$bubble_hide_mob  = ! empty( $settings['bubble_hide_mobile'] ) ? ' ciap-bubble-hide-mobile' : '';
		$inline_css_vars  = sprintf( '--ciap-primary:%s;--ciap-secondary:%s;', $primary_color, $secondary_color );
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
				<svg class="ciap-icon-chat" viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
				</svg>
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

		$primary_color   = $this->sanitize_hex( (string) $settings['primary_color'], '#0F5C4D' );
		$secondary_color = $this->sanitize_hex( (string) $settings['secondary_color'], '#1B7A68' );
		$height          = preg_match( '/^\d+(px|vh|dvh|rem|em)$/', trim( (string) $atts['height'] ) )
			? trim( (string) $atts['height'] )
			: '560px';

		$override_settings                   = $settings;
		$override_settings['assistant_name'] = sanitize_text_field( (string) $atts['title'] );

		$style = sprintf(
			'--ciap-primary:%s;--ciap-secondary:%s;--ciap-inline-height:%s;',
			$primary_color,
			$secondary_color,
			$height
		);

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
		?>
		<header class="ciap-header">
			<div class="ciap-header-brand">
				<span class="ciap-avatar" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M12 2a7 7 0 0 1 7 7v4a7 7 0 0 1-14 0V9a7 7 0 0 1 7-7z"/>
						<circle cx="9.5" cy="11" r="1"/>
						<circle cx="14.5" cy="11" r="1"/>
						<path d="M9.5 15a3.5 3.5 0 0 0 5 0"/>
					</svg>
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
					placeholder="<?php esc_attr_e( 'Escribe tu consulta aquí...', 'chatiapro' ); ?>"
					aria-label="<?php esc_attr_e( 'Escribe tu consulta', 'chatiapro' ); ?>"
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
