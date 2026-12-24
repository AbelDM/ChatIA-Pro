<?php
/**
 * Pestaña 1: General y Apariencia (Widget flotante, burbuja "¿Tienes alguna duda?", colores y chips).
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$quick_replies_text = is_array( $settings['quick_replies'] ?? null )
	? implode( "\n", $settings['quick_replies'] )
	: '';
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ciap-card">
	<input type="hidden" name="action" value="ciap_save_general" />
	<?php wp_nonce_field( 'ciap_save_general_action', 'ciap_save_general_nonce' ); ?>

	<h2><?php esc_html_e( 'Widget Flotante y Burbuja de Llamado', 'chatiapro' ); ?></h2>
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
					<?php esc_html_e( 'Ocultar automáticamente la burbuja en pantallas móviles (< 768px) para no tapar contenido.', 'chatiapro' ); ?>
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
					placeholder="¿Tienes alguna duda?"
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

	<hr />
	<h2><?php esc_html_e( 'Identidad, Colores y Mensajes', 'chatiapro' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="ciap_assistant_name"><?php esc_html_e( 'Nombre del asistente', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="text"
					id="ciap_assistant_name"
					name="assistant_name"
					class="regular-text"
					maxlength="80"
					value="<?php echo esc_attr( (string) $settings['assistant_name'] ); ?>"
				/>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_assistant_subtitle"><?php esc_html_e( 'Subtítulo en cabecera', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="text"
					id="ciap_assistant_subtitle"
					name="assistant_subtitle"
					class="large-text"
					maxlength="120"
					value="<?php echo esc_attr( (string) $settings['assistant_subtitle'] ); ?>"
				/>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_welcome_message"><?php esc_html_e( 'Mensaje de bienvenida', 'chatiapro' ); ?></label></th>
			<td>
				<textarea id="ciap_welcome_message" name="welcome_message" rows="3" class="large-text"><?php echo esc_textarea( (string) $settings['welcome_message'] ); ?></textarea>
			</td>
		</tr>

		<tr>
			<th scope="row"><?php esc_html_e( 'Colores institucionales', 'chatiapro' ); ?></th>
			<td class="ciap-color-row">
				<label>
					<span><?php esc_html_e( 'Color primario:', 'chatiapro' ); ?></span>
					<input type="color" name="primary_color" value="<?php echo esc_attr( (string) $settings['primary_color'] ); ?>" />
				</label>
				<label>
					<span><?php esc_html_e( 'Color secundario:', 'chatiapro' ); ?></span>
					<input type="color" name="secondary_color" value="<?php echo esc_attr( (string) $settings['secondary_color'] ); ?>" />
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
				<input
					type="email"
					id="ciap_contact_email"
					name="contact_email"
					class="regular-text"
					value="<?php echo esc_attr( (string) $settings['contact_email'] ); ?>"
				/>
				<p class="description"><?php esc_html_e( 'Se mostrará cuando una consulta no figure en el repositorio documental.', 'chatiapro' ); ?></p>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_disclaimer_text"><?php esc_html_e( 'Aviso legal / Disclaimer', 'chatiapro' ); ?></label></th>
			<td>
				<textarea id="ciap_disclaimer_text" name="disclaimer_text" rows="2" class="large-text"><?php echo esc_textarea( (string) $settings['disclaimer_text'] ); ?></textarea>
			</td>
		</tr>

		<tr>
			<th scope="row"><?php esc_html_e( 'Datos al desinstalar', 'chatiapro' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="keep_data_on_uninstall" value="1" <?php checked( ! empty( $settings['keep_data_on_uninstall'] ) ); ?> />
					<?php esc_html_e( 'Conservar las tablas y la base documental si el plugin es eliminado desde WordPress.', 'chatiapro' ); ?>
				</label>
			</td>
		</tr>
	</table>

	<?php submit_button( __( 'Guardar configuración general', 'chatiapro' ) ); ?>
</form>
