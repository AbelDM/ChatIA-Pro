/**
 * ChatIA Pro — Frontend Vanilla JS (Zero jQuery, Lightweight)
 */
(function () {
	'use strict';

	const cfg = window.ciapConfig || {};
	const i18n = cfg.i18n || {};
	const BUBBLE_DISMISSED_KEY = 'ciap_bubble_dismissed';

	/**
	 * Safely renders plain text with lightweight **bold** and clickable emails/URLs
	 * without injecting raw HTML.
	 */
	function renderFormattedText(container, rawText) {
		const paragraphs = String(rawText || '').trim().split(/\n{2,}/);
		paragraphs.forEach(function (para) {
			const p = document.createElement('p');
			const lines = para.split('\n');
			lines.forEach(function (line, lineIdx) {
				if (lineIdx > 0) {
					p.appendChild(document.createElement('br'));
				}
				appendInlineTokens(p, line);
			});
			container.appendChild(p);
		});
	}

	function appendInlineTokens(parent, text) {
		const tokenRegex = /(\*\*[^*]+\*\*|[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}|https?:\/\/[^\s)<>]+)/g;
		let lastIndex = 0;
		let match;

		while ((match = tokenRegex.exec(text)) !== null) {
			if (match.index > lastIndex) {
				parent.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
			}

			const token = match[0];
			if (token.startsWith('**') && token.endsWith('**')) {
				const strong = document.createElement('strong');
				strong.textContent = token.slice(2, -2);
				parent.appendChild(strong);
			} else if (token.startsWith('http://') || token.startsWith('https://')) {
				const link = document.createElement('a');
				link.href = token;
				link.textContent = token;
				link.target = '_blank';
				link.rel = 'noopener noreferrer';
				parent.appendChild(link);
			} else {
				const mail = document.createElement('a');
				mail.href = 'mailto:' + token;
				mail.textContent = token;
				parent.appendChild(mail);
			}

			lastIndex = tokenRegex.lastIndex;
		}

		if (lastIndex < text.length) {
			parent.appendChild(document.createTextNode(text.slice(lastIndex)));
		}
	}

	function statusBadgeClass(statusText) {
		const norm = String(statusText || '')
			.toLowerCase()
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '');

		if (norm.includes('vigente')) return 'ciap-badge-status-vigente';
		if (norm.includes('publicado')) return 'ciap-badge-status-publicado';
		if (norm.includes('tramite')) return 'ciap-badge-status-tramite';
		if (norm.includes('aprobado')) return 'ciap-badge-status-aprobado';
		if (norm.includes('archivado')) return 'ciap-badge-status-archivado';
		if (norm.includes('derogado')) return 'ciap-badge-status-derogado';
		return '';
	}

	function buildCitationsBlock(citations) {
		if (!Array.isArray(citations) || citations.length === 0) {
			return null;
		}

		const wrapper = document.createElement('div');
		wrapper.className = 'ciap-citations';

		const label = document.createElement('div');
		label.className = 'ciap-citations-label';
		label.textContent = i18n.sourcesLabel || 'Fuentes consultadas';
		wrapper.appendChild(label);

		citations.forEach(function (item) {
			const card = document.createElement('article');
			card.className = 'ciap-cite-card';

			const badges = document.createElement('div');
			badges.className = 'ciap-cite-badges';

			if (item.badge_type) {
				const typeBadge = document.createElement('span');
				typeBadge.className = 'ciap-badge ciap-badge-type';
				typeBadge.textContent = item.badge_type;
				badges.appendChild(typeBadge);
			}

			if (item.doc_status) {
				const stBadge = document.createElement('span');
				stBadge.className = 'ciap-badge ciap-badge-status ' + statusBadgeClass(item.doc_status);
				stBadge.textContent = item.doc_status;
				badges.appendChild(stBadge);
			}

			if (item.doc_year) {
				const yrBadge = document.createElement('span');
				yrBadge.className = 'ciap-badge ciap-badge-year';
				yrBadge.textContent = item.doc_year;
				badges.appendChild(yrBadge);
			}

			if (badges.childNodes.length > 0) {
				card.appendChild(badges);
			}

			if (item.title) {
				const title = document.createElement('div');
				title.className = 'ciap-cite-title';
				title.textContent = item.title;
				card.appendChild(title);
			}

			const refParts = [];
			if (item.citation) refParts.push(item.citation);
			if (item.author_entity && (!item.citation || !item.citation.includes(item.author_entity))) {
				refParts.push(item.author_entity);
			}

			if (refParts.length > 0) {
				const ref = document.createElement('div');
				ref.className = 'ciap-cite-ref';
				ref.textContent = refParts.join(' · ');
				card.appendChild(ref);
			}

			if (item.reference_url && /^https?:\/\//i.test(item.reference_url)) {
				const link = document.createElement('a');
				link.className = 'ciap-cite-link';
				link.href = item.reference_url;
				link.target = '_blank';
				link.rel = 'noopener noreferrer';
				link.textContent = (i18n.viewSource || 'Ver documento') + ' ↗';
				card.appendChild(link);
			}

			wrapper.appendChild(card);
		});

		return wrapper;
	}

	function initInstance(root) {
		const isFloating = root.getAttribute('data-ciap-instance') === 'floating';
		const panel = root.querySelector('.ciap-panel');
		const messagesEl = root.querySelector('[data-ciap-messages]');
		const quickRepliesEl = root.querySelector('[data-ciap-quick-replies]');
		const form = root.querySelector('[data-ciap-form]');
		const input = root.querySelector('[data-ciap-input]');
		const sendBtn = root.querySelector('[data-ciap-send]');
		const resetBtn = root.querySelector('[data-ciap-reset]');
		const toggleBtn = root.querySelector('[data-ciap-toggle]');
		const closeBtn = root.querySelector('[data-ciap-close]');
		const bubble = root.querySelector('[data-ciap-bubble]');
		const bubbleOpenBtn = root.querySelector('[data-ciap-open]');
		const bubbleCloseBtn = root.querySelector('[data-ciap-bubble-close]');
		const hpInput = form ? form.querySelector('input[name="website"]') : null;

		let isBusy = false;

		if (bubble && sessionStorage.getItem(BUBBLE_DISMISSED_KEY) === '1') {
			bubble.hidden = true;
		}

		function scrollToBottom() {
			if (messagesEl) {
				messagesEl.scrollTop = messagesEl.scrollHeight;
			}
		}

		function appendMessage(role, text, citations, isError) {
			const msg = document.createElement('div');
			msg.className = 'ciap-msg ciap-msg-' + role + (isError ? ' ciap-msg-error' : '');

			const bubbleEl = document.createElement('div');
			bubbleEl.className = 'ciap-msg-bubble';
			renderFormattedText(bubbleEl, text);
			msg.appendChild(bubbleEl);

			if (role === 'bot' && Array.isArray(citations) && citations.length > 0) {
				const citesBlock = buildCitationsBlock(citations);
				if (citesBlock) {
					msg.appendChild(citesBlock);
				}
			}

			messagesEl.appendChild(msg);
			scrollToBottom();
			return msg;
		}

		function appendTypingIndicator() {
			const msg = document.createElement('div');
			msg.className = 'ciap-msg ciap-msg-bot ciap-msg-typing';

			const bubbleEl = document.createElement('div');
			bubbleEl.className = 'ciap-msg-bubble';

			const wrap = document.createElement('span');
			wrap.className = 'ciap-typing';

			const dots = document.createElement('span');
			dots.className = 'ciap-dots';
			dots.innerHTML = '<span></span><span></span><span></span>';

			const label = document.createElement('span');
			label.textContent = i18n.thinking || 'Consultando repositorio documental...';

			wrap.appendChild(dots);
			wrap.appendChild(label);
			bubbleEl.appendChild(wrap);
			msg.appendChild(bubbleEl);
			messagesEl.appendChild(msg);
			scrollToBottom();
			return msg;
		}

		function renderQuickReplies() {
			if (!quickRepliesEl) return;
			quickRepliesEl.innerHTML = '';

			const chips = Array.isArray(cfg.quickReplies) ? cfg.quickReplies : [];
			chips.forEach(function (label) {
				const btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'ciap-chip';
				btn.textContent = label;
				btn.addEventListener('click', function () {
					if (!isBusy) {
						sendQuestion(label);
					}
				});
				quickRepliesEl.appendChild(btn);
			});
		}

		function resetConversation() {
			messagesEl.innerHTML = '';
			if (cfg.welcomeMessage) {
				appendMessage('bot', cfg.welcomeMessage, [], false);
			}
			renderQuickReplies();
		}

		function setOpenState(open) {
			if (!isFloating || !panel) return;

			panel.hidden = !open;
			root.classList.toggle('ciap-is-open', open);

			if (toggleBtn) {
				toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			}

			if (open) {
				if (bubble) bubble.hidden = true;
				if (window.innerWidth < 768) {
					document.documentElement.style.overflow = 'hidden';
				}
				if (input) {
					window.setTimeout(function () {
						input.focus();
					}, 60);
				}
			} else {
				document.documentElement.style.overflow = '';
			}
		}

		async function sendQuestion(questionText) {
			const clean = String(questionText || '').trim();
			if (!clean || isBusy) return;

			isBusy = true;
			if (sendBtn) sendBtn.disabled = true;
			if (quickRepliesEl) quickRepliesEl.innerHTML = '';

			appendMessage('user', clean, [], false);
			const typingEl = appendTypingIndicator();

			try {
				const response = await fetch(cfg.restUrl, {
					method: 'POST',
					credentials: 'omit',
					headers: {
						'Content-Type': 'application/json',
						'Accept': 'application/json',
						'X-Requested-With': 'XMLHttpRequest',
					},
					body: JSON.stringify({
						question: clean,
						website: hpInput ? hpInput.value : '',
					}),
				});

				const data = await response.json().catch(function () {
					return {};
				});

				typingEl.remove();

				if (!response.ok) {
					const errMsg = data && data.message ? data.message : (i18n.genericError || 'Error al consultar.');
					appendMessage('bot', errMsg, [], true);
				} else {
					appendMessage('bot', data.answer || '', data.citations || [], false);
				}
			} catch (err) {
				typingEl.remove();
				appendMessage('bot', i18n.networkError || 'Error de conexión.', [], true);
			} finally {
				isBusy = false;
				if (sendBtn) sendBtn.disabled = false;
				if (input) {
					input.value = '';
					input.style.height = 'auto';
					input.focus();
				}
			}
		}

		// Auto-resize textarea & Enter-to-send.
		if (input) {
			input.addEventListener('input', function () {
				input.style.height = 'auto';
				input.style.height = Math.min(input.scrollHeight, 96) + 'px';
			});

			input.addEventListener('keydown', function (e) {
				if (e.key === 'Enter' && !e.shiftKey) {
					e.preventDefault();
					if (form) {
						form.dispatchEvent(new Event('submit', { cancelable: true }));
					}
				}
			});
		}

		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				if (input) {
					sendQuestion(input.value);
				}
			});
		}

		if (resetBtn) {
			resetBtn.addEventListener('click', resetConversation);
		}

		if (isFloating) {
			if (toggleBtn) {
				toggleBtn.addEventListener('click', function () {
					setOpenState(panel.hidden);
				});
			}

			if (bubbleOpenBtn) {
				bubbleOpenBtn.addEventListener('click', function () {
					setOpenState(true);
				});
			}

			if (bubbleCloseBtn && bubble) {
				bubbleCloseBtn.addEventListener('click', function (e) {
					e.stopPropagation();
					bubble.hidden = true;
					try {
						sessionStorage.setItem(BUBBLE_DISMISSED_KEY, '1');
					} catch (err) {
						// Ignore storage restrictions in private browsing.
					}
				});
			}

			if (closeBtn) {
				closeBtn.addEventListener('click', function () {
					setOpenState(false);
				});
			}

			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && panel && !panel.hidden) {
					setOpenState(false);
				}
			});
		}

		resetConversation();
	}

	function boot() {
		const instances = document.querySelectorAll('[data-ciap-instance]');
		instances.forEach(initInstance);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
