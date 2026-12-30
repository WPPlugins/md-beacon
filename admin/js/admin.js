(function () {
	'use strict';

	if (typeof window.mdBeaconAdmin === 'undefined') {
		return;
	}

	var cfg = window.mdBeaconAdmin;
	var toastTimer = null;

	function selectedIds() {
		return Array.prototype.map.call(document.querySelectorAll('.md-beacon-row:checked'), function (el) {
			return parseInt(el.value, 10);
		});
	}

	function setStatus(message, tone) {
		var el = document.getElementById('md-beacon-action-status');
		if (!el) {
			toast(message);
			return;
		}
		el.textContent = message || '';
		el.classList.remove('is-success', 'is-error');
		if (tone) {
			el.classList.add('is-' + tone);
		}
	}

	function toast(message) {
		var el = document.getElementById('md-beacon-toast');
		if (!el || !message) {
			return;
		}
		el.textContent = message;
		el.classList.add('is-visible');
		window.clearTimeout(toastTimer);
		toastTimer = window.setTimeout(function () {
			el.classList.remove('is-visible');
		}, 2200);
	}

	function copyText(text) {
		if (!text) {
			return;
		}
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(function () {
				toast(cfg.copied);
			}).catch(function () {
				fallbackCopy(text);
			});
			return;
		}
		fallbackCopy(text);
	}

	function fallbackCopy(text) {
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', '');
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();
		try {
			document.execCommand('copy');
			toast(cfg.copied);
		} catch (e) {
			toast(cfg.failed);
		}
		document.body.removeChild(area);
	}

	function escapeHtml(value) {
		return String(value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function renderPreview(markdown) {
		var html = escapeHtml(markdown);
		html = html.replace(/^###### (.*)$/gm, '<h6>$1</h6>');
		html = html.replace(/^##### (.*)$/gm, '<h5>$1</h5>');
		html = html.replace(/^#### (.*)$/gm, '<h4>$1</h4>');
		html = html.replace(/^### (.*)$/gm, '<h3>$1</h3>');
		html = html.replace(/^## (.*)$/gm, '<h2>$1</h2>');
		html = html.replace(/^# (.*)$/gm, '<h1>$1</h1>');
		html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
		html = html.replace(/`([^`]+)`/g, '<code>$1</code>');
		html = html.replace(/\n/g, '<br>');
		return html;
	}

	function formatNumber(value) {
		var num = Number(value);
		if (isNaN(num)) {
			return String(value);
		}
		try {
			return num.toLocaleString();
		} catch (e) {
			return String(num);
		}
	}

	function setPaused(paused) {
		var chip = document.getElementById('md-beacon-state-chip');
		if (chip) {
			chip.classList.toggle('is-paused', !!paused);
			chip.classList.toggle('is-live', !paused);
			chip.textContent = paused ? chip.getAttribute('data-paused') : chip.getAttribute('data-live');
		}
		var pause = document.querySelector('[data-md-beacon-action="pause"]');
		var resume = document.querySelector('[data-md-beacon-action="resume"]');
		if (pause) {
			pause.hidden = !!paused;
		}
		if (resume) {
			resume.hidden = !paused;
		}
	}

	function updateStats(stats) {
		if (!stats || typeof stats !== 'object') {
			return;
		}
		Object.keys(stats).forEach(function (key) {
			var node = document.querySelector('[data-stat="' + key + '"]');
			if (!node) {
				return;
			}
			if (key === 'total_size') {
				node.textContent = stats.total_size_human ? stats.total_size_human : String(stats[key]);
				return;
			}
			if (key === 'completion') {
				node.textContent = cfg.complete.replace('%s', String(stats.completion)).replace('%%', '%');
				return;
			}
			if (key === 'current_item') {
				node.textContent = stats[key] ? stats[key] : cfg.idleItem;
				return;
			}
			if (key === 'last_sync_human' || key === 'next_sync_human' || key === 'generation_status' || key === 'llms_status') {
				if (stats[key]) {
					node.textContent = stats[key];
				}
				return;
			}
			if (key === 'active') {
				return;
			}
			node.textContent = formatNumber(stats[key] ? stats[key] : 0);
		});
		var bar = document.querySelector('.md-beacon-progress-bar');
		var track = document.querySelector('.md-beacon-progress');
		if (bar && typeof stats.completion !== 'undefined') {
			bar.style.width = stats.completion + '%';
		}
		if (track && typeof stats.completion !== 'undefined') {
			track.setAttribute('aria-valuenow', String(stats.completion));
		}
		if (typeof stats.paused !== 'undefined') {
			setPaused(parseInt(stats.paused, 10) === 1);
		}
	}

	function postAction(action, ids, button) {
		setStatus(cfg.working);
		if (button) {
			button.classList.add('is-busy');
			button.setAttribute('aria-busy', 'true');
		}
		return fetch(cfg.restUrl + 'action', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify({
				md_beacon_action: action,
				ids: ids || []
			})
		}).then(function (response) {
			return response.json().catch(function () {
				return {};
			}).then(function (data) {
				if (!response.ok) {
					throw new Error(data && data.message ? data.message : cfg.failed);
				}
				return data;
			});
		}).then(function (data) {
			updateStats(data.stats);
			if (action === 'pause') {
				setPaused(true);
			} else if (action === 'resume') {
				setPaused(false);
			}
			setStatus(data && data.message ? data.message : cfg.done, 'success');
			toast(cfg.done);
			startPolling();
		}).catch(function (error) {
			setStatus(error && error.message ? error.message : cfg.failed, 'error');
		}).then(function () {
			if (button) {
				button.classList.remove('is-busy');
				button.removeAttribute('aria-busy');
			}
		});
	}

	document.addEventListener('click', function (event) {
		var target = event.target;
		if (!(target instanceof Element)) {
			return;
		}

		var button = target.closest('[data-md-beacon-action]');
		if (button) {
			event.preventDefault();
			if (button.classList.contains('is-busy')) {
				return;
			}
			var action = button.getAttribute('data-md-beacon-action');
			if (button.getAttribute('data-confirm') && !window.confirm(cfg.confirm)) {
				return;
			}
			var ids = [];
			if (action.indexOf('_selected') !== -1) {
				ids = selectedIds();
				if (!ids.length) {
					setStatus(cfg.selectRows, 'error');
					return;
				}
			}
			postAction(action, ids, button);
			return;
		}

		var copy = target.closest('.md-beacon-copy');
		if (copy) {
			event.preventDefault();
			copyText(copy.getAttribute('data-url') || '');
			return;
		}

		if (target.closest('.md-beacon-copy-markdown')) {
			event.preventDefault();
			var raw = document.getElementById('md-beacon-raw-markdown');
			if (raw) {
				copyText(raw.value);
			}
		}
	});

	var selectAll = document.getElementById('md-beacon-select-all');
	if (selectAll) {
		selectAll.addEventListener('change', function () {
			document.querySelectorAll('.md-beacon-row').forEach(function (row) {
				row.checked = selectAll.checked;
			});
		});
	}

	var editor = document.getElementById('md-beacon-raw-markdown');
	var preview = document.getElementById('md-beacon-live-preview');
	if (editor && preview) {
		var renderTimer = null;
		editor.addEventListener('input', function () {
			window.clearTimeout(renderTimer);
			renderTimer = window.setTimeout(function () {
				preview.innerHTML = renderPreview(editor.value);
			}, 120);
		});
	}

	var pollTimer = null;
	var pollBusy = false;
	var pollFailures = 0;
	var polling = false;
	var pollSeq = 0;

	function stopPolling() {
		polling = false;
		pollSeq += 1;
		pollBusy = false;
		if (pollTimer) {
			window.clearTimeout(pollTimer);
			pollTimer = null;
		}
	}

	function schedulePoll(delay) {
		if (pollTimer) {
			window.clearTimeout(pollTimer);
		}
		pollTimer = window.setTimeout(function () {
			pollOnce();
		}, delay);
	}

	function startPolling() {
		polling = true;
		pollSeq += 1;
		pollBusy = false;
		schedulePoll(400);
	}

	function pollOnce() {
		if (!polling || pollBusy) {
			return;
		}
		if (document.hidden) {
			schedulePoll(2500);
			return;
		}
		pollBusy = true;
		var nextDelay = 2500;
		var seq = ++pollSeq;
		fetch(cfg.restUrl + 'stats', {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		}).then(function (response) {
			if (!response.ok) {
				throw new Error(cfg.failed);
			}
			return response.json();
		}).then(function (stats) {
			if (seq !== pollSeq) {
				return null;
			}
			pollFailures = 0;
			updateStats(stats);
			var active = stats && parseInt(stats.active, 10) === 1 && parseInt(stats.paused, 10) !== 1;
			if (!active) {
				nextDelay = 10000;
				return null;
			}
			return fetch(cfg.restUrl + 'action', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce
				},
				body: JSON.stringify({ md_beacon_action: 'process_batch', ids: [] })
			}).then(function (response) {
				return response.json().catch(function () {
					return {};
				}).then(function (data) {
					if (!response.ok) {
						throw new Error(data && data.message ? data.message : cfg.failed);
					}
					if (seq !== pollSeq) {
						return;
					}
					if (data && data.stats) {
						updateStats(data.stats);
					}
				});
			});
		}).catch(function () {
			if (seq !== pollSeq) {
				return;
			}
			pollFailures += 1;
			setStatus(cfg.failed, 'error');
		}).then(function () {
			pollBusy = false;
			if (seq !== pollSeq || !polling) {
				return;
			}
			if (pollFailures >= 5) {
				stopPolling();
				return;
			}
			var wait = pollFailures > 0 ? 5000 : nextDelay;
			schedulePoll(wait);
		});
	}

	if (document.getElementById('md-beacon-stats')) {
		startPolling();
	}
	document.addEventListener('visibilitychange', function () {
		if (!document.hidden && document.getElementById('md-beacon-stats')) {
			startPolling();
		}
	});
}());
