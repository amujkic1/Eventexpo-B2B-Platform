(() => {
  const initialize = () => {
    // Action results arrive as one-time query arguments: drop them once shown, so a refresh does not repeat the message.
    const url = new URL(window.location.href);
    const results = ['b2b_registration', 'meeting_result'].filter(name => url.searchParams.has(name));
    if (results.length) {
      results.forEach(name => url.searchParams.delete(name));
      history.replaceState(history.state, '', url);
    }

    document.querySelectorAll('.ee-app').forEach(app => {
      app.classList.add('ee-enhanced');
      const labels = app.dataset;
      app.querySelector('[data-ee-error-summary]')?.focus();
      app.querySelector('[data-ee-menu]')?.addEventListener('click', event => {
        const button = event.currentTarget;
        const open = button.getAttribute('aria-expanded') !== 'true';
        button.setAttribute('aria-expanded', String(open));
        app.classList.toggle('ee-menu-open', open);
      });

      // Eye icon (Lucide eye / eye-off); the accessible name says what a press does.
      const eyeIcon = hidden => '<svg class="ee-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        + (hidden
          ? '<path d="M10.73 5.08A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a13.2 13.2 0 0 1-1.67 2.68M6.61 6.61A13.5 13.5 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.39-1.61M9.88 9.88a3 3 0 1 0 4.24 4.24M2 2l20 20"/>'
          : '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>')
        + '</svg>';
      app.querySelectorAll('.ee-auth-form input[data-key="user_password"]').forEach(input => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ee-password-toggle';
        button.innerHTML = eyeIcon(false);
        button.setAttribute('aria-controls', input.id);
        button.setAttribute('aria-label', labels.eeShowPassword);
        button.setAttribute('aria-pressed', 'false');
        button.addEventListener('click', () => {
          const show = input.type === 'password';
          input.type = show ? 'text' : 'password';
          button.innerHTML = eyeIcon(show);
          button.setAttribute('aria-label', show ? labels.eeHidePassword : labels.eeShowPassword);
          button.setAttribute('aria-pressed', String(show));
        });
        input.after(button);
      });

      // Login: "Forgot password?" sits beside the Password label instead of under the button.
      const forgot = app.querySelector('.ee-login-form .um-col-alt-b a.um-link-alt');
      const passwordLabel = app.querySelector('.ee-login-form .um-field-user_password .um-field-label');
      if (forgot && passwordLabel) {
        passwordLabel.classList.add('ee-login-password-label');
        passwordLabel.querySelector('.um-clear')?.before(forgot);
        forgot.closest('form')?.querySelector('.um-col-alt-b')?.setAttribute('hidden', '');
      }

      app.querySelectorAll('form[data-ee-confirm]').forEach(form => {
        form.addEventListener('submit', event => {
          if (!window.confirm(form.dataset.eeConfirm)) event.preventDefault();
        });
      });

      app.querySelector('[data-ee-logo-input]')?.addEventListener('change', event => {
        const file = event.target.files[0];
        const preview = app.querySelector('[data-ee-logo-preview]');
        if (!file || !file.type.startsWith('image/') || !preview) return;
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.alt = labels.eeLogo;
        image.onload = () => URL.revokeObjectURL(url);
        image.onerror = () => URL.revokeObjectURL(url);
        image.src = url;
        preview.replaceChildren(image);
      });
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})();

// Native radio controls remain usable without JavaScript; enhancement adds day selection and a live summary.
(() => {
  const init = () => document.querySelectorAll('[data-ee-meeting-request]').forEach(form => {
    const groups = [...form.querySelectorAll('[data-meeting-panel]')];
    const summaryType = form.querySelector('[data-meeting-type-summary]');
    const summaryWhen = form.querySelector('[data-meeting-when]');
    const days = [...form.querySelectorAll('[data-day]')];
    const picker = form.querySelector('[data-meeting-days]');
    const selectedSlot = form.querySelector('[name="slot"]:checked');
    let selectedDay = selectedSlot?.closest('[data-day]')?.dataset.day || days[0]?.dataset.day;
    const updateDays = () => {
      days.forEach(day => { day.hidden = day.dataset.day !== selectedDay; });
      picker?.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.day === selectedDay)));
    };
    if (picker && days.length > 1) {
      picker.hidden = false;
      days.forEach(day => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'ee-meeting-day-button';
        button.textContent = day.dataset.label; button.dataset.day = day.dataset.day;
        button.addEventListener('click', () => { selectedDay = day.dataset.day; const checked = form.querySelector('[name="slot"]:checked'); if (checked && checked.closest('[data-day]').dataset.day !== selectedDay) checked.checked = false; updateDays(); update(); });
        picker.append(button);
      });
      updateDays();
    }
    const hint = form.querySelector('[data-meeting-hint]');
    const submit = form.querySelector('[type="submit"]');
    const update = () => {
      const type = form.querySelector('[name="type"]:checked')?.value;
      groups.forEach(group => {
        const active = group.dataset.meetingPanel === type; group.hidden = !active;
        group.querySelectorAll('input, select').forEach(input => { input.disabled = !active; input.required = active; });
      });
      summaryType.textContent = type === 'online' ? form.dataset.onlineLabel : form.dataset.personLabel;
      const slot = form.querySelector('[name="slot"]:checked');
      const dateInput = form.querySelector('[name="date"]'), date = dateInput?.dataset.eeLabel || dateInput?.value, time = form.querySelector('[name="time"]')?.value;
      const when = type === 'online' ? (date && time ? `${date} · ${time} · ${form.dataset.timezoneLabel}` : '') : (slot?.dataset.summary || '');
      summaryWhen.textContent = when || form.dataset.emptyLabel;
      summaryWhen.classList.toggle('is-empty', !when);
      if (submit.getAttribute('aria-busy') !== 'true') submit.disabled = !when;
      hint.hidden = !!when;
      hint.textContent = type === 'online' ? form.dataset.hintOnline : form.dataset.hintSlot;
    };
    form.addEventListener('change', update);
    const message = form.querySelector('[name="message"]');
    message.addEventListener('input', () => { form.querySelector('[data-message-count]').textContent = `${[...message.value].length} / 500`; });
    form.addEventListener('submit', () => { if (form.checkValidity()) { submit.disabled = true; submit.setAttribute('aria-busy', 'true'); } });
    window.addEventListener('pageshow', () => { submit.removeAttribute('aria-busy'); update(); });
    update();
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
