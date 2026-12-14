(() => {
  const initialize = () => {
    // Action results arrive as one-time query arguments: drop them once shown, so a refresh does not repeat the message.
    const url = new URL(window.location.href);
    const results = ['b2b_registration', 'field_result', 'meeting_result'].filter(name => url.searchParams.has(name));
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

      app.querySelectorAll('.ee-auth-form input[data-key="user_password"]').forEach(input => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ee-password-toggle';
        button.textContent = labels.eeShow;
        button.setAttribute('aria-controls', input.id);
        button.setAttribute('aria-label', labels.eeShowPassword);
        button.setAttribute('aria-pressed', 'false');
        button.addEventListener('click', () => {
          const show = input.type === 'password';
          input.type = show ? 'text' : 'password';
          button.textContent = show ? labels.eeHide : labels.eeShow;
          button.setAttribute('aria-label', show ? labels.eeHidePassword : labels.eeShowPassword);
          button.setAttribute('aria-pressed', String(show));
        });
        input.after(button);
      });

      app.querySelectorAll('form[data-ee-confirm]').forEach(form => {
        form.addEventListener('submit', event => {
          if (!window.confirm(form.dataset.eeConfirm)) event.preventDefault();
        });
      });

      app.querySelectorAll('[data-ee-tabs]').forEach(group => {
        const tabs = [...group.querySelectorAll('[role="tab"]')];
        const panels = [...group.querySelectorAll('[role="tabpanel"]')];
        const activate = (tab, updateHash = false) => {
          tabs.forEach(item => {
            const selected = item === tab;
            item.setAttribute('aria-selected', String(selected));
            item.tabIndex = selected ? 0 : -1;
          });
          panels.forEach(panel => { panel.hidden = panel.id !== tab.getAttribute('aria-controls'); });
          if (updateHash) history.replaceState(history.state, '', `#${tab.getAttribute('aria-controls')}`);
        };
        const fromHash = tabs.find(tab => `#${tab.getAttribute('aria-controls')}` === location.hash);
        activate(fromHash || tabs[0]);
        window.addEventListener('hashchange', () => {
          const tab = tabs.find(item => `#${item.getAttribute('aria-controls')}` === location.hash);
          if (tab) activate(tab);
        });
        tabs.forEach((tab, index) => {
          tab.addEventListener('click', () => activate(tab, true));
          tab.addEventListener('keydown', event => {
            let next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (next !== undefined) { event.preventDefault(); activate(tabs[next], true); tabs[next].focus(); }
          });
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
    if (picker) {
      picker.hidden = false;
      days.forEach(day => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'ee-meeting-day-button';
        button.textContent = day.dataset.label; button.dataset.day = day.dataset.day;
        button.addEventListener('click', () => { selectedDay = day.dataset.day; const checked = form.querySelector('[name="slot"]:checked'); if (checked && checked.closest('[data-day]').dataset.day !== selectedDay) checked.checked = false; updateDays(); update(); });
        picker.append(button);
      });
      updateDays();
    }
    const update = () => {
      const type = form.querySelector('[name="type"]:checked')?.value;
      groups.forEach(group => {
        const active = group.dataset.meetingPanel === type; group.hidden = !active;
        group.querySelectorAll('input, select').forEach(input => { input.disabled = !active; input.required = active; });
      });
      summaryType.textContent = type === 'online' ? form.dataset.onlineLabel : form.dataset.personLabel;
      form.querySelectorAll('.ee-meeting-slot').forEach(label => { label.querySelector('small').textContent = label.querySelector('input').checked ? form.dataset.selectedLabel : form.dataset.freeLabel; });
      const slot = form.querySelector('[name="slot"]:checked');
      const date = form.querySelector('[name="date"]')?.value, time = form.querySelector('[name="time"]')?.value;
      summaryWhen.textContent = type === 'online' ? (date && time ? `${date}, ${time} · ${form.dataset.timezoneLabel}` : form.dataset.chooseOnline) : (slot?.dataset.summary || form.dataset.chooseSlot);
    };
    form.addEventListener('change', update);
    const message = form.querySelector('[name="message"]');
    message.addEventListener('input', () => { form.querySelector('[data-message-count]').textContent = `${[...message.value].length} / 500`; });
    form.addEventListener('submit', () => { if (form.checkValidity()) { const button = form.querySelector('[type="submit"]'); button.disabled = true; button.setAttribute('aria-busy', 'true'); } });
    window.addEventListener('pageshow', () => { const button = form.querySelector('[type="submit"]'); button.disabled = false; button.removeAttribute('aria-busy'); });
    update();
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
