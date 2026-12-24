/**
 * ChatIA Pro — Admin Panel Vanilla JS (Test Connection + Batch Reindexer + Confirmations)
 */
(function () {
	'use strict';

	const cfg = window.ciapAdmin || {};
	const i18n = cfg.i18n || {};

	/**
	 * Pestaña 2: Cambio dinámico de proveedor IA, modelos recomendados y prueba de conexión AJAX.
	 */
	function initAiTab() {
		const providerSel = document.getElementById('ciap_ai_provider');
		const customRow = document.getElementById('ciap-custom-endpoint-row');
		const presetSel = document.getElementById('ciap_model_preset');
		const modelInput = document.getElementById('ciap_ai_model');
		const modelDatalist = document.getElementById('ciap_model_datalist');
		const testBtn = document.getElementById('ciap-test-connection-btn');
		const resultBox = document.getElementById('ciap-test-connection-result');

		if (providerSel) {
			providerSel.addEventListener('change', function () {
				const prov = providerSel.value;
				if (customRow) {
					customRow.style.display = prov === 'custom' ? '' : 'none';
				}
				if (cfg.recommendedModels && cfg.recommendedModels[prov]) {
					const models = cfg.recommendedModels[prov];
					const keys = Object.keys(models);

					if (presetSel) {
						presetSel.innerHTML = '<option value="">— Seleccionar modelo recomendado —</option>';
						keys.forEach(function (id) {
							const opt = document.createElement('option');
							opt.value = id;
							opt.textContent = models[id];
							presetSel.appendChild(opt);
						});
					}

					if (modelDatalist) {
						modelDatalist.innerHTML = '';
						keys.forEach(function (id) {
							const opt = document.createElement('option');
							opt.value = id;
							opt.textContent = models[id];
							modelDatalist.appendChild(opt);
						});
					}

					if (modelInput && keys.length > 0) {
						modelInput.value = keys[0];
						modelInput.placeholder = keys[0];
						if (presetSel) presetSel.value = keys[0];
					}
				}
			});
		}

		if (presetSel && modelInput) {
			presetSel.addEventListener('change', function () {
				if (presetSel.value) {
					modelInput.value = presetSel.value;
				}
			});
			modelInput.addEventListener('input', function () {
				const val = modelInput.value.trim();
				const hasMatch = Array.from(presetSel.options).some(function (opt) {
					return opt.value === val;
				});
				presetSel.value = hasMatch ? val : '';
			});
		}

		if (testBtn && resultBox) {
			testBtn.addEventListener('click', async function () {
				testBtn.disabled = true;
				resultBox.hidden = false;
				resultBox.className = 'ciap-status-box';
				resultBox.textContent = i18n.testing || 'Probando conexión...';

				const payload = new URLSearchParams();
				payload.append('action', 'ciap_test_ai_connection');
				payload.append('nonce', cfg.nonce || '');
				payload.append('provider', providerSel ? providerSel.value : 'gemini');
				payload.append('model', modelInput ? modelInput.value : '');

				const apiKeyEl = document.getElementById('ciap_api_key');
				const customEl = document.getElementById('ciap_custom_endpoint');
				if (apiKeyEl && apiKeyEl.value.trim()) {
					payload.append('api_key', apiKeyEl.value.trim());
				}
				if (customEl && customEl.value.trim()) {
					payload.append('custom_endpoint', customEl.value.trim());
				}

				try {
					const res = await fetch(cfg.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
						body: payload.toString(),
					});
					const json = await res.json();
					const msg = (json && json.data && json.data.message) ? json.data.message : (i18n.testFailed || 'Error de conexión.');

					resultBox.className = 'ciap-status-box ' + (json && json.success ? 'is-success' : 'is-error');
					resultBox.textContent = msg;
				} catch (err) {
					resultBox.className = 'ciap-status-box is-error';
					resultBox.textContent = i18n.testFailed || 'Error al ejecutar la prueba de conexión.';
				} finally {
					testBtn.disabled = false;
				}
			});
		}
	}

	/**
	 * Pestaña 4: Reindexación manual por lotes vía AJAX con barra de progreso.
	 */
	function initIndexerTab() {
		const btn = document.getElementById('ciap-reindex-btn');
		const purgeCb = document.getElementById('ciap-reindex-purge');
		const wrap = document.getElementById('ciap-progress-wrap');
		const bar = document.getElementById('ciap-progress-bar');
		const statusEl = document.getElementById('ciap-progress-status');
		const countEl = document.getElementById('ciap-indexed-count');

		if (!btn || !wrap || !bar || !statusEl) return;

		btn.addEventListener('click', async function () {
			btn.disabled = true;
			wrap.hidden = false;
			bar.style.width = '5%';
			bar.textContent = '0%';
			statusEl.textContent = i18n.reindexing || 'Reindexando contenido del sitio...';

			let offset = 0;
			let totalIndexed = 0;
			let totalSkipped = 0;
			const purgeFirst = purgeCb && purgeCb.checked ? '1' : '0';

			try {
				while (true) {
					const payload = new URLSearchParams();
					payload.append('action', 'ciap_reindex_batch');
					payload.append('nonce', cfg.nonce || '');
					payload.append('offset', String(offset));
					payload.append('purge', offset === 0 ? purgeFirst : '0');

					const res = await fetch(cfg.ajaxUrl, {
						method: 'POST',
						credentials: 'same-origin',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
						body: payload.toString(),
					});

					const json = await res.json();
					if (!res.ok || !json || !json.success || !json.data) {
						throw new Error((json && json.data && json.data.message) || 'Batch error');
					}

					const d = json.data;
					totalIndexed += Number(d.indexed || 0);
					totalSkipped += Number(d.skipped || 0);
					offset = Number(d.next_offset || 0);

					const pct = Math.min(100, Math.max(0, Number(d.percent || 0)));
					bar.style.width = Math.max(pct, 5) + '%';
					bar.textContent = pct + '%';
					statusEl.textContent =
						'Procesados: ' + offset + ' / ' + Number(d.total || 0) +
						' · Indexados: ' + totalIndexed +
						' · Omitidos: ' + totalSkipped;

					if (countEl) {
						countEl.textContent = String(totalIndexed);
					}

					if (d.done) {
						bar.style.width = '100%';
						bar.textContent = '100%';
						statusEl.textContent =
							(i18n.reindexDone || 'Reindexación completada.') +
							' Total indexados: ' + totalIndexed +
							(totalSkipped > 0 ? ' (omitidos: ' + totalSkipped + ')' : '') + '.';
						break;
					}
				}
			} catch (err) {
				statusEl.textContent = i18n.reindexError || 'Ocurrió un error durante la reindexación.';
			} finally {
				btn.disabled = false;
			}
		});
	}

	/**
	 * Confirmaciones de acciones destructivas (eliminar documento / vaciar logs).
	 */
	function initConfirmations() {
		document.querySelectorAll('form[data-ciap-confirm]').forEach(function (form) {
			form.addEventListener('submit', function (e) {
				const kind = form.getAttribute('data-ciap-confirm');
				const msg = kind === 'purge'
					? (i18n.confirmPurgeLog || '¿Seguro que deseas vaciar todo el historial?')
					: (i18n.confirmDelete || '¿Seguro que deseas eliminar este documento?');

				if (!window.confirm(msg)) {
					e.preventDefault();
				}
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		initAiTab();
		initIndexerTab();
		initConfirmations();
	});
})();
