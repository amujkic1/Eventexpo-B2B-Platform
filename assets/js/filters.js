/**
 * Form controls: a styled dropdown for select[data-ee-select], a date range picker for fieldsets
 * marked [data-ee-daterange] and a single-date picker for input[type=date][data-ee-date]. They
 * enhance the native fields, which stay in the form (hidden) and keep the submitted values;
 * without JavaScript the native controls are used as before.
 */
(() => {
  // English pages use day-first dates like the rest of the site (20 December 2026).
  const lang = (document.documentElement.lang || '').replace(/^en(-US)?$/i, 'en-GB') || undefined;
  const pad = n => String(n).padStart(2, '0');
  const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const parse = value => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
  };
  const sameDay = (a, b) => a && b && a.getTime() === b.getTime();
  const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
  const addMonths = (d, n) => new Date(d.getFullYear(), d.getMonth() + n, 1);
  const icon = paths => `<svg class="ee-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
  const ICONS = {
    chevron: '<path d="m6 9 6 6 6-6"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    left: '<path d="m15 18-6-6 6-6"/>',
    right: '<path d="m9 18 6-6-6-6"/>',
    x: '<path d="M18 6 6 18M6 6l12 12"/>',
  };
  let uid = 0;
  const nextId = prefix => `ee-${prefix}-${++uid}`;
  // One open popup at a time; a click elsewhere closes it.
  let openPopup = null;
  document.addEventListener('pointerdown', event => {
    if (openPopup && !openPopup.root.contains(event.target)) openPopup.close(false);
  });

  /*
   * Put a control's wrapper where the native field is. A wrapping <label> becomes the wrapper
   * (a label around the popup would re-click the button on every click inside it); its text
   * becomes the caption span. A separate <label for> stays where it is and focuses the button.
   */
  const mount = (field, className, focusTarget) => {
    const root = document.createElement('div');
    const wrap = field.parentElement.tagName === 'LABEL' ? field.parentElement : null;
    let caption = null;
    if (wrap) {
      root.className = `${wrap.className ? wrap.className + ' ' : ''}${className}`;
      caption = wrap.querySelector(':scope > span');
      if (!caption) {
        caption = document.createElement('span');
        Array.from(wrap.childNodes).filter(node => node !== field).forEach(node => caption.append(node));
      }
      wrap.replaceWith(root);
      root.append(caption);
    } else {
      root.className = className;
      caption = field.labels?.[0] || null;
      field.before(root);
      caption?.addEventListener('click', event => { event.preventDefault(); focusTarget().focus(); });
    }
    if (caption) caption.id = caption.id || nextId('label');
    field.hidden = true;
    field.tabIndex = -1;
    root.append(field);
    return { root, caption };
  };
  let focusing = false;
  // A hidden required field cannot show the browser's message, so show it under the control.
  const validate = (fields, root, button) => {
    const error = document.createElement('p');
    error.className = 'ee-control-error';
    error.id = nextId('error');
    error.hidden = true;
    root.append(error);
    fields.forEach(field => field.addEventListener('invalid', event => {
      event.preventDefault();
      error.textContent = field.validationMessage;
      error.hidden = false;
      root.classList.add('is-invalid');
      button.setAttribute('aria-invalid', 'true');
      button.setAttribute('aria-describedby', error.id);
      // Invalid events fire for every field in one go; focus only the first.
      if (!focusing) { focusing = true; button.focus(); setTimeout(() => { focusing = false; }); }
    }));
    return () => {
      error.hidden = true;
      root.classList.remove('is-invalid');
      button.removeAttribute('aria-invalid');
      button.removeAttribute('aria-describedby');
    };
  };

  /* Dropdown: a button and a listbox in place of the native select. */
  const enhanceSelect = select => {
    let button = null;
    const { root, caption } = mount(select, 'ee-select', () => button);

    button = document.createElement('button');
    button.type = 'button';
    button.className = 'ee-select-button';
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    const value = document.createElement('span');
    value.className = 'ee-select-value';
    value.id = nextId('select-value');
    button.append(value);
    button.insertAdjacentHTML('beforeend', icon(ICONS.chevron));
    if (caption) button.setAttribute('aria-labelledby', `${caption.id} ${value.id}`);

    const list = document.createElement('ul');
    list.className = 'ee-select-list';
    list.setAttribute('role', 'listbox');
    list.tabIndex = -1;
    list.hidden = true;
    if (caption) list.setAttribute('aria-labelledby', caption.id);
    const options = Array.from(select.options).map((option, index) => {
      const item = document.createElement('li');
      item.id = nextId('option');
      item.setAttribute('role', 'option');
      item.dataset.index = String(index);
      item.textContent = option.textContent;
      item.insertAdjacentHTML('beforeend', icon(ICONS.check));
      list.append(item);
      return item;
    });
    root.append(button, list);

    const clearError = validate([select], root, button);
    let active = select.selectedIndex;
    const sync = () => {
      value.textContent = select.options[select.selectedIndex]?.textContent || '';
      options.forEach((item, index) => item.setAttribute('aria-selected', String(index === select.selectedIndex)));
    };
    const setActive = index => {
      active = Math.max(0, Math.min(options.length - 1, index));
      options.forEach((item, i) => item.classList.toggle('is-active', i === active));
      list.setAttribute('aria-activedescendant', options[active].id);
      options[active].scrollIntoView({ block: 'nearest' });
    };
    const popup = {
      root,
      open() {
        if (openPopup && openPopup !== popup) openPopup.close(false);
        openPopup = popup;
        list.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        root.classList.add('is-open');
        setActive(select.selectedIndex);
        list.focus();
      },
      close(focusButton = true) {
        if (openPopup === popup) openPopup = null;
        list.hidden = true;
        button.setAttribute('aria-expanded', 'false');
        root.classList.remove('is-open');
        if (focusButton) button.focus();
      },
    };
    const choose = index => {
      if (select.selectedIndex !== index) {
        select.selectedIndex = index;
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
      clearError();
      sync();
      popup.close();
    };
    button.addEventListener('click', () => (list.hidden ? popup.open() : popup.close()));
    button.addEventListener('keydown', event => {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) { event.preventDefault(); popup.open(); }
    });
    list.addEventListener('click', event => {
      const item = event.target.closest('[role="option"]');
      if (item) choose(+item.dataset.index);
    });
    list.addEventListener('pointermove', event => {
      const item = event.target.closest('[role="option"]');
      if (item) setActive(+item.dataset.index);
    });
    let typed = '';
    let typedAt = 0;
    list.addEventListener('keydown', event => {
      const keys = { ArrowDown: active + 1, ArrowUp: active - 1, Home: 0, End: options.length - 1 };
      if (event.key in keys) { event.preventDefault(); setActive(keys[event.key]); }
      else if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); choose(active); }
      else if (event.key === 'Escape') { event.preventDefault(); popup.close(); }
      else if (event.key === 'Tab') { popup.close(false); }
      else if (event.key.length === 1) {
        // Type to jump to the first option starting with the typed letters.
        typed = (event.timeStamp - typedAt > 700 ? '' : typed) + event.key.toLowerCase();
        typedAt = event.timeStamp;
        const match = options.findIndex(item => item.textContent.trim().toLowerCase().startsWith(typed));
        if (match >= 0) setActive(match);
      }
    });
    sync();
  };

  /*
   * Dates: one field opening a calendar. A range (two inputs in a fieldset) has presets, two
   * months, Clear and Apply; a single date has one month and is picked with one click.
   */
  const enhanceDate = (fromInput, toInput, labels) => {
    const single = !toInput;
    let button = null;
    let fieldset;
    let legend;
    if (single) {
      ({ root: fieldset, caption: legend } = mount(fromInput, 'ee-range ee-datefield', () => button));
    } else {
      fieldset = fromInput.closest('fieldset');
      legend = fieldset.querySelector('legend');
      if (legend) legend.id = legend.id || nextId('range-label');
      const natives = fromInput.closest('div');
      if (natives) natives.hidden = true;
      fieldset.classList.add('ee-range');
    }
    const inputs = [fromInput, toInput].filter(Boolean);
    const min = parse(fromInput.min);
    const max = parse((toInput || fromInput).max);
    const clamp = day => (min && day < min ? min : max && day > max ? max : day);

    const field = document.createElement('div');
    field.className = 'ee-range-field';
    button = document.createElement('button');
    button.type = 'button';
    button.className = 'ee-range-button';
    button.setAttribute('aria-haspopup', 'dialog');
    button.setAttribute('aria-expanded', 'false');
    const text = document.createElement('span');
    text.className = 'ee-range-value';
    text.id = nextId('range-value');
    button.insertAdjacentHTML('afterbegin', icon(ICONS.calendar));
    button.append(text);
    if (legend) button.setAttribute('aria-labelledby', `${legend.id} ${text.id}`);
    const clearButton = document.createElement('button');
    clearButton.type = 'button';
    clearButton.className = 'ee-range-clear';
    clearButton.setAttribute('aria-label', labels.eeClearDates);
    clearButton.innerHTML = icon(ICONS.x);
    field.append(button);
    if (!single) field.append(clearButton);

    const panel = document.createElement('div');
    panel.className = 'ee-range-panel';
    panel.setAttribute('role', 'dialog');
    if (legend) panel.setAttribute('aria-labelledby', legend.id);
    panel.hidden = true;
    if (single) panel.classList.add('is-single');
    panel.innerHTML = `
      ${single ? '' : '<div class="ee-range-presets"></div>'}
      <div class="ee-range-main">
        <div class="ee-range-months">
          <button type="button" class="ee-range-nav is-prev">${icon(ICONS.left)}</button>
          <button type="button" class="ee-range-nav is-next">${icon(ICONS.right)}</button>
          <div class="ee-range-grids"></div>
        </div>
        ${single ? '' : `<div class="ee-range-footer">
          <span class="ee-range-summary" aria-live="polite"></span>
          <span class="ee-range-actions">
            <button type="button" class="ee-range-reset"></button>
            <button type="button" class="ee-button ee-range-apply"></button>
          </span>
        </div>`}
      </div>`;
    fieldset.append(field, panel);
    // Translated labels go in as text, never as markup.
    panel.querySelector('.is-prev').setAttribute('aria-label', labels.eePreviousMonthView);
    panel.querySelector('.is-next').setAttribute('aria-label', labels.eeNextMonthView);
    if (!single) {
      panel.querySelector('.ee-range-reset').textContent = labels.eeClear;
      panel.querySelector('.ee-range-apply').textContent = labels.eeApply;
    }
    const grids = panel.querySelector('.ee-range-grids');
    const summary = panel.querySelector('.ee-range-summary');

    const today = (() => { const n = new Date(); return new Date(n.getFullYear(), n.getMonth(), n.getDate()); })();
    const intl = options => new Intl.DateTimeFormat(lang, options);
    let monthName = intl({ month: 'long', year: 'numeric' });
    let dayLabel = intl({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    let shortDate = intl({ day: 'numeric', month: 'short', year: 'numeric' });
    let weekdays = Array.from({ length: 7 }, (_, i) => intl({ weekday: 'short' }).format(new Date(2024, 0, 1 + i)));
    if (labels.eeDateNames) {
      // Bosnian: names from WordPress, formatted like the server's "j. F Y." dates.
      const [months, monthsShort, days, daysShort] = labels.eeDateNames.split('|').map(list => list.split(','));
      const weekday = date => days[(date.getDay() + 6) % 7];
      const short = (date, year = true) => `${date.getDate()}. ${monthsShort[date.getMonth()]}${year ? ` ${date.getFullYear()}.` : ''}`;
      monthName = { format: date => `${months[date.getMonth()]} ${date.getFullYear()}.` };
      dayLabel = { format: date => `${weekday(date)}, ${date.getDate()}. ${months[date.getMonth()]} ${date.getFullYear()}.` };
      shortDate = {
        format: date => short(date),
        formatRange: (from, to) => `${short(from, from.getFullYear() !== to.getFullYear())} – ${short(to)}`,
      };
      weekdays = daysShort;
    }
    const describe = (start, end) => {
      if (single) return start ? shortDate.format(start) : '';
      if (start && end) return shortDate.formatRange ? shortDate.formatRange(start, end) : `${shortDate.format(start)} – ${shortDate.format(end)}`;
      if (start) return labels.eeFromDate.replace('%s', shortDate.format(start));
      if (end) return labels.eeUntilDate.replace('%s', shortDate.format(end));
      return '';
    };

    // Committed values live in the native inputs; the panel edits a draft until Apply.
    let start = null;
    let end = null;
    let view = null;
    let focusDay = null;
    const clearError = validate(inputs, fieldset, button);
    const committed = () => [parse(fromInput.value), toInput ? parse(toInput.value) : null];
    const showValue = () => {
      const [from, to] = committed();
      const label = describe(from, to);
      // Other scripts (the meeting summary) can show the same localized text.
      fromInput.dataset.eeLabel = label;
      text.textContent = label || (single ? labels.eeChooseDate : labels.eeAnyDate);
      field.classList.toggle('has-value', Boolean(label));
      clearButton.hidden = !label;
    };
    const commit = (from, to) => {
      fromInput.value = from ? iso(from) : '';
      if (toInput) toInput.value = to ? iso(to) : '';
      showValue();
      if (from || to) clearError();
      inputs.forEach(input => input.dispatchEvent(new Event('change', { bubbles: true })));
    };
    const twoMonths = () => !single && !window.matchMedia('(max-width: 760px)').matches;

    const presets = [
      [labels.eeAnyDate, () => [null, null]],
      [labels.eeThisMonth, () => [today, new Date(today.getFullYear(), today.getMonth() + 1, 0)]],
      [labels.eeNextMonth, () => [addMonths(today, 1), new Date(today.getFullYear(), today.getMonth() + 2, 0)]],
      [labels.eeNextThreeMonths, () => [today, addDays(new Date(today.getFullYear(), today.getMonth() + 3, today.getDate()), -1)]],
    ];
    const presetBox = panel.querySelector('.ee-range-presets');
    if (presetBox) presets.forEach(([name, range]) => {
      const preset = document.createElement('button');
      preset.type = 'button';
      preset.textContent = name;
      preset.addEventListener('click', () => {
        [start, end] = range();
        if (start) view = new Date(start.getFullYear(), start.getMonth(), 1);
        focusDay = start || today;
        render();
      });
      presetBox.append(preset);
    });

    const render = (focus = false) => {
      grids.replaceChildren();
      const count = twoMonths() ? 2 : 1;
      for (let m = 0; m < count; m++) {
        const first = addMonths(view, m);
        const month = document.createElement('div');
        month.className = 'ee-range-month';
        const title = document.createElement('p');
        title.className = 'ee-range-title';
        title.id = nextId('month');
        title.textContent = monthName.format(first);
        const grid = document.createElement('div');
        grid.className = 'ee-range-grid';
        grid.setAttribute('role', 'grid');
        grid.setAttribute('aria-labelledby', title.id);
        const head = document.createElement('div');
        head.setAttribute('role', 'row');
        head.className = 'ee-range-row is-head';
        weekdays.forEach(name => {
          const cell = document.createElement('span');
          cell.setAttribute('role', 'columnheader');
          cell.textContent = name.replace('.', '');
          head.append(cell);
        });
        grid.append(head);
        const offset = (first.getDay() + 6) % 7; // Weeks start on Monday.
        const days = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
        let row = null;
        for (let i = 0; i < offset + days; i++) {
          if (i % 7 === 0) { row = document.createElement('div'); row.setAttribute('role', 'row'); row.className = 'ee-range-row'; grid.append(row); }
          const cell = document.createElement('span');
          cell.setAttribute('role', 'gridcell');
          if (i >= offset) {
            const day = new Date(first.getFullYear(), first.getMonth(), i - offset + 1);
            const inRange = start && end && day > start && day < end;
            const edge = sameDay(day, start) || sameDay(day, end);
            cell.classList.toggle('is-in-range', Boolean(inRange));
            cell.classList.toggle('is-start', sameDay(day, start) && Boolean(end) && !sameDay(start, end));
            cell.classList.toggle('is-end', sameDay(day, end) && Boolean(start) && !sameDay(start, end));
            cell.setAttribute('aria-selected', String(Boolean(inRange || edge)));
            const dayButton = document.createElement('button');
            dayButton.type = 'button';
            dayButton.className = 'ee-range-day';
            dayButton.textContent = String(day.getDate());
            dayButton.dataset.date = iso(day);
            dayButton.setAttribute('aria-label', dayLabel.format(day));
            dayButton.tabIndex = sameDay(day, focusDay) ? 0 : -1;
            if (edge) dayButton.classList.add('is-selected');
            if ((min && day < min) || (max && day > max)) dayButton.disabled = true;
            if (sameDay(day, today)) { dayButton.classList.add('is-today'); dayButton.setAttribute('aria-current', 'date'); }
            cell.append(dayButton);
          }
          row.append(cell);
        }
        month.append(title, grid);
        grids.append(month);
      }
      // No paging into months that are entirely before min or after max.
      panel.querySelector('.is-prev').disabled = Boolean(min && view <= new Date(min.getFullYear(), min.getMonth(), 1));
      panel.querySelector('.is-next').disabled = Boolean(max && addMonths(view, count) > max);
      if (summary) summary.textContent = describe(start, end) || labels.eeAnyDate;
      if (!grids.querySelector('.ee-range-day[tabindex="0"]')) grids.querySelector('.ee-range-day:not(:disabled)')?.setAttribute('tabindex', '0');
      if (focus) grids.querySelector('.ee-range-day[tabindex="0"]')?.focus();
    };

    const popup = {
      root: fieldset,
      open() {
        if (openPopup && openPopup !== popup) openPopup.close(false);
        openPopup = popup;
        [start, end] = committed();
        focusDay = start || clamp(today);
        view = new Date(focusDay.getFullYear(), focusDay.getMonth(), 1);
        panel.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        field.classList.add('is-open');
        render(true);
      },
      // Closing without Apply drops the draft.
      close(focusButton = true) {
        if (openPopup === popup) openPopup = null;
        panel.hidden = true;
        button.setAttribute('aria-expanded', 'false');
        field.classList.remove('is-open');
        if (focusButton) button.focus();
      },
    };
    const pick = day => {
      if (single) { commit(day, null); popup.close(); return; }
      if (!start || end || day < start) { start = day; end = null; }
      else { end = day; }
      focusDay = day;
      render(true);
    };
    const moveFocus = target => {
      const day = clamp(target);
      focusDay = day;
      const last = addMonths(view, twoMonths() ? 2 : 1);
      if (day < view) view = new Date(day.getFullYear(), day.getMonth(), 1);
      else if (day >= last) view = addMonths(new Date(day.getFullYear(), day.getMonth(), 1), twoMonths() ? -1 : 0);
      render(true);
    };

    button.addEventListener('click', () => (panel.hidden ? popup.open() : popup.close()));
    clearButton.addEventListener('click', () => { commit(null, null); popup.close(); });
    panel.querySelector('.is-prev').addEventListener('click', () => { view = addMonths(view, -1); render(); });
    panel.querySelector('.is-next').addEventListener('click', () => { view = addMonths(view, 1); render(); });
    panel.querySelector('.ee-range-reset')?.addEventListener('click', () => { commit(null, null); popup.close(); });
    panel.querySelector('.ee-range-apply')?.addEventListener('click', () => { commit(start, end); popup.close(); });
    grids.addEventListener('click', event => {
      const day = event.target.closest('.ee-range-day');
      if (day) pick(parse(day.dataset.date));
    });
    grids.addEventListener('keydown', event => {
      const day = event.target.closest('.ee-range-day');
      if (!day) return;
      const current = parse(day.dataset.date);
      const weekday = (current.getDay() + 6) % 7;
      const moves = {
        ArrowLeft: addDays(current, -1), ArrowRight: addDays(current, 1),
        ArrowUp: addDays(current, -7), ArrowDown: addDays(current, 7),
        Home: addDays(current, -weekday), End: addDays(current, 6 - weekday),
        PageUp: new Date(current.getFullYear(), current.getMonth() - 1, Math.min(current.getDate(), 28)),
        PageDown: new Date(current.getFullYear(), current.getMonth() + 1, Math.min(current.getDate(), 28)),
      };
      if (event.key in moves) { event.preventDefault(); moveFocus(moves[event.key]); }
    });
    panel.addEventListener('keydown', event => {
      if (event.key === 'Escape') { event.preventDefault(); popup.close(); }
    });
    // Keep focus inside the open panel; leaving it closes the panel.
    fieldset.addEventListener('focusout', event => {
      if (!panel.hidden && event.relatedTarget && !fieldset.contains(event.relatedTarget)) popup.close(false);
    });
    showValue();
  };

  const initialize = () => {
    document.querySelectorAll('.ee-app').forEach(app => {
      app.querySelectorAll('select[data-ee-select]').forEach(enhanceSelect);
      app.querySelectorAll('fieldset[data-ee-daterange]').forEach(fieldset => {
        const [from, to] = fieldset.querySelectorAll('input[type="date"]');
        if (from && to) enhanceDate(from, to, app.dataset);
      });
      app.querySelectorAll('input[type="date"][data-ee-date]').forEach(input => enhanceDate(input, null, app.dataset));
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})();
