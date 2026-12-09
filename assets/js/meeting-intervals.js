(() => {
  const root = document.querySelector('[data-meeting-settings]');
  if (!root) return;
  const rows = root.querySelector('[data-meeting-intervals]');
  const toggle = document.querySelector('[name="meetings_in_person"]');
  let previewTimer, previewRequest;
  const requestPreview = () => {
    clearTimeout(previewTimer);
    previewRequest?.abort();
    previewTimer = setTimeout(async () => {
      previewRequest = new AbortController();
      const data = new FormData(root.closest('form'));
      data.set('action', 'b2b_meeting_preview'); data.set('event_id', root.dataset.eventId); data.set('nonce', root.dataset.previewNonce);
      try {
        const response = await fetch(root.dataset.previewUrl, {method: 'POST', body: data, signal: previewRequest.signal});
        const result = await response.json();
        if (!result.success) return;
        rows.querySelectorAll('[data-interval-row]').forEach((row, i) => {
          const preview = result.data.previews[i]; if (!preview) return;
          row.querySelector('[data-interval-preview]').textContent = preview.text;
          row.querySelector('[data-interval-preview]').classList.toggle('b2b-field-error', preview.error);
          row.querySelectorAll('input').forEach(input => input.setAttribute('aria-invalid', String(preview.error)));
        });
        document.querySelector('[data-outside-meetings]').textContent = result.data.outside;
      } catch (error) { if (error.name !== 'AbortError') document.querySelector('[data-outside-meetings]').textContent = root.dataset.previewUnavailable; }
    }, 250);
  };
  const update = () => {
    root.hidden = !toggle.checked;
    rows.querySelectorAll('[data-interval-row]').forEach((row, i) => {
      row.querySelectorAll('[data-interval-field]').forEach(input => { input.name = `meeting_intervals[${i}][${input.dataset.intervalField}]`; });
    });
    requestPreview();
  };
  const add = (day = '') => {
    const fragment = root.querySelector('[data-interval-template]').content.cloneNode(true);
    fragment.querySelector('[data-interval-field="date"]').value = day;
    rows.append(fragment); update();
    rows.lastElementChild.querySelector('input').focus();
  };
  root.querySelector('[data-add-interval]').addEventListener('click', () => add(document.querySelector('#start_date').value));
  rows.addEventListener('click', event => { if (event.target.closest('[data-remove-interval]')) { event.target.closest('[data-interval-row]').remove(); update(); } });
  rows.addEventListener('input', update);
  toggle.addEventListener('change', update);
  const days = () => {
    const container = root.querySelector('[data-meeting-add-days]'); container.replaceChildren();
    const start = document.querySelector('#start_date').value, end = document.querySelector('#end_date').value;
    if (!start || !end || start > end) return;
    const cursor = new Date(`${start}T12:00:00Z`);
    for (let count = 0; count < 366 && cursor.toISOString().slice(0, 10) <= end; count++, cursor.setUTCDate(cursor.getUTCDate() + 1)) {
      const date = cursor.toISOString().slice(0, 10);
      const button = document.createElement('button'); button.type = 'button'; button.className = 'button';
      button.textContent = `${root.dataset.addLabel} · ${date}`; button.addEventListener('click', () => add(date)); container.append(button, ' ');
    }
  };
  ['start_date', 'end_date', 'start_time', 'end_time'].forEach(id => document.getElementById(id).addEventListener('input', () => { days(); update(); }));
  days(); update();
})();
