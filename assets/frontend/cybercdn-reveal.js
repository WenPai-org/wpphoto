(function () {
	'use strict';

	var SLOW_MS = 1200;
	var SLOW_LABEL = 'CyberCDN \u8fb9\u7f18\u52a0\u901f\u4e2d';
	var ASPECT_RE = /^\d+\/\d+$/;
	var HEX_RE = /^#[0-9a-fA-F]{6}$/;

	function applyDataGeometry(wrapper) {
		var aspect = wrapper.getAttribute('data-wpphoto-aspect') || '';
		if (ASPECT_RE.test(aspect)) {
			wrapper.style.aspectRatio = aspect;
		}
		var bg = wrapper.getAttribute('data-wpphoto-bg') || '';
		if (HEX_RE.test(bg)) {
			wrapper.style.setProperty('--wpphoto-bg', bg);
		}
	}

	function bindReveal(wrapper) {
		if (!wrapper || wrapper.getAttribute('data-wpphoto-bound') === '1') {
			return;
		}
		wrapper.setAttribute('data-wpphoto-bound', '1');
		applyDataGeometry(wrapper);

		var img = wrapper.querySelector('img.wpphoto-cdn-hd');
		var overlay = wrapper.querySelector('.wpphoto-cdn-overlay');
		var shimmer = wrapper.querySelector('.wpphoto-cdn-shimmer');
		if (!img || !overlay) {
			wrapper.classList.add('is-loaded');
			return;
		}

		var slowTimer = null;
		var captionEl = null;

		function clearSlow() {
			if (slowTimer !== null) {
				window.clearTimeout(slowTimer);
				slowTimer = null;
			}
			if (captionEl && captionEl.parentNode) {
				captionEl.parentNode.removeChild(captionEl);
				captionEl = null;
			}
		}

		function finish() {
			clearSlow();
			wrapper.classList.add('is-loaded');
			overlay.setAttribute('aria-hidden', 'true');
			if (shimmer && shimmer.parentNode) {
				shimmer.parentNode.removeChild(shimmer);
			}
		}

		// Instant 0ms skip if image is already decoded in browser memory cache.
		if (img.complete && img.naturalWidth > 0) {
			finish();
			return;
		}

		slowTimer = window.setTimeout(function () {
			slowTimer = null;
			if (!wrapper.classList.contains('is-loaded')) {
				captionEl = document.createElement('span');
				captionEl.className = 'wpphoto-cdn-caption';
				captionEl.textContent = SLOW_LABEL;
				overlay.appendChild(captionEl);
			}
		}, SLOW_MS);

		img.addEventListener('load', finish, { once: true });
		img.addEventListener('error', finish, { once: true });
	}

	function scanAll() {
		var nodes = document.querySelectorAll('.wpphoto-cdn-reveal');
		for (var i = 0; i < nodes.length; i += 1) {
			bindReveal(nodes[i]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', scanAll, { once: true });
	} else {
		scanAll();
	}
})();
