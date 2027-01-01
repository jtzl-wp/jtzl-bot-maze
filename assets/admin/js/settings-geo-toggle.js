/**
 * Geographic Tracking provider toggle.
 *
 * Shows/hides the MaxMind license key row and the per-provider notices
 * based on which "GeoIP Provider" radio is selected on the settings page.
 *
 * @package JTZL\Bot_Maze
 */
(function () {
	'use strict';

	function initGeoProviderToggle() {
		var radios = document.querySelectorAll(
			'input[name="jtzl_bm_geo_provider"]'
		);
		if (!radios.length) {
			return;
		}

		var maxmindRow = document.getElementById('jtzl_bm_maxmind_license_key');
		if (maxmindRow) {
			maxmindRow = maxmindRow.closest('tr');
		}
		var warningIpApi = document.getElementById(
			'jtzl-bm-geo-warning-ip_api'
		);
		var noticeMaxmind = document.getElementById(
			'jtzl-bm-geo-notice-maxmind'
		);

		function toggleFields() {
			var selected = document.querySelector(
				'input[name="jtzl_bm_geo_provider"]:checked'
			);
			if (!selected) {
				return;
			}
			var val = selected.value;

			if (maxmindRow) {
				maxmindRow.style.display = val === 'maxmind' ? '' : 'none';
			}
			if (warningIpApi) {
				warningIpApi.style.display = val === 'ip_api' ? '' : 'none';
			}
			if (noticeMaxmind) {
				noticeMaxmind.style.display = val === 'maxmind' ? '' : 'none';
			}
		}

		Array.prototype.forEach.call(radios, function (r) {
			r.addEventListener('change', toggleFields);
		});
		toggleFields();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initGeoProviderToggle);
	} else {
		initGeoProviderToggle();
	}
})();
