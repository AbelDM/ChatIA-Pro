<?php
/**
 * Pestaña 1: General y Apariencia (Textos, Íconos, Tipografía, Cajas y Burbuja flotante).
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use ChatIAPro\Activator;

$quick_replies_text = is_array( $settings['quick_replies'] ?? null )
	? implode( "\n", $settings['quick_replies'] )
	: '';
$font_families      = Activator::get_font_families();
$icon_presets       = Activator::get_icon_presets();
$shadow_presets     = Activator::get_shadow_presets();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="ciap_save_general" />
	<?php wp_nonce_field( 'ciap_save_general_action', 'ciap_save_general_nonce' ); ?>

	<!-- 1. Widget flotante y burbuja -->
	<div class="ciap-card">
		<h2><?php esc_html_e( '1. Widget Flotante y Burbuja de Llamado', 'chatiapro' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Activar widget flotante', 'chatiapro' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="widget_enabled" value="1" <?php checked( ! empty( $settings['widget_enabled'] ) ); ?> />
						<?php esc_html_e( 'Mostrar el botón flotante del asistente en todo el sitio público.', 'chatiapro' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'También puedes insertar el chat en cualquier página usando el shortcode [chatiapro] o [chatiapro height="600px"].', 'chatiapro' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Burbuja flotante junto al botón', 'chatiapro' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="bubble_enabled" value="1" <?php checked( ! empty( $settings['bubble_enabled'] ) ); ?> />
						<?php esc_html_e( 'Mostrar etiqueta flotante junto al botón (con botón × para cerrarla).', 'chatiapro' ); ?>
					</label>
					<br />
					<label style="display:inline-block;margin-top:8px;">
						<input type="checkbox" name="bubble_hide_mobile" value="1" <?php checked( ! empty( $settings['bubble_hide_mobile'] ) ); ?> />
						<?php esc_html_e( 'Ocultar automáticamente la burbuja en pantallas móviles (< 768px).', 'chatiapro' ); ?>
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_bubble_text"><?php esc_html_e( 'Texto de la burbuja flotante', 'chatiapro' ); ?></label></th>
				<td>
					<input
						type="text"
						id="ciap_bubble_text"
						name="bubble_text"
						class="regular-text"
						maxlength="80"
						value="<?php echo esc_attr( (string) $settings['bubble_text'] ); ?>"
					/>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_position"><?php esc_html_e( 'Posición en pantalla', 'chatiapro' ); ?></label></th>
				<td>
					<select id="ciap_position" name="position">
						<option value="bottom-right" <?php selected( (string) $settings['position'], 'bottom-right' ); ?>>
							<?php esc_html_e( 'Esquina inferior derecha', 'chatiapro' ); ?>
						</option>
						<option value="bottom-left" <?php selected( (string) $settings['position'], 'bottom-left' ); ?>>
							<?php esc_html_e( 'Esquina inferior izquierda', 'chatiapro' ); ?>
						</option>
					</select>
				</td>
			</tr>
		</table>
	</div>

	<!-- 2. Textos y mensajes configurables -->
	<div class="ciap-card">
		<h2><?php esc_html_e( '2. Textos y Mensajes del Asistente', 'chatiapro' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ciap_assistant_name"><?php esc_html_e( 'Nombre del asistente', 'chatiapro' ); ?></label></th>
				<td>
					<input type="text" id="ciap_assistant_name" name="assistant_name" class="regular-text" maxlength="80" value="<?php echo esc_attr( (string) $settings['assistant_name'] ); ?>" />
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_assistant_subtitle"><?php esc_html_e( 'Subtítulo en cabecera', 'chatiapro' ); ?></label></th>
				<td>
					<input type="text" id="ciap_assistant_subtitle" name="assistant_subtitle" class="large-text" maxlength="120" value="<?php echo esc_attr( (string) $settings['assistant_subtitle'] ); ?>" />
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_welcome_message"><?php esc_html_e( 'Mensaje de bienvenida', 'chatiapro' ); ?></label></th>
				<td>
					<textarea id="ciap_welcome_message" name="welcome_message" rows="3" class="large-text"><?php echo esc_textarea( (string) $settings['welcome_message'] ); ?></textarea>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_input_placeholder"><?php esc_html_e( 'Placeholder de la caja de texto', 'chatiapro' ); ?></label></th>
				<td>
					<input type="text" id="ciap_input_placeholder" name="input_placeholder" class="regular-text" maxlength="120" value="<?php echo esc_attr( (string) $settings['input_placeholder'] ); ?>" />
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_thinking_text"><?php esc_html_e( 'Texto mientras responde', 'chatiapro' ); ?></label></th>
				<td>
					<input type="text" id="ciap_thinking_text" name="thinking_text" class="regular-text" maxlength="120" value="<?php echo esc_attr( (string) $settings['thinking_text'] ); ?>" />
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Textos de tarjetas de fuentes', 'chatiapro' ); ?></th>
				<td class="ciap-inline-fields">
					<label>
						<?php esc_html_e( 'Título de fuentes:', 'chatiapro' ); ?>
						<input type="text" name="sources_label" class="regular-text" maxlength="80" value="<?php echo esc_attr( (string) $settings['sources_label'] ); ?>" />
					</label>
					<label>
						<?php esc_html_e( 'Texto del enlace:', 'chatiapro' ); ?>
						<input type="text" name="view_source_text" class="regular-text" maxlength="50" value="<?php echo esc_attr( (string) $settings['view_source_text'] ); ?>" />
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_quick_replies"><?php esc_html_e( 'Chips de preguntas rápidas', 'chatiapro' ); ?></label></th>
				<td>
					<textarea id="ciap_quick_replies" name="quick_replies" rows="4" class="large-text"><?php echo esc_textarea( $quick_replies_text ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Una pregunta sugerida por línea (máximo 6 chips).', 'chatiapro' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_contact_email"><?php esc_html_e( 'Correo oficial de derivación', 'chatiapro' ); ?></label></th>
				<td>
					<input type="email" id="ciap_contact_email" name="contact_email" class="regular-text" value="<?php echo esc_attr( (string) $settings['contact_email'] ); ?>" />
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_disclaimer_text"><?php esc_html_e( 'Aviso / Pie informativo', 'chatiapro' ); ?></label></th>
				<td>
					<textarea id="ciap_disclaimer_text" name="disclaimer_text" rows="2" class="large-text"><?php echo esc_textarea( (string) $settings['disclaimer_text'] ); ?></textarea>
				</td>
			</tr>
		</table>
	</div>

	<!-- 3. Íconos configurables -->
	<div class="ciap-card">
		<h2><?php esc_html_e( '3. Íconos del Botón Flotante y Avatar', 'chatiapro' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ciap_launcher_icon"><?php esc_html_e( 'Ícono del botón flotante', 'chatiapro' ); ?></label></th>
				<td class="ciap-inline-fields">
					<select id="ciap_launcher_icon" name="launcher_icon">
						<?php foreach ( $icon_presets as $icon_key => $icon_label ) : ?>
							<option value="<?php echo esc_attr( $icon_key ); ?>" <?php selected( (string) $settings['launcher_icon'], $icon_key ); ?>>
								<?php echo esc_html( $icon_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<input
						type="url"
						name="launcher_icon_url"
						class="regular-text"
						value="<?php echo esc_attr( (string) $settings['launcher_icon_url'] ); ?>"
						placeholder="https://tusitio.org/icono-boton.svg"
					/>
					<p class="description" style="width:100%;margin-top:4px;">
						<?php esc_html_e( 'Si eliges "Imagen o SVG personalizado (URL)", pega la URL de tu ícono o logo desde la Biblioteca de Medios.', 'chatiapro' ); ?>
					</p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_avatar_icon"><?php esc_html_e( 'Ícono / Avatar en cabecera', 'chatiapro' ); ?></label></th>
				<td class="ciap-inline-fields">
					<select id="ciap_avatar_icon" name="avatar_icon">
						<?php foreach ( $icon_presets as $icon_key => $icon_label ) : ?>
							<option value="<?php echo esc_attr( $icon_key ); ?>" <?php selected( (string) $settings['avatar_icon'], $icon_key ); ?>>
								<?php echo esc_html( $icon_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<input
						type="url"
						name="avatar_icon_url"
						class="regular-text"
						value="<?php echo esc_attr( (string) $settings['avatar_icon_url'] ); ?>"
						placeholder="https://tusitio.org/avatar-infant.png"
					/>
				</td>
			</tr>
		</table>
	</div>

	<!-- 4. Tipografía (Fuente, Color, Tamaño, Grosor) -->
	<div class="ciap-card">
		<h2><?php esc_html_e( '4. Tipografía (Fuente, Tamaño, Grosor y Colores de Texto)', 'chatiapro' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="ciap_font_family"><?php esc_html_e( 'Familia tipográfica', 'chatiapro' ); ?></label></th>
				<td>
					<select id="ciap_font_family" name="font_family">
						<?php foreach ( $font_families as $f_key => $f_label ) : ?>
							<option value="<?php echo esc_attr( $f_key ); ?>" <?php selected( (string) $settings['font_family'], $f_key ); ?>>
								<?php echo esc_html( $f_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Tamaño y grosor de fuente', 'chatiapro' ); ?></th>
				<td class="ciap-inline-fields">
					<label>
						<?php esc_html_e( 'Tamaño base (px):', 'chatiapro' ); ?>
						<input type="number" name="font_size" min="12" max="20" class="small-text" value="<?php echo esc_attr( (string) $settings['font_size'] ); ?>" />
					</label>
					<label>
						<?php esc_html_e( 'Grosor:', 'chatiapro' ); ?>
						<select name="font_weight">
							<option value="400" <?php selected( (string) $settings['font_weight'], '400' ); ?>>400 — Normal</option>
							<option value="500" <?php selected( (string) $settings['font_weight'], '500' ); ?>>500 — Medio</option>
							<option value="600" <?php selected( (string) $settings['font_weight'], '600' ); ?>>600 — Semi-negrita</option>
							<option value="700" <?php selected( (string) $settings['font_weight'], '700' ); ?>>700 — Negrita</option>
						</select>
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Colores de texto', 'chatiapro' ); ?></th>
				<td class="ciap-color-row">
					<label>
						<span><?php esc_html_e( 'Texto principal:', 'chatiapro' ); ?></span>
						<input type="color" name="text_color" value="<?php echo esc_attr( (string) $settings['text_color'] ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Texto secundario:', 'chatiapro' ); ?></span>
						<input type="color" name="muted_text_color" value="<?php echo esc_attr( (string) $settings['muted_text_color'] ); ?>" />
					</label>
				</td>
			</tr>
		</table>
	</div>

	<!-- 5. Cajas, colores y dimensiones -->
	<div class="ciap-card">
		<h2><?php esc_html_e( '5. Colores, Cajas, Bordes y Dimensiones', 'chatiapro' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Colores principales (Cabecera y Botón)', 'chatiapro' ); ?></th>
				<td class="ciap-color-row">
					<label>
						<span><?php esc_html_e( 'Primario:', 'chatiapro' ); ?></span>
						<input type="color" name="primary_color" value="<?php echo esc_attr( (string) $settings['primary_color'] ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Secundario:', 'chatiapro' ); ?></span>
						<input type="color" name="secondary_color" value="<?php echo esc_attr( (string) $settings['secondary_color'] ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Bordes:', 'chatiapro' ); ?></span>
						<input type="color" name="border_color" value="<?php echo esc_attr( (string) $settings['border_color'] ); ?>" />
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Fondos de la ventana', 'chatiapro' ); ?></th>
				<td class="ciap-color-row">
					<label>
						<span><?php esc_html_e( 'Caja del panel:', 'chatiapro' ); ?></span>
						<input type="color" name="panel_bg_color" value="<?php echo esc_attr( (string) $settings['panel_bg_color'] ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Área de mensajes:', 'chatiapro' ); ?></span>
						<input type="color" name="messages_bg_color" value="<?php echo esc_attr( (string) $settings['messages_bg_color'] ); ?>" />
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Cajas / burbujas de mensajes', 'chatiapro' ); ?></th>
				<td class="ciap-color-row">
					<label>
						<span><?php esc_html_e( 'Fondo usuario:', 'chatiapro' ); ?></span>
						<input type="color" name="user_bubble_bg" value="<?php echo esc_attr( (string) $settings['user_bubble_bg'] ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Texto usuario:', 'chatiapro' ); ?></span>
						<input type="color" name="user_bubble_text" value="<?php echo esc_attr( (string) $settings['user_bubble_text'] ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Fondo asistente:', 'chatiapro' ); ?></span>
						<input type="color" name="bot_bubble_bg" value="<?php echo esc_attr( (string) $settings['bot_bubble_bg'] ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Texto asistente:', 'chatiapro' ); ?></span>
						<input type="color" name="bot_bubble_text" value="<?php echo esc_attr( (string) $settings['bot_bubble_text'] ); ?>" />
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Redondeo y tamaño de cajas', 'chatiapro' ); ?></th>
				<td class="ciap-inline-fields">
					<label>
						<?php esc_html_e( 'Radio ventana (px):', 'chatiapro' ); ?>
						<input type="number" name="panel_radius" min="0" max="28" class="small-text" value="<?php echo esc_attr( (string) $settings['panel_radius'] ); ?>" />
					</label>
					<label>
						<?php esc_html_e( 'Radio mensajes (px):', 'chatiapro' ); ?>
						<input type="number" name="bubble_radius" min="4" max="24" class="small-text" value="<?php echo esc_attr( (string) $settings['bubble_radius'] ); ?>" />
					</label>
					<label>
						<?php esc_html_e( 'Ancho ventana (px):', 'chatiapro' ); ?>
						<input type="number" name="panel_width" min="320" max="480" class="small-text" value="<?php echo esc_attr( (string) $settings['panel_width'] ); ?>" />
					</label>
					<label>
						<?php esc_html_e( 'Tamaño botón (px):', 'chatiapro' ); ?>
						<input type="number" name="launcher_size" min="48" max="72" class="small-text" value="<?php echo esc_attr( (string) $settings['launcher_size'] ); ?>" />
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="ciap_box_shadow"><?php esc_html_e( 'Sombra de cajas', 'chatiapro' ); ?></label></th>
				<td>
					<select id="ciap_box_shadow" name="box_shadow_style">
						<?php foreach ( $shadow_presets as $s_key => $s_label ) : ?>
							<option value="<?php echo esc_attr( $s_key ); ?>" <?php selected( (string) $settings['box_shadow_style'], $s_key ); ?>>
								<?php echo esc_html( $s_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Datos al desinstalar', 'chatiapro' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="keep_data_on_uninstall" value="1" <?php checked( ! empty( $settings['keep_data_on_uninstall'] ) ); ?> />
						<?php esc_html_e( 'Conservar las tablas y la base de conocimiento si el plugin es eliminado desde WordPress.', 'chatiapro' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Guardar toda la apariencia y textos', 'chatiapro' ) ); ?>
	</div>
</form>
