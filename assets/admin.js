(function () {
	const config = window.bfsgPilotAdmin || {};
	const ajaxUrl = config.ajaxUrl || '';
	const nonce = config.nonce || '';
	const i18n = config.i18n || {};

	const startBtn = document.getElementById('bfsg-pilot-start-btn');
	const refreshBtn = document.getElementById('bfsg-pilot-refresh-btn');
	const statusBox = document.getElementById('bfsg-pilot-status');
	const statusText = document.getElementById('bfsg-pilot-status-text');
	const errorBox = document.getElementById('bfsg-pilot-error');

	function showError(msg) {
		if (statusBox) {
			statusBox.style.display = 'none';
		}
		if (errorBox) {
			errorBox.textContent = msg;
			errorBox.style.display = 'block';
		}
		if (startBtn) {
			startBtn.disabled = false;
		}
		if (refreshBtn) {
			refreshBtn.disabled = false;
		}
	}

	function pollScan(scanId, attempts, singleCheck) {
		if (attempts > 35) {
			showError(i18n.timeout || 'Die Prüfung dauert länger als erwartet. Bitte lade die Seite in wenigen Sekunden neu.');
			return;
		}
		const body = new URLSearchParams({
			action: 'bfsg_pilot_poll_scan',
			nonce: nonce,
			scan_id: scanId
		});
		fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) {
				return r.json();
			})
			.then(function (res) {
				if (!res.success) {
					showError(res.data && res.data.message ? res.data.message : (i18n.pollFailed || 'Statusabfrage fehlgeschlagen.'));
					return;
				}
				if (singleCheck || res.data.finished) {
					window.location.reload();
					return;
				}
				if (statusText) {
					statusText.textContent = (res.data.status_label || (i18n.running || 'Prüfung läuft')) + ' – ' + (i18n.autoResult || 'Ergebnis erscheint automatisch…');
				}
				setTimeout(function () {
					pollScan(scanId, attempts + 1, false);
				}, 2000);
			})
			.catch(function () {
				showError(i18n.pollConnectionError || 'Verbindungsfehler beim Abrufen des Prüfergebnisses.');
			});
	}

	if (startBtn) {
		startBtn.addEventListener('click', function () {
			startBtn.disabled = true;
			if (errorBox) {
				errorBox.style.display = 'none';
			}
			if (statusBox) {
				statusBox.style.display = 'block';
			}
			if (statusText) {
				statusText.textContent = i18n.starting || 'Starte Barrierefreiheits-Prüfung auf bfsg-pilot.de…';
			}

			fetch(ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams({ action: 'bfsg_pilot_start_scan', nonce: nonce })
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (res) {
					if (!res.success || !res.data || !res.data.id) {
						showError(res.data && res.data.message ? res.data.message : (i18n.startFailed || 'Scan konnte nicht gestartet werden.'));
						return;
					}
					if (statusText) {
						statusText.textContent = i18n.scanning || 'Deine Website wird auf Desktop & Smartphone geprüft (ca. 10–20 Sekunden)…';
					}
					setTimeout(function () {
						pollScan(res.data.id, 1, false);
					}, 2500);
				})
				.catch(function () {
					showError(i18n.connectionError || 'Keine Verbindung zu bfsg-pilot.de möglich.');
				});
		});
	}

	if (refreshBtn) {
		refreshBtn.addEventListener('click', function () {
			refreshBtn.disabled = true;
			if (statusBox) {
				statusBox.style.display = 'block';
			}
			if (statusText) {
				statusText.textContent = i18n.checkingUnlock || 'Prüfe aktuellen Freischaltungs-Status bei bfsg-pilot.de…';
			}
			pollScan(refreshBtn.getAttribute('data-scan-id'), 1, true);
		});
	}

	const stmtBtn = document.getElementById('bfsg-pilot-create-statement-btn');
	if (stmtBtn) {
		stmtBtn.addEventListener('click', function () {
			stmtBtn.disabled = true;
			const msgEl = document.getElementById('bfsg-pilot-statement-msg');
			fetch(ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams({ action: 'bfsg_pilot_create_statement', nonce: nonce })
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (res) {
					stmtBtn.disabled = false;
					if (!res.success) {
						if (msgEl) {
							msgEl.textContent = res.data && res.data.message ? res.data.message : (i18n.statementFailed || 'Seite konnte nicht erstellt werden.');
							msgEl.style.color = '#991b1b';
						}
						return;
					}
					if (msgEl && res.data && res.data.edit_url) {
						msgEl.textContent = '';
						msgEl.appendChild(document.createTextNode((i18n.draftCreated || 'Entwurf erstellt!') + ' '));
						const link = document.createElement('a');
						link.href = res.data.edit_url;
						link.style.fontWeight = '700';
						link.textContent = i18n.editStatement || 'Seite /barrierefreiheit jetzt bearbeiten →';
						msgEl.appendChild(link);
						msgEl.style.color = '#065f46';
					}
				})
				.catch(function () {
					stmtBtn.disabled = false;
				});
		});
	}

	document.querySelectorAll('.bfsg-save-alt-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			const id = btn.getAttribute('data-id');
			const input = document.getElementById('bfsg-alt-input-' + id);
			const feedback = document.getElementById('bfsg-alt-msg-' + id);
			if (!input) {
				return;
			}
			btn.disabled = true;
			fetch(ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams({
					action: 'bfsg_pilot_save_alt',
					nonce: nonce,
					attachment_id: id,
					alt_text: input.value
				})
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (res) {
					btn.disabled = false;
					if (feedback) {
						feedback.textContent = res.success
							? (i18n.saved || 'Gespeichert!')
							: (i18n.saveError || 'Fehler beim Speichern');
						feedback.style.color = res.success ? '#059669' : '#dc2626';
					}
				})
				.catch(function () {
					btn.disabled = false;
				});
		});
	});

	const copyMasterBtn = document.getElementById('bfsg-copy-master-prompt');
	if (copyMasterBtn) {
		copyMasterBtn.addEventListener('click', function () {
			const src = document.getElementById('bfsg-master-prompt-text');
			if (!src) {
				return;
			}
			navigator.clipboard.writeText(src.value).then(function () {
				const old = copyMasterBtn.textContent;
				copyMasterBtn.textContent = i18n.copied || 'Kopiert!';
				setTimeout(function () {
					copyMasterBtn.textContent = old;
				}, 2000);
			});
		});
	}
})();
