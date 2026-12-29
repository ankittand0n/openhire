(function () {
	'use strict';

	if (typeof window.openHireAdmin === 'undefined') {
		return;
	}

	var cfg = window.openHireAdmin;

	function postAjax(formData) {
		formData.append('nonce', cfg.nonce);
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		}).then(function (res) {
			return res.json().then(function (json) {
				return { ok: res.ok && json.success, data: json.data || {} };
			});
		});
	}

	function showMessage(el, text, type) {
		if (!el) return;
		el.textContent = text;
		el.className = 'oh-form-message ' + (type === 'success' ? 'is-success' : 'is-error');
		el.hidden = false;
	}

	function openModal(modal) {
		if (!modal) return;
		modal.hidden = false;
		document.body.style.overflow = 'hidden';
	}

	function closeModal(modal) {
		if (!modal) return;
		modal.hidden = true;
		document.body.style.overflow = '';
	}

	function showToast(text, type) {
		var container = document.getElementById('oh-toast-container');
		if (!container) return;
		var toast = document.createElement('div');
		toast.className = 'oh-toast ' + (type === 'error' ? 'is-error' : 'is-success');
		toast.textContent = text;
		container.appendChild(toast);
		requestAnimationFrame(function () {
			toast.classList.add('is-visible');
		});
		setTimeout(function () {
			toast.classList.remove('is-visible');
			setTimeout(function () {
				toast.remove();
			}, 220);
		}, 2800);
	}

	function refreshTable(kind, updateUrl) {
		var form = document.querySelector('[data-oh-live-filter="' + kind + '"]');
		var tbodyId = kind === 'jobs' ? 'oh-jobs-tbody' : 'oh-apps-tbody';
		var tbodyEl = document.getElementById(tbodyId);
		if (!tbodyEl) return Promise.resolve();

		var tableWrap = document.querySelector('[data-oh-table-wrap="' + kind + '"]');
		var emptyBox = document.querySelector('[data-oh-empty-state="' + kind + '"]');
		var countLabel = form ? form.querySelector('[data-oh-count-label]') : null;
		var clearBtn = form ? form.querySelector('[data-oh-clear-filters]') : null;

		var fd = form ? new FormData(form) : new FormData();
		fd.append('action', kind === 'jobs' ? 'openhire_filter_jobs' : 'openhire_filter_applications');

		// Show/hide Clear button based on active filters
		if (form && clearBtn) {
			var sVal = (form.querySelector('[name="s"]') || {}).value || '';
			var stVal = (form.querySelector('[name="status"]') || {}).value || '';
			var extraSel = kind === 'jobs' ? form.querySelector('[name="department"]') : form.querySelector('[name="job_id"]');
			var extraVal = extraSel ? extraSel.value : '';
			var ordSel = form.querySelector('[name="orderby"]');
			var ordVal = ordSel ? ordSel.value : 'newest';
			var hasFilter = !!(sVal.trim() || stVal || (extraVal && extraVal !== '0') || (ordVal && ordVal !== 'newest'));
			clearBtn.hidden = !hasFilter;
		}

		// Sync browser URL without reloading
		if (updateUrl && form && window.history && window.history.replaceState) {
			var url = new URL(window.location.href);
			url.search = '';
			new FormData(form).forEach(function (v, k) {
				if (k === 'page' || (v && v !== '0')) {
					url.searchParams.set(k, v);
				}
			});
			window.history.replaceState({}, '', url.toString());
		}

		if (tableWrap) tableWrap.classList.add('oh-is-loading');

		return postAjax(fd)
			.then(function (res) {
				if (tableWrap) tableWrap.classList.remove('oh-is-loading');
				if (!res.ok) {
					showToast(res.data.message || 'Could not load results.', 'error');
					return;
				}
				var count = Number(res.data.count || 0);
				tbodyEl.innerHTML = res.data.rows_html || '';
				if (tableWrap) tableWrap.hidden = count === 0;
				if (emptyBox) emptyBox.hidden = count > 0;
				if (countLabel) countLabel.textContent = count + ' result' + (count === 1 ? '' : 's');
			})
			.catch(function () {
				if (tableWrap) tableWrap.classList.remove('oh-is-loading');
				showToast('Network error while refreshing list.', 'error');
			});
	}

	document.addEventListener('click', function (e) {
		var closeBtn = e.target.closest('[data-oh-close-modal]');
		if (closeBtn) {
			var modal = closeBtn.closest('.oh-modal');
			closeModal(modal);
			return;
		}

		// Copy shortcode button
		var copyBtn = e.target.closest('[data-oh-copy]');
		if (copyBtn) {
			var target = document.querySelector(copyBtn.getAttribute('data-oh-copy'));
			if (target && navigator.clipboard) {
				navigator.clipboard.writeText(target.textContent.trim()).then(function () {
					var orig = copyBtn.textContent;
					copyBtn.textContent = 'Copied!';
					setTimeout(function () {
						copyBtn.textContent = orig;
					}, 1500);
				});
			}
			return;
		}

		// Open new job modal
		if (e.target.closest('[data-oh-open-job-modal]')) {
			var jobModal = document.getElementById('oh-job-modal');
			var form = document.getElementById('oh-job-form');
			if (form) {
				form.reset();
				form.querySelector('[name="job_id"]').value = '0';
				form.querySelector('[name="location"]').value = cfg.orgName || '';
				var msg = form.querySelector('[data-oh-form-message]');
				if (msg) msg.hidden = true;
			}
			var title = jobModal && jobModal.querySelector('[data-oh-job-modal-title]');
			if (title) title.textContent = 'Create Vacancy';
			openModal(jobModal);
			return;
		}

		// Edit existing job
		var editBtn = e.target.closest('[data-oh-edit-job]');
		if (editBtn) {
			var data;
			try {
				data = JSON.parse(editBtn.getAttribute('data-oh-edit-job'));
			} catch (err) {
				return;
			}
			var editModal = document.getElementById('oh-job-modal');
			var editForm = document.getElementById('oh-job-form');
			if (editForm) {
				editForm.querySelector('[name="job_id"]').value = data.id || 0;
				editForm.querySelector('[name="title"]').value = data.title || '';
				editForm.querySelector('[name="department"]').value = data.department || 'Teaching';
				editForm.querySelector('[name="category"]').value = data.category || 'TGT';
				editForm.querySelector('[name="subject"]').value = data.subject || '';
				editForm.querySelector('[name="employment_type"]').value = data.employment_type || 'Full-Time';
				editForm.querySelector('[name="experience_min"]').value = data.experience_min || '';
				editForm.querySelector('[name="status"]').value = data.status || 'open';
				editForm.querySelector('[name="location"]').value = data.location || cfg.orgName || '';
				editForm.querySelector('[name="qualifications"]').value = data.qualifications || '';
				var kwField = editForm.querySelector('[name="keywords"]');
				if (kwField) kwField.value = data.keywords || '';
				editForm.querySelector('[name="description"]').value = data.description || '';
				var editMsg = editForm.querySelector('[data-oh-form-message]');
				if (editMsg) editMsg.hidden = true;
			}
			var editTitle = editModal && editModal.querySelector('[data-oh-job-modal-title]');
			if (editTitle) editTitle.textContent = 'Edit Vacancy';
			openModal(editModal);
			return;
		}

		// Delete job
		var delJobBtn = e.target.closest('[data-oh-delete-job]');
		if (delJobBtn) {
			var jobId = delJobBtn.getAttribute('data-oh-delete-job');
			var jobName = delJobBtn.getAttribute('data-job-title') || 'this vacancy';
			if (!window.confirm('Delete "' + jobName + '" and all associated applications/resumes? This cannot be undone.')) {
				return;
			}
			var fd = new FormData();
			fd.append('action', 'openhire_delete_job');
			fd.append('job_id', jobId);
			delJobBtn.disabled = true;
			postAjax(fd).then(function (res) {
				if (res.ok) {
					var row = delJobBtn.closest('tr');
					if (row) row.remove();
					refreshTable('jobs', false);
					showToast('Vacancy deleted.', 'success');
				} else {
					showToast(res.data.message || 'Could not delete vacancy.', 'error');
					delJobBtn.disabled = false;
				}
			});
			return;
		}

		// Load sample vacancies without reload
		var seedBtn = e.target.closest('[data-oh-seed-samples]');
		if (seedBtn) {
			seedBtn.disabled = true;
			var seedFd = new FormData();
			seedFd.append('action', 'openhire_seed_samples_ajax');
			postAjax(seedFd)
				.then(function (res) {
					seedBtn.disabled = false;
					if (res.ok) {
						refreshTable('jobs', false);
						showToast(res.data.message || 'Sample vacancies loaded.', 'success');
					} else {
						showToast(res.data.message || 'Could not load sample vacancies.', 'error');
					}
				})
				.catch(function () {
					seedBtn.disabled = false;
					showToast('Network error while loading sample roles.', 'error');
				});
			return;
		}

		// Recalculate ATS keyword match scores without reload
		var recalcBtn = e.target.closest('[data-oh-recalc-matches]');
		if (recalcBtn) {
			var fFormR = document.querySelector('[data-oh-live-filter="applications"]');
			var jSel = fFormR ? fFormR.querySelector('[name="job_id"]') : null;
			var fdR = new FormData();
			fdR.append('action', 'openhire_recalculate_matches');
			fdR.append('job_id', jSel ? jSel.value : '0');
			recalcBtn.disabled = true;
			recalcBtn.textContent = 'Scoring…';
			postAjax(fdR)
				.then(function (res) {
					recalcBtn.disabled = false;
					recalcBtn.textContent = 'Recalculate Scores';
					if (res.ok) {
						refreshTable('applications', false);
						showToast(res.data.message || 'Scores updated.', 'success');
					} else {
						showToast(res.data.message || 'Could not recalculate scores.', 'error');
					}
				})
				.catch(function () {
					recalcBtn.disabled = false;
					recalcBtn.textContent = 'Recalculate Scores';
					showToast('Network error while recalculating scores.', 'error');
				});
			return;
		}

		// Clear live filters button
		var clearFilterBtn = e.target.closest('[data-oh-clear-filters]');
		if (clearFilterBtn) {
			var fForm = clearFilterBtn.closest('[data-oh-live-filter]');
			if (fForm) {
				var sInp = fForm.querySelector('[name="s"]');
				if (sInp) sInp.value = '';
				fForm.querySelectorAll('select').forEach(function (sel) {
					sel.selectedIndex = 0;
				});
				refreshTable(fForm.getAttribute('data-oh-live-filter'), true);
			}
			return;
		}

		// Open manual upload modal
		if (e.target.closest('[data-oh-open-upload-modal]')) {
			var upModal = document.getElementById('oh-upload-modal');
			var upForm = document.getElementById('oh-upload-form');
			if (upForm) {
				upForm.reset();
				var upMsg = upForm.querySelector('[data-oh-form-message]');
				if (upMsg) upMsg.hidden = true;
			}
			openModal(upModal);
			return;
		}

		// View application detail modal
		var viewBtn = e.target.closest('[data-oh-view-app]');
		if (viewBtn) {
			var app;
			try {
				app = JSON.parse(viewBtn.getAttribute('data-oh-view-app'));
			} catch (err) {
				return;
			}
			var detailModal = document.getElementById('oh-detail-modal');
			if (!detailModal) return;
			detailModal.querySelectorAll('[data-oh-detail]').forEach(function (el) {
				var key = el.getAttribute('data-oh-detail');
				el.textContent = app[key] ? String(app[key]) : '—';
			});
			var dl = detailModal.querySelector('[data-oh-detail-download]');
			if (dl) dl.setAttribute('href', app.download_url || '#');
			var prevBtn = detailModal.querySelector('[data-oh-detail-preview]');
			if (prevBtn) prevBtn.setAttribute('data-oh-preview-resume', String(app.id || ''));
			openModal(detailModal);
			return;
		}

		// Close inbuilt document viewer
		if (e.target.closest('[data-oh-close-viewer]')) {
			var vModalClose = document.getElementById('oh-viewer-modal');
			if (vModalClose) {
				var vIframe = vModalClose.querySelector('[data-oh-v-iframe]');
				if (vIframe) vIframe.setAttribute('src', 'about:blank');
				closeModal(vModalClose);
			}
			return;
		}

		// Open inbuilt document viewer (PDF / DOCX / DOC)
		var previewBtn = e.target.closest('[data-oh-preview-resume]');
		if (previewBtn) {
			var previewAppId = previewBtn.getAttribute('data-oh-preview-resume');
			if (!previewAppId) return;
			// Close info modal if launched from inside it
			var parentModal = previewBtn.closest('.oh-modal');
			if (parentModal && parentModal.id === 'oh-detail-modal') {
				closeModal(parentModal);
			}
			openResumeViewer(previewAppId);
			return;
		}

		// Delete application
		var delAppBtn = e.target.closest('[data-oh-delete-app]');
		if (delAppBtn) {
			var appId = delAppBtn.getAttribute('data-oh-delete-app');
			var appName = delAppBtn.getAttribute('data-app-name') || 'this application';
			if (!window.confirm('Delete application from "' + appName + '" and remove their stored resume?')) {
				return;
			}
			var appFd = new FormData();
			appFd.append('action', 'openhire_delete_application');
			appFd.append('app_id', appId);
			delAppBtn.disabled = true;
			postAjax(appFd).then(function (res) {
				if (res.ok) {
					var appRow = delAppBtn.closest('tr');
					if (appRow) appRow.remove();
					refreshTable('applications', false);
					showToast('Application deleted.', 'success');
				} else {
					showToast(res.data.message || 'Could not delete application.', 'error');
					delAppBtn.disabled = false;
				}
			});
		}
	});

	// Close modals on Escape key
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			document.querySelectorAll('.oh-modal:not([hidden])').forEach(function (m) {
				if (m.id === 'oh-viewer-modal') {
					var f = m.querySelector('[data-oh-v-iframe]');
					if (f) f.setAttribute('src', 'about:blank');
				}
				closeModal(m);
			});
		}
	});

	// Inbuilt PDF / DOCX / DOC viewer logic
	var viewerZoom = 100;
	var viewerAppId = 0;

	function setViewerText(modal, key, val) {
		modal.querySelectorAll('[data-oh-v="' + key + '"]').forEach(function (el) {
			el.textContent = val ? String(val) : '—';
		});
	}

	function applyViewerZoom(modal) {
		var paper = modal.querySelector('[data-oh-v-doc-content]');
		var label = modal.querySelector('[data-oh-v-zoom-label]');
		if (paper) paper.style.fontSize = (14 * (viewerZoom / 100)).toFixed(1) + 'px';
		if (label) label.textContent = viewerZoom + '%';
	}

	function openResumeViewer(appId) {
		var modal = document.getElementById('oh-viewer-modal');
		if (!modal) return;

		var loading = modal.querySelector('[data-oh-v-loading]');
		var notice = modal.querySelector('[data-oh-v-notice]');
		var iframe = modal.querySelector('[data-oh-v-iframe]');
		var docWrap = modal.querySelector('[data-oh-v-doc-wrap]');
		var docContent = modal.querySelector('[data-oh-v-doc-content]');
		var errBox = modal.querySelector('[data-oh-v-error]');
		var zoomWrap = modal.querySelector('[data-oh-v-zoom-wrap]');
		var newTabBtn = modal.querySelector('[data-oh-v-newtab]');
		var dlBtn = modal.querySelector('[data-oh-v-download]');
		var statusSel = modal.querySelector('[data-oh-v-status]');

		viewerAppId = parseInt(appId, 10) || 0;
		viewerZoom = 100;
		applyViewerZoom(modal);

		loading.hidden = false;
		notice.hidden = true;
		iframe.hidden = true;
		iframe.setAttribute('src', 'about:blank');
		docWrap.hidden = true;
		docContent.innerHTML = '';
		errBox.hidden = true;
		zoomWrap.hidden = true;
		newTabBtn.hidden = true;
		setViewerText(modal, 'name', 'Loading resume…');
		setViewerText(modal, 'ext', '…');
		openModal(modal);

		var fd = new FormData();
		fd.append('action', 'openhire_preview_resume');
		fd.append('app_id', appId);

		postAjax(fd)
			.then(function (res) {
				loading.hidden = true;
				if (!res.ok) {
					errBox.textContent = res.data.message || 'Unable to load resume preview.';
					errBox.hidden = false;
					return;
				}
				var p = res.data;
				var c = p.candidate || {};
				setViewerText(modal, 'name', c.name || 'Candidate');
				setViewerText(modal, 'job', c.job_title || '');
				setViewerText(modal, 'ext', (p.type || 'file').toUpperCase());
				setViewerText(modal, 'filename', p.filename || '');
				setViewerText(modal, 'size', p.size || '');
				setViewerText(modal, 'email', c.email || '—');
				setViewerText(modal, 'phone', c.phone || '—');
				setViewerText(modal, 'qualification', c.qualification || '—');
				setViewerText(modal, 'experience', c.experience || '—');
				setViewerText(modal, 'current_org', c.current_org || '—');
				setViewerText(modal, 'source', c.source || '—');
				setViewerText(modal, 'submitted', c.submitted || '—');
				setViewerText(modal, 'cover_note', c.cover_note || '—');

				if (dlBtn) dlBtn.setAttribute('href', p.download_url || '#');

				// Populate ATS keyword match breakdown in viewer sidebar
				var m = p.match || {};
				var mPctEl = modal.querySelector('[data-oh-v-match-pct]');
				var mFill = modal.querySelector('[data-oh-v-match-fill]');
				var mExp = modal.querySelector('[data-oh-v-match-exp]');
				var mHitWrap = modal.querySelector('[data-oh-v-matched-wrap]');
				var mHitList = modal.querySelector('[data-oh-v-matched]');
				var mMissWrap = modal.querySelector('[data-oh-v-missing-wrap]');
				var mMissList = modal.querySelector('[data-oh-v-missing]');
				if (mPctEl) mPctEl.textContent = m.has_text ? ((m.score || 0) + '%') : 'No text';
				if (mFill) {
					mFill.style.width = (m.has_text ? (m.score || 0) : 0) + '%';
					mFill.className = 'oh-fill-' + (m.tier || 'low');
				}
				if (mExp) mExp.textContent = m.exp_note || (m.has_text ? '' : 'Scanned/image PDF — no selectable text found.');
				if (mHitList && mHitWrap) {
					mHitList.innerHTML = '';
					(m.matched || []).forEach(function (kw) {
						var chip = document.createElement('span');
						chip.className = 'oh-kw-chip oh-kw-matched';
						chip.textContent = kw;
						mHitList.appendChild(chip);
					});
					mHitWrap.hidden = !(m.matched && m.matched.length);
				}
				if (mMissList && mMissWrap) {
					mMissList.innerHTML = '';
					(m.missing || []).forEach(function (kw) {
						var chip = document.createElement('span');
						chip.className = 'oh-kw-chip oh-kw-missing';
						chip.textContent = kw;
						mMissList.appendChild(chip);
					});
					mMissWrap.hidden = !(m.missing && m.missing.length);
				}
				if (statusSel && c.status) {
					statusSel.value = c.status;
					statusSel.className = 'oh-status-select oh-status-' + c.status;
				}

				if (p.type === 'pdf' && p.inline_url) {
					iframe.setAttribute('src', p.inline_url);
					iframe.hidden = false;
					newTabBtn.setAttribute('href', p.inline_url);
					newTabBtn.hidden = false;
				} else if ((p.type === 'docx' || p.type === 'doc') && p.html) {
					if (p.notice) {
						notice.textContent = p.notice;
						notice.hidden = false;
					}
					docContent.innerHTML = p.html;
					docWrap.hidden = false;
					zoomWrap.hidden = false;
				} else {
					errBox.textContent = p.notice || 'Inline preview is unavailable for this file. Use "Download Copy" to open it.';
					errBox.hidden = false;
				}
			})
			.catch(function () {
				loading.hidden = true;
				errBox.textContent = 'Network error while loading resume preview.';
				errBox.hidden = false;
			});
	}

	var viewerModalEl = document.getElementById('oh-viewer-modal');
	if (viewerModalEl) {
		viewerModalEl.querySelectorAll('[data-oh-v-zoom]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var delta = parseInt(btn.getAttribute('data-oh-v-zoom'), 10) || 0;
				viewerZoom = Math.max(70, Math.min(180, viewerZoom + delta));
				applyViewerZoom(viewerModalEl);
			});
		});

		var viewerStatusSel = viewerModalEl.querySelector('[data-oh-v-status]');
		if (viewerStatusSel) {
			viewerStatusSel.addEventListener('change', function () {
				if (!viewerAppId) return;
				var newStatus = viewerStatusSel.value;
				var fd = new FormData();
				fd.append('action', 'openhire_update_application_status');
				fd.append('app_id', String(viewerAppId));
				fd.append('status', newStatus);
				viewerStatusSel.disabled = true;
				postAjax(fd).then(function (res) {
					viewerStatusSel.disabled = false;
					if (res.ok) {
						viewerStatusSel.className = 'oh-status-select oh-status-' + newStatus;
						// Keep matching row dropdown & overview badge in sync
						var rowSel = document.querySelector('[data-oh-app-status][data-app-id="' + viewerAppId + '"]');
						if (rowSel) {
							rowSel.value = newStatus;
							rowSel.className = 'oh-status-select oh-status-' + newStatus;
						}
						var ovBadge = document.querySelector('[data-oh-overview-badge="' + viewerAppId + '"]');
						if (ovBadge) {
							ovBadge.textContent = newStatus.charAt(0).toUpperCase() + newStatus.slice(1);
							ovBadge.className = 'oh-badge oh-badge-' + newStatus;
						}
						showToast('Status updated to ' + newStatus + '.', 'success');
					} else {
						showToast(res.data.message || 'Could not update status.', 'error');
					}
				});
			});
		}
	}

	// Event-delegated inline job & application status updates (works on AJAX-refreshed rows)
	document.addEventListener('change', function (e) {
		var jobSel = e.target.closest('[data-oh-job-status]');
		if (jobSel) {
			var fd = new FormData();
			fd.append('action', 'openhire_update_job_status');
			fd.append('job_id', jobSel.getAttribute('data-job-id'));
			fd.append('status', jobSel.value);
			jobSel.disabled = true;
			postAjax(fd).then(function (res) {
				jobSel.disabled = false;
				if (res.ok) {
					jobSel.className = 'oh-status-select oh-status-' + jobSel.value;
					showToast('Vacancy status updated.', 'success');
				} else {
					showToast(res.data.message || 'Failed to update status.', 'error');
				}
			});
			return;
		}

		var appSel = e.target.closest('[data-oh-app-status]');
		if (appSel) {
			var appId = appSel.getAttribute('data-app-id');
			var newSt = appSel.value;
			var afd = new FormData();
			afd.append('action', 'openhire_update_application_status');
			afd.append('app_id', appId);
			afd.append('status', newSt);
			appSel.disabled = true;
			postAjax(afd).then(function (res) {
				appSel.disabled = false;
				if (res.ok) {
					appSel.className = 'oh-status-select oh-status-' + newSt;
					var ovBadge = document.querySelector('[data-oh-overview-badge="' + appId + '"]');
					if (ovBadge) {
						ovBadge.textContent = newSt.charAt(0).toUpperCase() + newSt.slice(1);
						ovBadge.className = 'oh-badge oh-badge-' + newSt;
					}
					showToast('Status updated to ' + newSt + '.', 'success');
				} else {
					showToast(res.data.message || 'Failed to update status.', 'error');
				}
			});
		}
	});

	// Live no-reload filtering on Vacancies & Applications tables
	document.querySelectorAll('[data-oh-live-filter]').forEach(function (form) {
		var kind = form.getAttribute('data-oh-live-filter');
		var timer = null;
		var sInput = form.querySelector('[name="s"]');
		var clearBtn = form.querySelector('[data-oh-clear-filters]');

		function syncClearVisibility() {
			if (!clearBtn) return;
			var sVal = sInput ? sInput.value.trim() : '';
			var stVal = (form.querySelector('[name="status"]') || {}).value || '';
			var extraSel = kind === 'jobs' ? form.querySelector('[name="department"]') : form.querySelector('[name="job_id"]');
			var extraVal = extraSel ? extraSel.value : '';
			var ordSel = form.querySelector('[name="orderby"]');
			var ordVal = ordSel ? ordSel.value : 'newest';
			clearBtn.hidden = !(sVal || stVal || (extraVal && extraVal !== '0') || (ordVal && ordVal !== 'newest'));
		}
		syncClearVisibility();

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			refreshTable(kind, true);
		});

		if (sInput) {
			sInput.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(function () {
					refreshTable(kind, true);
				}, 220);
			});
		}

		form.querySelectorAll('select').forEach(function (sel) {
			sel.addEventListener('change', function () {
				refreshTable(kind, true);
			});
		});
	});

	// Job create/edit submit (no reload)
	var jobForm = document.getElementById('oh-job-form');
	if (jobForm) {
		jobForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var msg = jobForm.querySelector('[data-oh-form-message]');
			var submitBtn = jobForm.querySelector('[type="submit"]');
			submitBtn.disabled = true;

			postAjax(new FormData(jobForm))
				.then(function (res) {
					submitBtn.disabled = false;
					if (res.ok) {
						closeModal(document.getElementById('oh-job-modal'));
						refreshTable('jobs', false);
						showToast(res.data.message || 'Vacancy saved.', 'success');
					} else {
						showMessage(msg, res.data.message || 'Could not save vacancy.', 'error');
					}
				})
				.catch(function () {
					showMessage(msg, 'Network error while saving vacancy.', 'error');
					submitBtn.disabled = false;
				});
		});
	}

	// Manual upload submit (no reload)
	var uploadForm = document.getElementById('oh-upload-form');
	if (uploadForm) {
		uploadForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var msg = uploadForm.querySelector('[data-oh-form-message]');
			var fileInput = uploadForm.querySelector('[name="resume"]');
			if (fileInput && fileInput.files && fileInput.files[0]) {
				if (fileInput.files[0].size > cfg.maxBytes) {
					showMessage(msg, 'Resume file must be 5 MB or smaller.', 'error');
					return;
				}
			}

			var submitBtn = uploadForm.querySelector('[type="submit"]');
			submitBtn.disabled = true;

			postAjax(new FormData(uploadForm))
				.then(function (res) {
					submitBtn.disabled = false;
					if (res.ok) {
						uploadForm.reset();
						closeModal(document.getElementById('oh-upload-modal'));
						refreshTable('applications', false);
						showToast(res.data.message || 'Candidate added.', 'success');
					} else {
						showMessage(msg, res.data.message || 'Upload failed.', 'error');
					}
				})
				.catch(function () {
					showMessage(msg, 'Network error while uploading resume.', 'error');
					submitBtn.disabled = false;
				});
		});
	}

	// White-label Branding form (no-reload AJAX save + industry presets + live header preview)
	var brandingForm = document.getElementById('oh-branding-form');
	if (brandingForm) {
		var deptPresets = {
			corporate: {
				departments: 'Operations\nFinance\nSales\nMarketing\nHuman Resources\nAdministration\nSupport\nOther',
				categories: 'Senior\nMid-Level\nJunior / Entry\nManager / Lead\nExecutive\nIntern\nSupport\nOther'
			},
			tech: {
				departments: 'Engineering\nProduct\nDesign\nData / AI\nDevOps\nSales\nMarketing\nCustomer Success\nOperations\nPeople / HR',
				categories: 'Principal / Staff\nSenior\nMid-Level\nJunior\nManager / Lead\nIntern\nContract'
			},
			education: {
				departments: 'Teaching\nAdmissions\nAdministration\nAccounts\nSports & Co-Curricular\nIT & Operations\nOther',
				categories: 'PRT\nTGT\nPGT\nPre-Primary\nCoordinator / HOD\nNon-Teaching\nSupport Staff'
			},
			healthcare: {
				departments: 'Medical / Doctors\nNursing\nPharmacy\nDiagnostics / Lab\nFront Desk\nBilling & Insurance\nAdministration\nSupport',
				categories: 'Consultant / Senior\nResident / Mid-Level\nJunior / Trainee\nHead of Department\nTechnician\nAdministrative\nSupport Staff'
			}
		};

		brandingForm.querySelectorAll('[data-oh-dept-preset]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var p = deptPresets[btn.getAttribute('data-oh-dept-preset')];
				if (!p) return;
				var dEl = brandingForm.querySelector('[data-oh-departments]');
				var cEl = brandingForm.querySelector('[data-oh-categories]');
				if (dEl) dEl.value = p.departments;
				if (cEl) cEl.value = p.categories;
				showToast('Loaded department & level preset — click Save Branding to apply.', 'success');
			});
		});

		brandingForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var saveBtn = brandingForm.querySelector('[type="submit"]');
			if (saveBtn) {
				saveBtn.disabled = true;
				saveBtn.textContent = 'Saving…';
			}
			var fd = new FormData(brandingForm);
			fd.set('action', 'openhire_save_branding_ajax');
			postAjax(fd)
				.then(function (res) {
					if (saveBtn) {
						saveBtn.disabled = false;
						saveBtn.textContent = 'Save Branding';
					}
					if (!res.ok) {
						showToast(res.data.message || 'Could not save branding.', 'error');
						return;
					}
					var b = res.data.branding || {};
					var hApp = document.querySelector('[data-oh-header-app]');
					var hOrg = document.querySelector('[data-oh-header-org]');
					var hLogo = document.querySelector('[data-oh-header-logo]');
					var pBadge = document.querySelector('[data-oh-preview-badge]');
					var pTitle = document.querySelector('[data-oh-preview-title]');
					if (hApp && b.app_name) hApp.textContent = b.app_name.toUpperCase();
					if (hOrg && b.org_name) hOrg.textContent = b.org_name.toUpperCase();
					if (hLogo) {
						if (b.logo_url) {
							hLogo.innerHTML = '';
							var img = document.createElement('img');
							img.src = b.logo_url;
							img.alt = b.app_name || '';
							hLogo.appendChild(img);
						} else {
							hLogo.textContent = b.monogram || 'OH';
						}
					}
					if (pBadge && b.app_name) pBadge.textContent = b.app_name.toUpperCase() + ' · CAREERS';
					if (pTitle && b.careers_title) pTitle.textContent = b.careers_title;
					showToast(res.data.message || 'Branding saved.', 'success');
				})
				.catch(function () {
					if (saveBtn) {
						saveBtn.disabled = false;
						saveBtn.textContent = 'Save Branding';
					}
					showToast('Network error while saving branding.', 'error');
				});
		});
	}

	// Auto-open modal when arriving via quick-action query params
	var params = new URLSearchParams(window.location.search);
	if (params.get('new') === '1') {
		var openJobBtn = document.querySelector('[data-oh-open-job-modal]');
		if (openJobBtn) openJobBtn.click();
	}
	if (params.get('upload') === '1') {
		var openUploadBtn = document.querySelector('[data-oh-open-upload-modal]');
		if (openUploadBtn && !openUploadBtn.disabled) openUploadBtn.click();
	}

	// Appearance & Color Customizer live preview
	var appearanceForm = document.getElementById('oh-appearance-form');
	var previewEl = document.getElementById('oh-appearance-preview');
	var customPanel = document.getElementById('oh-custom-color-panel');
	if (appearanceForm && previewEl) {
		var defaults = {};
		var themeColors = {};
		try {
			defaults = JSON.parse(appearanceForm.getAttribute('data-defaults') || '{}');
			themeColors = JSON.parse(appearanceForm.getAttribute('data-theme-colors') || '{}');
		} catch (err) {}

		function hexToRgba(hex, alpha) {
			if (!/^#[0-9a-fA-F]{6}$/.test(hex)) return 'rgba(15,39,71,' + alpha + ')';
			var r = parseInt(hex.slice(1, 3), 16);
			var g = parseInt(hex.slice(3, 5), 16);
			var b = parseInt(hex.slice(5, 7), 16);
			return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
		}

		function currentMode() {
			var checked = appearanceForm.querySelector('input[name="mode"]:checked');
			return checked ? checked.value : 'theme';
		}

		function getColorValues() {
			if (currentMode() === 'theme') {
				return Object.assign({}, defaults, themeColors);
			}
			var vals = Object.assign({}, defaults);
			appearanceForm.querySelectorAll('[data-oh-color-hex]').forEach(function (inp) {
				var key = inp.getAttribute('data-oh-color-hex');
				if (/^#[0-9a-fA-F]{6}$/.test(inp.value.trim())) {
					vals[key] = inp.value.trim();
				}
			});
			return vals;
		}

		function syncPreview() {
			var mode = currentMode();
			appearanceForm.querySelectorAll('[data-oh-mode-card]').forEach(function (card) {
				card.classList.toggle('is-selected', card.getAttribute('data-oh-mode-card') === mode);
			});
			if (customPanel) {
				customPanel.style.display = mode === 'custom' ? '' : 'none';
			}

			var c = getColorValues();
			var radiusSel = appearanceForm.querySelector('[data-oh-radius-select]');
			var radius = radiusSel ? parseInt(radiusSel.value, 10) || 12 : 12;

			var vars = {
				'--oh-primary': c.primary_color,
				'--oh-primary-dark': c.primary_dark,
				'--oh-button-bg': c.button_bg,
				'--oh-button-hover': c.button_hover,
				'--oh-button-text': c.button_text,
				'--oh-highlight': c.highlight_color,
				'--oh-surface': c.surface_color,
				'--oh-text': c.text_color,
				'--oh-muted': c.muted_color,
				'--oh-border': c.border_color,
				'--oh-primary-soft': hexToRgba(c.primary_color, 0.1),
				'--oh-button-soft': hexToRgba(c.button_bg, 0.1),
				'--oh-highlight-bg': hexToRgba(c.highlight_color, 0.2),
				'--oh-radius': radius + 'px',
				'--oh-radius-sm': Math.max(4, radius - 4) + 'px'
			};

			Object.keys(vars).forEach(function (k) {
				if (vars[k]) previewEl.style.setProperty(k, vars[k]);
			});
		}

		function setColorField(key, hex) {
			if (!/^#[0-9a-fA-F]{6}$/.test(hex)) return;
			var picker = appearanceForm.querySelector('[data-oh-color-picker="' + key + '"]');
			var text = appearanceForm.querySelector('[data-oh-color-hex="' + key + '"]');
			if (picker) picker.value = hex.toLowerCase();
			if (text) text.value = hex.toLowerCase();
		}

		appearanceForm.querySelectorAll('input[name="mode"]').forEach(function (radio) {
			radio.addEventListener('change', syncPreview);
		});

		appearanceForm.querySelectorAll('[data-oh-color-picker]').forEach(function (picker) {
			picker.addEventListener('input', function () {
				var key = picker.getAttribute('data-oh-color-picker');
				var text = appearanceForm.querySelector('[data-oh-color-hex="' + key + '"]');
				if (text) text.value = picker.value;
				syncPreview();
			});
		});

		appearanceForm.querySelectorAll('[data-oh-color-hex]').forEach(function (text) {
			text.addEventListener('input', function () {
				var val = text.value.trim();
				if (/^#[0-9a-fA-F]{6}$/.test(val)) {
					var key = text.getAttribute('data-oh-color-hex');
					var picker = appearanceForm.querySelector('[data-oh-color-picker="' + key + '"]');
					if (picker) picker.value = val;
					syncPreview();
				}
			});
		});

		var radiusSelect = appearanceForm.querySelector('[data-oh-radius-select]');
		if (radiusSelect) radiusSelect.addEventListener('change', syncPreview);

		appearanceForm.querySelectorAll('[data-oh-preset]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var preset;
				try {
					preset = JSON.parse(btn.getAttribute('data-oh-preset') || '{}');
				} catch (err) {
					return;
				}
				var customRadio = appearanceForm.querySelector('input[name="mode"][value="custom"]');
				if (customRadio) customRadio.checked = true;
				Object.keys(preset).forEach(function (k) {
					if (k !== 'label') setColorField(k, preset[k]);
				});
				syncPreview();
			});
		});

		var resetBtn = document.getElementById('oh-reset-colors');
		if (resetBtn) {
			resetBtn.addEventListener('click', function () {
				var customRadio = appearanceForm.querySelector('input[name="mode"][value="custom"]');
				if (customRadio) customRadio.checked = true;
				Object.keys(defaults).forEach(function (k) {
					setColorField(k, defaults[k]);
				});
				if (radiusSelect) radiusSelect.value = defaults.border_radius || '12';
				syncPreview();
			});
		}

		// Save Appearance via AJAX without page reload
		appearanceForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var saveBtn = appearanceForm.querySelector('[type="submit"]');
			if (saveBtn) {
				saveBtn.disabled = true;
				saveBtn.textContent = 'Saving…';
			}
			var fd = new FormData(appearanceForm);
			fd.set('action', 'openhire_save_appearance_ajax');
			postAjax(fd)
				.then(function (res) {
					if (saveBtn) {
						saveBtn.disabled = false;
						saveBtn.textContent = 'Save Appearance';
					}
					if (res.ok) {
						var wrap = document.querySelector('.oh-wrap');
						if (wrap && res.data.admin_style) {
							wrap.setAttribute('style', res.data.admin_style);
						}
						showToast(res.data.message || 'Appearance saved.', 'success');
					} else {
						showToast(res.data.message || 'Could not save appearance.', 'error');
					}
				})
				.catch(function () {
					if (saveBtn) {
						saveBtn.disabled = false;
						saveBtn.textContent = 'Save Appearance';
					}
					showToast('Network error while saving appearance.', 'error');
				});
		});
	}

	// Plugin Updates panel: Check for Updates (no page reload)
	var checkUpdBtn = document.getElementById('oh-check-updates-btn');
	if (checkUpdBtn) {
		checkUpdBtn.addEventListener('click', function () {
			var latestEl = document.getElementById('oh-upd-latest');
			var checkedEl = document.getElementById('oh-upd-checked');
			var statusEl = document.getElementById('oh-upd-status');
			var notesEl = document.getElementById('oh-upd-notes');
			var installBtn = document.getElementById('oh-upd-install-btn');
			var releaseLink = document.getElementById('oh-upd-release-link');

			checkUpdBtn.disabled = true;
			checkUpdBtn.textContent = 'Checking…';

			var fd = new FormData();
			fd.append('action', 'openhire_check_updates');

			postAjax(fd)
				.then(function (res) {
					checkUpdBtn.disabled = false;
					checkUpdBtn.textContent = 'Check for Updates';
					if (!res.ok) {
						showToast(res.data.message || 'Update check failed.', 'error');
						return;
					}
					var s = res.data;
					if (latestEl) latestEl.textContent = s.latest ? 'v' + s.latest : '—';
					if (checkedEl && s.checked_at) checkedEl.textContent = s.checked_at;
					if (statusEl) {
						statusEl.textContent = s.message || '';
						statusEl.className = 'oh-update-message ' + (s.update_available ? 'is-available' : (s.ok ? 'is-current' : 'is-warn'));
					}
					if (notesEl) {
						notesEl.textContent = s.notes || '';
						notesEl.hidden = !s.notes;
					}
					if (releaseLink && s.release_url) {
						releaseLink.setAttribute('href', s.release_url);
					}
					if (installBtn) {
						if (s.upgrade_url) {
							installBtn.setAttribute('href', s.upgrade_url);
							installBtn.hidden = false;
						} else {
							installBtn.hidden = true;
						}
					}
					showToast(s.message || 'Update check complete.', s.update_available ? 'success' : 'success');
				})
				.catch(function () {
					checkUpdBtn.disabled = false;
					checkUpdBtn.textContent = 'Check for Updates';
					showToast('Network error while checking GitHub Releases.', 'error');
				});
		});
	}

	// Bulk Resume Upload Queue & Editable Review Table
	var bulkRoot = document.getElementById('oh-bulk-root');
	if (bulkRoot) {
		var bulkJobs = [];
		try {
			bulkJobs = JSON.parse(bulkRoot.getAttribute('data-jobs') || '[]');
		} catch (err) {}

		var appsUrl = bulkRoot.getAttribute('data-apps-url') || '';
		var defaultJobSel = document.getElementById('oh-bulk-default-job');
		var bulkDrop = document.getElementById('oh-bulk-dropzone');
		var bulkInput = document.getElementById('oh-bulk-files');
		var progressBox = document.getElementById('oh-bulk-progress');
		var progressLabel = document.getElementById('oh-bulk-progress-label');
		var progressCount = document.getElementById('oh-bulk-progress-count');
		var progressBar = document.getElementById('oh-bulk-progress-bar');
		var summaryBox = document.getElementById('oh-bulk-summary');
		var errorBox = document.getElementById('oh-bulk-error-list');
		var reviewWrap = document.getElementById('oh-bulk-review');
		var tbody = document.getElementById('oh-bulk-tbody');
		var checkAll = document.getElementById('oh-bulk-check-all');
		var importBtn = document.getElementById('oh-bulk-import-btn');
		var clearAllBtn = document.getElementById('oh-bulk-clear-all');
		var allowDupsChk = document.getElementById('oh-bulk-allow-dups');

		var allowedBulkExts = ['pdf', 'doc', 'docx'];

		function escAttr(str) {
			return String(str || '')
				.replace(/&/g, '&amp;')
				.replace(/"/g, '&quot;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;');
		}

		function updateImportCount() {
			var selected = tbody.querySelectorAll('tr[data-token] .oh-bulk-row-check:checked').length;
			importBtn.textContent = 'Import Selected (' + selected + ')';
			importBtn.disabled = selected === 0;
			reviewWrap.hidden = tbody.children.length === 0;
		}

		function buildJobOptions(selectedId) {
			var html = '';
			bulkJobs.forEach(function (j) {
				var sel = Number(j.id) === Number(selectedId) ? ' selected' : '';
				html += '<option value="' + escAttr(j.id) + '"' + sel + '>' + escAttr(j.title) + ' (' + escAttr(j.status) + ')</option>';
			});
			return html;
		}

		function addErrorRow(fileName, message) {
			var tr = document.createElement('tr');
			tr.className = 'oh-bulk-row-error';
			tr.innerHTML =
				'<td></td>' +
				'<td class="oh-bulk-file-cell"><div class="oh-bulk-file-name">' + escAttr(fileName) + '</div>' +
				'<div class="oh-bulk-badges"><span class="oh-badge oh-badge-low">Error</span></div></td>' +
				'<td colspan="7" style="color:#b91c1c;font-size:12px;padding-top:14px;">' + escAttr(message) + '</td>' +
				'<td><button type="button" class="oh-btn oh-btn-sm oh-btn-ghost" data-oh-bulk-remove>&times;</button></td>';
			tbody.appendChild(tr);
			updateImportCount();
		}

		function addParsedRow(data) {
			var tr = document.createElement('tr');
			tr.setAttribute('data-token', data.token);

			var confLabel = data.confidence === 'high' ? 'Ready' : (data.confidence === 'medium' ? 'Review' : 'Needs Info');
			var confClass = data.confidence === 'high' ? 'oh-badge-high' : (data.confidence === 'medium' ? 'oh-badge-medium' : 'oh-badge-low');
			var autoChecked = data.applicant_name && data.email && !data.is_duplicate;
			var nameClass = !data.applicant_name ? 'oh-field-missing' : ((data.warnings || []).some(function (w) { return w.indexOf('filename') !== -1; }) ? 'oh-field-warn' : '');
			var emailClass = !data.email ? 'oh-field-missing' : '';
			var dupBadge = data.is_duplicate ? '<span class="oh-badge oh-badge-dup">Duplicate</span>' : '';
			var warnText = (data.warnings || []).length ? '<div class="oh-bulk-warn-text">' + escAttr(data.warnings.join(' · ')) + '</div>' : '';

			tr.innerHTML =
				'<td><input type="checkbox" class="oh-bulk-row-check"' + (autoChecked ? ' checked' : '') + ' aria-label="Import row"></td>' +
				'<td class="oh-bulk-file-cell">' +
					'<div class="oh-bulk-file-name">' + escAttr(data.filename) + '</div>' +
					'<div class="oh-bulk-badges">' +
						'<span class="oh-tag">' + escAttr((data.ext || '').toUpperCase()) + '</span>' +
						'<span class="oh-badge ' + confClass + '">' + confLabel + '</span>' +
						dupBadge +
					'</div>' +
					'<div class="oh-cell-sub">' + escAttr(data.size) + '</div>' +
					warnText +
				'</td>' +
				'<td><select class="oh-select oh-input-wide" data-field="job_id">' + buildJobOptions(data.job_id) + '</select></td>' +
				'<td><input type="text" class="oh-input oh-input-wide ' + nameClass + '" data-field="applicant_name" value="' + escAttr(data.applicant_name) + '" placeholder="Full name"></td>' +
				'<td><input type="email" class="oh-input oh-input-wide ' + emailClass + '" data-field="email" value="' + escAttr(data.email) + '" placeholder="email@example.com"></td>' +
				'<td><input type="tel" class="oh-input" data-field="phone" value="' + escAttr(data.phone) + '" placeholder="Phone"></td>' +
				'<td><input type="text" class="oh-input" data-field="qualification" value="' + escAttr(data.qualification) + '" placeholder="B.Ed., M.Sc."></td>' +
				'<td><input type="text" class="oh-input" data-field="experience_years" value="' + escAttr(data.experience_years) + '" placeholder="e.g. 4 years"></td>' +
				'<td><input type="text" class="oh-input" data-field="current_org" value="' + escAttr(data.current_org) + '" placeholder="School / Org"></td>' +
				'<td><button type="button" class="oh-btn oh-btn-sm oh-btn-danger" data-oh-bulk-remove title="Discard">&times;</button></td>';

			tbody.appendChild(tr);
			updateImportCount();
		}

		function processQueue(fileList) {
			var files = Array.prototype.slice.call(fileList || []);
			if (!files.length) return;

			summaryBox.hidden = true;
			errorBox.hidden = true;
			progressBox.hidden = false;
			bulkInput.disabled = true;

			var total = files.length;
			var idx = 0;

			function next() {
				if (idx >= total) {
					progressLabel.textContent = 'Finished parsing ' + total + ' file(s). Review below and click Import Selected.';
					progressBar.style.width = '100%';
					bulkInput.disabled = false;
					bulkInput.value = '';
					updateImportCount();
					return;
				}

				var file = files[idx];
				var displayIdx = idx + 1;
				progressLabel.textContent = 'Parsing: ' + file.name;
				progressCount.textContent = displayIdx + ' / ' + total;
				progressBar.style.width = Math.round((idx / total) * 100) + '%';
				idx++;

				var ext = file.name.split('.').pop().toLowerCase();
				if (allowedBulkExts.indexOf(ext) === -1) {
					addErrorRow(file.name, 'Unsupported file type. Only PDF, DOC, and DOCX are allowed.');
					next();
					return;
				}
				if (file.size > cfg.maxBytes) {
					addErrorRow(file.name, 'File exceeds 5 MB limit.');
					next();
					return;
				}

				var fd = new FormData();
				fd.append('action', 'openhire_bulk_parse_resume');
				fd.append('default_job_id', defaultJobSel ? defaultJobSel.value : '0');
				fd.append('resume', file);

				postAjax(fd)
					.then(function (res) {
						if (res.ok) {
							addParsedRow(res.data);
						} else {
							addErrorRow(file.name, res.data.message || 'Could not upload/parse file.');
						}
					})
					.catch(function () {
						addErrorRow(file.name, 'Network error while uploading file.');
					})
					.then(function () {
						progressBar.style.width = Math.round((idx / total) * 100) + '%';
						next();
					});
			}

			next();
		}

		function discardToken(token) {
			if (!token) return;
			var fd = new FormData();
			fd.append('action', 'openhire_bulk_discard_staged');
			fd.append('token', token);
			postAjax(fd);
		}

		bulkInput.addEventListener('change', function () {
			processQueue(bulkInput.files);
		});

		if (bulkDrop) {
			['dragenter', 'dragover'].forEach(function (evt) {
				bulkDrop.addEventListener(evt, function () {
					bulkDrop.classList.add('is-dragover');
				});
			});
			['dragleave', 'drop'].forEach(function (evt) {
				bulkDrop.addEventListener(evt, function () {
					bulkDrop.classList.remove('is-dragover');
				});
			});
		}

		tbody.addEventListener('change', function (e) {
			if (e.target.classList.contains('oh-bulk-row-check')) {
				updateImportCount();
			}
		});

		tbody.addEventListener('input', function (e) {
			if (e.target.classList.contains('oh-field-missing') && e.target.value.trim()) {
				e.target.classList.remove('oh-field-missing');
			}
		});

		tbody.addEventListener('click', function (e) {
			var rem = e.target.closest('[data-oh-bulk-remove]');
			if (!rem) return;
			var row = rem.closest('tr');
			if (!row) return;
			discardToken(row.getAttribute('data-token'));
			row.remove();
			updateImportCount();
		});

		if (checkAll) {
			checkAll.addEventListener('change', function () {
				tbody.querySelectorAll('.oh-bulk-row-check').forEach(function (chk) {
					chk.checked = checkAll.checked;
				});
				updateImportCount();
			});
		}

		if (clearAllBtn) {
			clearAllBtn.addEventListener('click', function () {
				if (!window.confirm('Discard all staged rows that have not been imported yet?')) return;
				tbody.querySelectorAll('tr[data-token]').forEach(function (row) {
					discardToken(row.getAttribute('data-token'));
				});
				tbody.innerHTML = '';
				updateImportCount();
			});
		}

		if (importBtn) {
			importBtn.addEventListener('click', function () {
				var rows = [];
				var checkedRows = [];

				tbody.querySelectorAll('tr[data-token]').forEach(function (row) {
					var chk = row.querySelector('.oh-bulk-row-check');
					if (!chk || !chk.checked) return;
					checkedRows.push(row);
					rows.push({
						token: row.getAttribute('data-token'),
						job_id: row.querySelector('[data-field="job_id"]').value,
						applicant_name: row.querySelector('[data-field="applicant_name"]').value.trim(),
						email: row.querySelector('[data-field="email"]').value.trim(),
						phone: row.querySelector('[data-field="phone"]').value.trim(),
						qualification: row.querySelector('[data-field="qualification"]').value.trim(),
						experience_years: row.querySelector('[data-field="experience_years"]').value.trim(),
						current_org: row.querySelector('[data-field="current_org"]').value.trim()
					});
				});

				if (!rows.length) return;
				importBtn.disabled = true;
				importBtn.textContent = 'Importing…';
				summaryBox.hidden = true;
				errorBox.hidden = true;

				var fd = new FormData();
				fd.append('action', 'openhire_bulk_import_applications');
				fd.append('rows', JSON.stringify(rows));
				if (allowDupsChk && allowDupsChk.checked) {
					fd.append('allow_duplicates', '1');
				}

				postAjax(fd)
					.then(function (res) {
						if (!res.ok) {
							errorBox.textContent = res.data.message || 'Bulk import failed.';
							errorBox.hidden = false;
							updateImportCount();
							return;
						}

						var failedTokens = res.data.failed_tokens || [];
						checkedRows.forEach(function (row) {
							var tok = row.getAttribute('data-token');
							if (failedTokens.indexOf(tok) === -1) {
								row.remove();
							}
						});

						summaryBox.innerHTML = escAttr(res.data.message) + ' <a href="' + escAttr(appsUrl) + '" style="margin-left:8px;color:inherit;text-decoration:underline;">View Applications &rarr;</a>';
						summaryBox.hidden = false;

						if (res.data.errors && res.data.errors.length) {
							errorBox.textContent = res.data.errors.join(' | ');
							errorBox.hidden = false;
						}
						updateImportCount();
					})
					.catch(function () {
						errorBox.textContent = 'Network error during import.';
						errorBox.hidden = false;
						updateImportCount();
					});
			});
		}
	}
})();
