(function () {
	'use strict';

	if (typeof window.openHirePublic === 'undefined') {
		return;
	}

	var cfg = window.openHirePublic;
	var allowedExts = ['pdf', 'doc', 'docx'];

	document.querySelectorAll('[data-oh-portal]').forEach(function (portal) {
		var searchInput = portal.querySelector('[data-oh-search]');
		var pills = portal.querySelectorAll('[data-oh-filter]');
		var cards = portal.querySelectorAll('[data-oh-job-card]');
		var noResults = portal.querySelector('[data-oh-no-results]');
		var modal = portal.querySelector('[data-oh-modal]');
		var form = portal.querySelector('[data-oh-apply-form]');
		var msgEl = portal.querySelector('[data-oh-form-message]');
		var submitBtn = portal.querySelector('[data-oh-submit-btn]');
		var dropzone = portal.querySelector('[data-oh-dropzone]');
		var fileInput = portal.querySelector('[data-oh-file-input]');
		var fileLabel = portal.querySelector('[data-oh-file-label]');
		var activeDept = 'all';

		function applyFilters() {
			var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
			var visible = 0;
			cards.forEach(function (card) {
				var deptMatch = activeDept === 'all' || card.getAttribute('data-dept') === activeDept;
				var searchMatch = !q || (card.getAttribute('data-search') || '').indexOf(q) !== -1;
				var show = deptMatch && searchMatch;
				card.hidden = !show;
				if (show) visible++;
			});
			if (noResults) noResults.hidden = visible > 0;
		}

		function showMessage(text, type) {
			if (!msgEl) return;
			msgEl.textContent = text;
			msgEl.className = 'oh-form-message ' + (type === 'success' ? 'is-success' : 'is-error');
			msgEl.hidden = false;
		}

		function updateFileLabel(file) {
			if (!fileLabel) return;
			if (!file) {
				fileLabel.innerHTML = '<strong>Click to select</strong> or drag and drop your resume here';
				return;
			}
			var mb = (file.size / (1024 * 1024)).toFixed(2);
			fileLabel.textContent = 'Selected: ' + file.name + ' (' + mb + ' MB)';
		}

		function validateFile(file) {
			if (!file) return 'Please upload your resume (PDF, DOC, or DOCX).';
			var parts = file.name.split('.');
			var ext = parts.length > 1 ? parts.pop().toLowerCase() : '';
			if (allowedExts.indexOf(ext) === -1) {
				return 'Only PDF, DOC, and DOCX files are allowed.';
			}
			if (file.size > cfg.maxBytes) {
				return 'Resume file must be 5 MB or smaller.';
			}
			return '';
		}

		function openModal(btn) {
			if (!modal || !form) return;
			form.reset();
			if (msgEl) msgEl.hidden = true;
			if (submitBtn) submitBtn.disabled = false;
			updateFileLabel(null);

			form.querySelector('[data-oh-field-job-id]').value = btn.getAttribute('data-job-id') || '';
			modal.querySelector('[data-oh-modal-title]').textContent = btn.getAttribute('data-job-title') || 'Apply for Role';
			modal.querySelector('[data-oh-modal-meta]').textContent = btn.getAttribute('data-job-meta') || '';

			var desc = btn.getAttribute('data-job-desc') || '';
			var descEl = modal.querySelector('[data-oh-modal-desc]');
			descEl.textContent = desc;
			descEl.hidden = !desc;

			var qual = btn.getAttribute('data-job-qual') || '';
			var qualEl = modal.querySelector('[data-oh-modal-qual]');
			qualEl.textContent = qual ? 'Qualification: ' + qual : '';
			qualEl.hidden = !qual;

			modal.hidden = false;
			document.body.style.overflow = 'hidden';
		}

		function closeModal() {
			if (!modal) return;
			modal.hidden = true;
			document.body.style.overflow = '';
		}

		if (searchInput) {
			searchInput.addEventListener('input', applyFilters);
		}

		pills.forEach(function (pill) {
			pill.addEventListener('click', function () {
				pills.forEach(function (p) {
					p.classList.remove('is-active');
				});
				pill.classList.add('is-active');
				activeDept = pill.getAttribute('data-oh-filter') || 'all';
				applyFilters();
			});
		});

		portal.addEventListener('click', function (e) {
			var applyBtn = e.target.closest('[data-oh-apply]');
			if (applyBtn) {
				openModal(applyBtn);
				return;
			}
			if (e.target.closest('[data-oh-close-modal]')) {
				closeModal();
			}
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && modal && !modal.hidden) {
				closeModal();
			}
		});

		if (fileInput) {
			fileInput.addEventListener('change', function () {
				var file = fileInput.files && fileInput.files[0];
				if (!file) {
					updateFileLabel(null);
					return;
				}
				var err = validateFile(file);
				if (err) {
					showMessage(err, 'error');
					fileInput.value = '';
					updateFileLabel(null);
				} else {
					if (msgEl) msgEl.hidden = true;
					updateFileLabel(file);
				}
			});
		}

		if (dropzone) {
			['dragenter', 'dragover'].forEach(function (evt) {
				dropzone.addEventListener(evt, function () {
					dropzone.classList.add('is-dragover');
				});
			});
			['dragleave', 'drop'].forEach(function (evt) {
				dropzone.addEventListener(evt, function () {
					dropzone.classList.remove('is-dragover');
				});
			});
		}

		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				var name = form.querySelector('[name="applicant_name"]').value.trim();
				var email = form.querySelector('[name="email"]').value.trim();
				var phone = form.querySelector('[name="phone"]').value.trim();
				var file = fileInput && fileInput.files && fileInput.files[0];

				if (!name) return showMessage('Please enter your full name.', 'error');
				if (!email || email.indexOf('@') === -1) return showMessage('Please enter a valid email address.', 'error');
				if (!phone) return showMessage('Please enter your phone number.', 'error');

				var fileErr = validateFile(file);
				if (fileErr) return showMessage(fileErr, 'error');

				var fd = new FormData(form);
				fd.append('nonce', cfg.nonce);

				if (submitBtn) {
					submitBtn.disabled = true;
					submitBtn.textContent = 'Submitting...';
				}

				fetch(cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: fd
				})
					.then(function (res) {
						return res.json().then(function (json) {
							return { ok: res.ok && json.success, data: json.data || {} };
						});
					})
					.then(function (res) {
						if (res.ok) {
							showMessage(res.data.message || 'Application submitted successfully!', 'success');
							form.reset();
							updateFileLabel(null);
							if (submitBtn) {
								submitBtn.textContent = 'Submitted';
							}
							setTimeout(closeModal, 1800);
						} else {
							showMessage(res.data.message || 'Could not submit application. Please try again.', 'error');
							if (submitBtn) {
								submitBtn.disabled = false;
								submitBtn.textContent = 'Submit Application';
							}
						}
					})
					.catch(function () {
						showMessage('Network error while submitting application. Please try again.', 'error');
						if (submitBtn) {
							submitBtn.disabled = false;
							submitBtn.textContent = 'Submit Application';
						}
					});
			});
		}
	});
})();
