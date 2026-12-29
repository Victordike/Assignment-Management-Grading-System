/**
 * Periodic & manual draft auto-saver for Student Assignment Workspace (SRS Section 9.2).
 * Note: Drafts are NOT final submissions. Deadline is strictly enforced server-side.
 */
(function () {
  document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('assignment-work-form');
    if (!form) return;

    var saveUrl = form.getAttribute('data-autosave-url');
    var csrf = form.getAttribute('data-csrf');
    var intervalSec = parseInt(form.getAttribute('data-autosave-interval') || '30', 10);
    var statusEl = document.getElementById('draft-save-status');
    var manualBtn = document.getElementById('btn-save-draft');

    if (!saveUrl || form.getAttribute('data-readonly') === '1') return;

    var dirty = false;
    var saving = false;

    function setStatus(text, tone) {
      if (!statusEl) return;
      statusEl.textContent = text;
      statusEl.className = 'text-xs font-medium ' + (
        tone === 'error' ? 'text-[#DC2626]' :
        tone === 'success' ? 'text-[#16A34A]' :
        'text-[#52627A] dark:text-[#B8C7DC]'
      );
    }

    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('change', function () { dirty = true; });

    function performSave(isManual) {
      if (saving) return;
      if (!isManual && !dirty) return;
      saving = true;
      setStatus('Saving draft…', 'info');

      var fd = new FormData(form);
      // Skip binary file uploads during background autosave (files save on explicit save/submit)
      if (!isManual) {
        Array.from(fd.keys()).forEach(function (k) {
          if (k.startsWith('answer_file_')) fd.delete(k);
        });
      }

      fetch(saveUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf || '' },
        body: fd
      })
        .then(function (res) { return res.json().then(function (j) { return { ok: res.ok, data: j }; }); })
        .then(function (result) {
          saving = false;
          if (result.ok && result.data && result.data.ok) {
            dirty = false;
            setStatus('Draft saved at ' + result.data.saved_at_display + ' (not yet submitted)', 'success');
          } else {
            setStatus((result.data && result.data.error) || 'Could not save draft.', 'error');
            if (result.data && result.data.deadline_passed) {
              setTimeout(function () { window.location.reload(); }, 1800);
            }
          }
        })
        .catch(function () {
          saving = false;
          setStatus('Network error while saving draft. Your changes remain on screen.', 'error');
        });
    }

    if (manualBtn) {
      manualBtn.addEventListener('click', function () { performSave(true); });
    }

    if (intervalSec >= 10) {
      setInterval(function () { performSave(false); }, intervalSec * 1000);
    }

    window.addEventListener('beforeunload', function (ev) {
      if (dirty && !form.dataset.submitting) {
        ev.preventDefault();
        ev.returnValue = '';
      }
    });
  });
})();
