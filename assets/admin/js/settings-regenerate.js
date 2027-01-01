/**
 * Regenerate Trap Maze action button handler.
 *
 * Reads runtime configuration from the localized `jtzlBmRegenerate` global,
 * which carries the AJAX URL, action name, nonce, and translatable strings.
 *
 * @package JTZL\Bot_Maze
 */
(function () {
	'use strict';

	function initRegenerate() {
		var btn = document.getElementById('jtzl-bm-regenerate-btn');
		var status = document.getElementById('jtzl-bm-regenerate-status');
		if (!btn || !status || typeof window.jtzlBmRegenerate === 'undefined') {
			return;
		}

		var config = window.jtzlBmRegenerate;
		var i18n = config.i18n || {};

		btn.addEventListener('click', function () {
			if (!window.confirm(i18n.confirm || '')) {
				return;
			}

			btn.disabled = true;
			status.textContent = i18n.regenerating || '';
			status.style.color = '';

			var data = new FormData();
			data.append('action', config.action);
			data.append('nonce', config.nonce);

			fetch(config.ajaxUrl, { method: 'POST', body: data })
				.then(function (r) {
					return r.json();
				})
				.then(function (response) {
					if (response.success) {
						status.textContent = response.data.message;
						status.style.color = '#00a32a';
					} else {
						status.textContent =
							(response.data && response.data.message) ||
							i18n.error ||
							'';
						status.style.color = '#d63638';
					}
					btn.disabled = false;
				})
				.catch(function () {
					status.textContent = i18n.requestFailed || '';
					status.style.color = '#d63638';
					btn.disabled = false;
				});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initRegenerate);
	} else {
		initRegenerate();
	}
})();
