<?php
/**
 * Pestaña 2: Motor IA, APIs con capa gratuita (Gemini/Groq/Custom), cifrado y prueba de conexión.
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use ChatIAPro\Engine\AiClient;
use ChatIAPro\Security\Crypto;

$decrypted_key = Crypto::decrypt( (string) ( $settings['api_key_encrypted'] ?? '' ) );
$masked_key    = Crypto::mask( $decrypted_key );
$has_key       = '' !== $decrypted_key;
$models_map    = AiClient::get_recommended_models();
$curr_provider = (string) ( $settings['ai_provider'] ?? 'gemini' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ciap-card" id="ciap-ai-form">
	<input type="hidden" name="action" value="ciap_save_ai" />
	<?php wp_nonce_field( 'ciap_save_ai_action', 'ciap_save_ai_nonce' ); ?>

	<h2><?php esc_html_e( 'Modo de Respuesta y Proveedor de IA', 'chatiapro' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="ciap_engine_mode"><?php esc_html_e( 'Modo del motor', 'chatiapro' ); ?></label></th>
			<td>
				<select id="ciap_engine_mode" name="engine_mode">
					<option value="local" <?php selected( (string) $settings['engine_mode'], 'local' ); ?>>
						<?php esc_html_e( 'Solo Local RAG (Sin APIs externas / Offline-First)', 'chatiapro' ); ?>
					</option>
					<option value="ai_rag" <?php selected( (string) $settings['engine_mode'], 'ai_rag' ); ?>>
						<?php esc_html_e( 'Híbrido IA + RAG (Capa gratuita con respaldo local automático)', 'chatiapro' ); ?>
					</option>
				</select>
				<p class="description">
					<?php esc_html_e( 'En modo Híbrido, el plugin recupera los fragmentos más relevantes de tu base local y los envía a la IA con reglas estrictas para evitar alucinaciones. Si la API externa falla, responde automáticamente el motor local.', 'chatiapro' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_ai_provider"><?php esc_html_e( 'Proveedor de IA', 'chatiapro' ); ?></label></th>
			<td>
				<select id="ciap_ai_provider" name="ai_provider">
					<option value="gemini" <?php selected( $curr_provider, 'gemini' ); ?>>Google Gemini API (Google AI Studio — Capa gratuita)</option>
					<option value="groq" <?php selected( $curr_provider, 'groq' ); ?>>Groq API (Llama 3.1 / 3.3 / Qwen — Capa gratuita)</option>
					<option value="custom" <?php selected( $curr_provider, 'custom' ); ?>>OpenAI-compatible Endpoint (Personalizado / Local)</option>
				</select>
			</td>
		</tr>

		<tr id="ciap-custom-endpoint-row" <?php echo 'custom' !== $curr_provider ? 'style="display:none;"' : ''; ?>>
			<th scope="row"><label for="ciap_custom_endpoint"><?php esc_html_e( 'URL del Endpoint Custom', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="url"
					id="ciap_custom_endpoint"
					name="custom_endpoint"
					class="large-text"
					value="<?php echo esc_attr( (string) $settings['custom_endpoint'] ); ?>"
					placeholder="https://api.tu-proveedor.com/v1/chat/completions"
				/>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_api_key"><?php esc_html_e( 'API Key (almacenada cifrada)', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="password"
					id="ciap_api_key"
					name="api_key"
					class="regular-text"
					autocomplete="new-password"
					placeholder="<?php echo $has_key ? esc_attr( $masked_key ) : esc_attr__( 'Pega aquí tu API Key...', 'chatiapro' ); ?>"
				/>
				<?php if ( $has_key ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: Masked API key. */
							esc_html__( 'Clave guardada y cifrada actualmente: %s. Deja el campo vacío para conservarla.', 'chatiapro' ),
							'<code>' . esc_html( $masked_key ) . '</code>'
						);
						?>
					</p>
					<label style="display:inline-block;margin-top:6px;">
						<input type="checkbox" name="clear_api_key" value="1" />
						<?php esc_html_e( 'Eliminar la API Key guardada', 'chatiapro' ); ?>
					</label>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Se cifra con sodium_crypto_secretbox (o OpenSSL AES-256) antes de guardarse en la base de datos.', 'chatiapro' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_ai_model"><?php esc_html_e( 'Modelo de IA / Modelo personalizado', 'chatiapro' ); ?></label></th>
			<td>
				<div class="ciap-inline-fields">
					<select id="ciap_model_preset" class="regular-text" aria-label="<?php esc_attr_e( 'Modelos recomendados', 'chatiapro' ); ?>">
						<option value=""><?php esc_html_e( '— Seleccionar modelo recomendado —', 'chatiapro' ); ?></option>
						<?php foreach ( ( $models_map[ $curr_provider ] ?? [] ) as $m_id => $m_label ) : ?>
							<option value="<?php echo esc_attr( $m_id ); ?>" <?php selected( (string) $settings['ai_model'], $m_id ); ?>>
								<?php echo esc_html( $m_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<input
						type="text"
						id="ciap_ai_model"
						name="ai_model"
						list="ciap_model_datalist"
						class="regular-text"
						value="<?php echo esc_attr( (string) $settings['ai_model'] ); ?>"
						placeholder="gemini-3.5-flash-lite"
					/>
					<datalist id="ciap_model_datalist">
						<?php foreach ( ( $models_map[ $curr_provider ] ?? [] ) as $m_id => $m_label ) : ?>
							<option value="<?php echo esc_attr( $m_id ); ?>"><?php echo esc_html( $m_label ); ?></option>
						<?php endforeach; ?>
					</datalist>
				</div>
				<p class="description">
					<?php esc_html_e( 'Elige un modelo recomendado o escribe directamente cualquier ID de modelo personalizado (ej.: gemini-3.5-flash-lite, gemini-3.8-flash) sin editar código.', 'chatiapro' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row"><?php esc_html_e( 'Prueba de conectividad', 'chatiapro' ); ?></th>
			<td>
				<button type="button" id="ciap-test-connection-btn" class="button button-secondary">
					<?php esc_html_e( 'Probar conexión', 'chatiapro' ); ?>
				</button>
				<div id="ciap-test-connection-result" class="ciap-status-box" hidden></div>
			</td>
		</tr>
	</table>

	<hr />
	<h2><?php esc_html_e( 'Parámetros RAG, System Prompt y Seguridad', 'chatiapro' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="ciap_temperature"><?php esc_html_e( 'Temperatura (creatividad)', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="number"
					id="ciap_temperature"
					name="temperature"
					step="0.05"
					min="0"
					max="1"
					class="small-text"
					value="<?php echo esc_attr( (string) $settings['temperature'] ); ?>"
				/>
				<span class="description"><?php esc_html_e( 'Recomendado: 0.1 a 0.3 para máxima precisión documental y jurídica.', 'chatiapro' ); ?></span>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_max_tokens"><?php esc_html_e( 'Máximo de tokens de respuesta', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="number"
					id="ciap_max_tokens"
					name="max_tokens"
					min="100"
					max="4096"
					class="small-text"
					value="<?php echo esc_attr( (string) $settings['max_tokens'] ); ?>"
				/>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_rag_top_k"><?php esc_html_e( 'Fragmentos RAG por consulta', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="number"
					id="ciap_rag_top_k"
					name="rag_top_k"
					min="1"
					max="6"
					class="small-text"
					value="<?php echo esc_attr( (string) $settings['rag_top_k'] ); ?>"
				/>
				<span class="description"><?php esc_html_e( 'Cantidad de documentos locales inyectados como contexto a la IA (3 a 5 recomendado).', 'chatiapro' ); ?></span>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_system_prompt"><?php esc_html_e( 'System Prompt (Reglas estrictas)', 'chatiapro' ); ?></label></th>
			<td>
				<textarea id="ciap_system_prompt" name="system_prompt" rows="8" class="large-text code"><?php echo esc_textarea( (string) $settings['system_prompt'] ); ?></textarea>
			</td>
		</tr>

		<tr>
			<th scope="row"><?php esc_html_e( 'Rate Limiting (Anti-abuso)', 'chatiapro' ); ?></th>
			<td class="ciap-inline-fields">
				<label>
					<?php esc_html_e( 'Máx. por minuto:', 'chatiapro' ); ?>
					<input type="number" name="rate_limit_per_min" min="1" max="120" class="small-text" value="<?php echo esc_attr( (string) $settings['rate_limit_per_min'] ); ?>" />
				</label>
				<label>
					<?php esc_html_e( 'Máx. por hora:', 'chatiapro' ); ?>
					<input type="number" name="rate_limit_per_hour" min="5" max="1000" class="small-text" value="<?php echo esc_attr( (string) $settings['rate_limit_per_hour'] ); ?>" />
				</label>
			</td>
		</tr>
	</table>

	<?php submit_button( __( 'Guardar configuración del motor IA', 'chatiapro' ) ); ?>
</form>
