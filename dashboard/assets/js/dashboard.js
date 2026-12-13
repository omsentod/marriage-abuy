'use strict';

(() => {
  const SALUTATION_OPTIONS = [
    'Bapak',
    'Ibu',
    'Saudara',
    'Saudari',
    'Bapak/ Ibu',
    'Bapak/ Ibu/ Saudara/ i',
    'Mas',
    'Mbak',
    'Pak',
    'Bu',
    'Kak',
  ];

  const PAGE_SIZE = 50;

  const state = {
    initialized: false,
    authenticated: false,
    username: null,
    csrfToken: '',
    guests: [],
    stats: null,
    settings: null,
    resolvedBaseUrl: '',
    filter: 'all',
    genderFilter: 'all',
    search: '',
    page: 1,
    selectedIds: new Set(),
    confirmCallback: null,
  };

  const $ = (id) => document.getElementById(id);

  function showEl(el, visible) {
    if (!el) return;
    el.classList.toggle('hidden', !visible);
  }

  function showToast(message, type = 'info') {
    const region = $('toast-region');
    if (!region) return;
    const item = document.createElement('div');
    item.className = 'toast-item' + (type === 'error' ? ' is-error' : type === 'success' ? ' is-success' : '');
    item.textContent = message;
    region.appendChild(item);
    window.setTimeout(() => {
      item.remove();
    }, 3800);
  }

  function isSafeHttpUrl(url) {
    if (typeof url !== 'string' || url.trim() === '') return false;
    try {
      const parsed = new URL(url, window.location.origin);
      return parsed.protocol === 'https:' || parsed.protocol === 'http:';
    } catch {
      return false;
    }
  }

  async function apiRequest(url, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = Object.assign({}, options.headers || {});
    if (method === 'POST' && state.csrfToken) {
      headers['X-CSRF-Token'] = state.csrfToken;
    }

    const fetchOpts = {
      method,
      credentials: 'same-origin',
      headers,
    };

    if (options.json !== undefined) {
      headers['Content-Type'] = 'application/json';
      fetchOpts.body = JSON.stringify(options.json);
    } else if (options.formData !== undefined) {
      fetchOpts.body = options.formData;
    }

    const res = await fetch(url, fetchOpts);
    let data = null;
    try {
      data = await res.json();
    } catch {
      throw new Error('Respons server tidak valid.');
    }

    if (!res.ok || !data || data.ok === false) {
      if (res.status === 401 && state.authenticated) {
        state.authenticated = false;
        window.location.reload();
      }
      throw new Error((data && data.error) ? data.error : 'Permintaan gagal.');
    }

    return data;
  }

  /* ---------- Authentication & Initial Setup ---------- */
  async function bootstrapAuth() {
    try {
      const status = await apiRequest('../api/auth.php?action=status');
      state.initialized = Boolean(status.initialized);
      state.authenticated = Boolean(status.authenticated);
      state.username = status.username || null;
      state.csrfToken = status.csrfToken || '';

      if (state.authenticated) {
        showEl($('auth-screen'), false);
        showEl($('app-shell'), true);
        await loadGuests();
      } else {
        renderAuthScreen();
      }
    } catch (err) {
      renderAuthScreen(err.message);
    }
  }

  function renderAuthScreen(initialError = '') {
    showEl($('app-shell'), false);
    showEl($('auth-screen'), true);

    const title = $('auth-title');
    const sub = $('auth-subtitle');
    const confirmWrap = $('auth-confirm-wrap');
    const submitBtn = $('auth-submit');
    const passInput = $('auth-password');

    if (!state.initialized) {
      title.textContent = 'Buat Akun Admin Pertama';
      sub.textContent = 'Belum ada admin terdaftar. Buat username dan kata sandi kuat (min. 12 karakter) untuk mengamankan dashboard.';
      showEl(confirmWrap, true);
      passInput.setAttribute('autocomplete', 'new-password');
      submitBtn.textContent = 'Buat Akun & Masuk';
    } else {
      title.textContent = 'Masuk Guest Console';
      sub.textContent = 'Kelola daftar tamu, sapaan gender dinamis, dan pengiriman link undangan WhatsApp Web.';
      showEl(confirmWrap, false);
      passInput.setAttribute('autocomplete', 'current-password');
      submitBtn.textContent = 'Masuk ke Dashboard';
    }

    const errBox = $('auth-error');
    if (initialError) {
      errBox.textContent = initialError;
      showEl(errBox, true);
    } else {
      showEl(errBox, false);
    }
  }

  async function handleAuthSubmit(evt) {
    evt.preventDefault();
    const errBox = $('auth-error');
    showEl(errBox, false);

    const username = $('auth-username').value.trim();
    const password = $('auth-password').value;
    const confirmPw = $('auth-password-confirm').value;

    if (username.length < 3) {
      errBox.textContent = 'Username minimal 3 karakter.';
      showEl(errBox, true);
      return;
    }
    if (password.length < 12) {
      errBox.textContent = 'Kata sandi minimal 12 karakter.';
      showEl(errBox, true);
      return;
    }
    if (!state.initialized && password !== confirmPw) {
      errBox.textContent = 'Konfirmasi kata sandi tidak cocok.';
      showEl(errBox, true);
      return;
    }

    const submitBtn = $('auth-submit');
    submitBtn.disabled = true;
    try {
      const action = state.initialized ? 'login' : 'setup';
      const data = await apiRequest(`../api/auth.php?action=${action}`, {
        method: 'POST',
        json: { username, password },
      });
      state.initialized = true;
      state.authenticated = true;
      state.username = data.username;
      state.csrfToken = data.csrfToken || '';
      $('auth-form').reset();
      showEl($('auth-screen'), false);
      showEl($('app-shell'), true);
      await loadGuests();
      showToast(`Selamat datang, ${data.username}.`, 'success');
    } catch (err) {
      errBox.textContent = err.message;
      showEl(errBox, true);
    } finally {
      submitBtn.disabled = false;
    }
  }

  async function handleLogout() {
    try {
      await apiRequest('../api/auth.php?action=logout', {
        method: 'POST',
        json: {},
      });
    } catch {
      // Proceed to clear local memory & reload even on stale session
    }
    state.authenticated = false;
    state.guests = [];
    state.csrfToken = '';
    window.location.reload();
  }

  /* ---------- Guest Loading & KPI Rendering ---------- */
  async function loadGuests() {
    showEl($('table-loading'), true);
    showEl($('table-error'), false);
    showEl($('table-empty'), false);

    const params = new URLSearchParams({
      filter: state.filter,
      gender: state.genderFilter,
      search: state.search,
    });

    try {
      const data = await apiRequest(`../api/guests.php?${params.toString()}`);
      state.guests = Array.isArray(data.guests) ? data.guests : [];
      state.stats = data.stats || null;
      state.settings = data.settings || {};
      state.resolvedBaseUrl = data.resolved_base_url || '';
      state.page = 1;

      const visibleIds = new Set(state.guests.map((g) => g.id));
      for (const sid of Array.from(state.selectedIds)) {
        if (!visibleIds.has(sid)) {
          state.selectedIds.delete(sid);
        }
      }

      renderStats();
      renderTable();
      renderWorkspaceMeta(data.recent_imports || []);
    } catch (err) {
      $('table-error-text').textContent = err.message;
      showEl($('table-error'), true);
      showEl($('table-scroll'), false);
    } finally {
      showEl($('table-loading'), false);
    }
  }

  function renderStats() {
    const s = state.stats || {
      total: 0, has_wa: 0, no_wa: 0, sent: 0, pending: 0,
      male: 0, female: 0, couple: 0, neutral: 0,
    };

    const total = Math.max(0, Number(s.total) || 0);
    const pct = (part) => (total > 0 ? Math.round((part / total) * 100) : 0);

    $('kpi-total').textContent = String(total);
    $('kpi-total-sub').textContent = `${pct(s.male + s.female + s.couple)}% gender terklasifikasi`;
    $('bar-total').style.width = total > 0 ? '100%' : '0%';

    $('kpi-neutral').textContent = String(s.neutral);
    $('kpi-gender-sub').textContent = `L ${s.male} · P ${s.female} · Psg ${s.couple}`;
    $('bar-gender').style.width = `${pct(s.neutral)}%`;

    $('kpi-has-wa').textContent = String(s.has_wa);
    $('kpi-no-wa-sub').textContent = `${s.no_wa} belum ada no. WA`;
    $('bar-has-wa').style.width = `${pct(s.has_wa)}%`;

    $('kpi-sent').textContent = String(s.sent);
    $('kpi-pending-sub').textContent = `${s.pending} belum dikirim`;
    $('bar-sent').style.width = `${pct(s.sent)}%`;
  }

  function renderWorkspaceMeta(recentImports) {
    const totalShown = state.guests.length;
    const latest = recentImports[0];
    let text = `${totalShown} tamu ditampilkan · Base URL: ${state.resolvedBaseUrl}`;
    if (latest) {
      text += ` · Impor terakhir: ${latest.filename} (${latest.total_rows} baris)`;
    }
    $('workspace-meta').textContent = text;
  }

  /* ---------- Table Rendering (Strict DOM API, Zero innerHTML) ---------- */
  function renderTable() {
    const tbody = $('guest-tbody');
    tbody.replaceChildren();

    const total = state.guests.length;
    const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
    if (state.page > totalPages) state.page = totalPages;

    if (total === 0) {
      showEl($('table-scroll'), false);
      showEl($('table-empty'), true);
      $('pagination-info').textContent = '0 tamu';
      $('page-indicator').textContent = '1 / 1';
      $('btn-prev-page').disabled = true;
      $('btn-next-page').disabled = true;
      updateBulkBar();
      return;
    }

    showEl($('table-empty'), false);
    showEl($('table-scroll'), true);

    const start = (state.page - 1) * PAGE_SIZE;
    const slice = state.guests.slice(start, start + PAGE_SIZE);

    for (const guest of slice) {
      tbody.appendChild(buildGuestRow(guest));
    }

    $('pagination-info').textContent = `Menampilkan ${start + 1}–${start + slice.length} dari ${total} tamu`;
    $('page-indicator').textContent = `${state.page} / ${totalPages}`;
    $('btn-prev-page').disabled = state.page <= 1;
    $('btn-next-page').disabled = state.page >= totalPages;

    const selectAllEl = $('select-all-visible');
    selectAllEl.checked = slice.length > 0 && slice.every((g) => state.selectedIds.has(g.id));

    updateBulkBar();
  }

  function buildGuestRow(guest) {
    const tr = document.createElement('tr');
    if (state.selectedIds.has(guest.id)) {
      tr.classList.add('is-selected');
    }

    // 1. Checkbox
    const tdCheck = document.createElement('td');
    tdCheck.className = 'col-check';
    const cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.checked = state.selectedIds.has(guest.id);
    cb.setAttribute('aria-label', `Pilih ${guest.name}`);
    cb.addEventListener('change', () => {
      if (cb.checked) state.selectedIds.add(guest.id);
      else state.selectedIds.delete(guest.id);
      tr.classList.toggle('is-selected', cb.checked);
      updateBulkBar();
    });
    tdCheck.appendChild(cb);
    tr.appendChild(tdCheck);

    // 2. Number
    const tdNo = document.createElement('td');
    tdNo.className = 'col-no tabular-nums';
    tdNo.textContent = guest.source_no !== null ? String(guest.source_no) : String(guest.id);
    tr.appendChild(tdNo);

    // 3. Name + Suffix + Greeting Preview
    const tdName = document.createElement('td');
    const nameRow = document.createElement('div');
    const nameSpan = document.createElement('span');
    nameSpan.className = 'guest-name-main';
    nameSpan.textContent = guest.name;
    nameRow.appendChild(nameSpan);

    if (guest.name_suffix) {
      const sufTag = document.createElement('span');
      sufTag.className = 'guest-suffix-tag';
      sufTag.textContent = guest.name_suffix;
      nameRow.appendChild(sufTag);
    }

    const previewLine = document.createElement('div');
    previewLine.className = 'guest-preview-line';
    previewLine.textContent = `Kepada Yth. ${guest.salutation} ${guest.full_display_name}`;
    tdName.appendChild(nameRow);
    tdName.appendChild(previewLine);
    tr.appendChild(tdName);

    // 4. Gender Pills + Dynamic Salutation Selector
    const tdGender = document.createElement('td');
    const gWrap = document.createElement('div');
    gWrap.className = 'gender-salutation-cell';

    const pills = document.createElement('div');
    pills.className = 'gender-pills';
    const genderDefs = [
      { key: 'male', label: 'L', title: 'Laki-laki (Bapak / Saudara)' },
      { key: 'female', label: 'P', title: 'Perempuan (Ibu / Saudari)' },
      { key: 'couple', label: 'Psg', title: 'Pasangan / Keluarga' },
      { key: 'neutral', label: '?', title: 'Netral (Bapak/ Ibu/ Saudara/ i)' },
    ];
    for (const gd of genderDefs) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'gender-pill-btn' + (guest.gender === gd.key ? ' is-active' : '');
      btn.setAttribute('data-g', gd.key);
      btn.title = gd.title;
      btn.textContent = gd.label;
      btn.addEventListener('click', () => {
        if (guest.gender === gd.key) return;
        inlineUpdateGuest(guest.id, { gender: gd.key, auto_salutation: true });
      });
      pills.appendChild(btn);
    }

    const salSelect = document.createElement('select');
    salSelect.className = 'field-select salutation-inline-select';
    salSelect.setAttribute('aria-label', `Panggilan untuk ${guest.name}`);
    const optionsList = SALUTATION_OPTIONS.includes(guest.salutation)
      ? SALUTATION_OPTIONS
      : [guest.salutation, ...SALUTATION_OPTIONS];
    for (const optText of optionsList) {
      const opt = document.createElement('option');
      opt.value = optText;
      opt.textContent = optText;
      if (optText === guest.salutation) opt.selected = true;
      salSelect.appendChild(opt);
    }
    salSelect.addEventListener('change', () => {
      inlineUpdateGuest(guest.id, { salutation: salSelect.value });
    });

    gWrap.appendChild(pills);
    gWrap.appendChild(salSelect);
    tdGender.appendChild(gWrap);
    tr.appendChild(tdGender);

    // 5. Inline WhatsApp Number Editor
    const tdPhone = document.createElement('td');
    const phoneWrap = document.createElement('div');
    phoneWrap.className = 'phone-inline-wrap';
    const phoneInput = document.createElement('input');
    phoneInput.type = 'tel';
    phoneInput.className = 'field-input phone-inline-input';
    phoneInput.placeholder = '0812… (Enter)';
    phoneInput.value = guest.phone_wa || guest.phone_raw || '';
    phoneInput.setAttribute('aria-label', `No. WhatsApp ${guest.name}`);

    const commitPhone = () => {
      const nextVal = phoneInput.value.trim();
      const prevVal = (guest.phone_wa || guest.phone_raw || '').trim();
      if (nextVal === prevVal) return;
      inlineUpdateGuest(guest.id, { phone_raw: nextVal }, () => {
        phoneInput.value = prevVal;
      });
    };

    phoneInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        phoneInput.blur();
      }
    });
    phoneInput.addEventListener('blur', commitPhone);
    phoneWrap.appendChild(phoneInput);
    tdPhone.appendChild(phoneWrap);
    tr.appendChild(tdPhone);

    // 6. WA Status Badge
    const tdStatus = document.createElement('td');
    const badge = document.createElement('button');
    badge.type = 'button';
    badge.className = 'status-badge ' + (guest.wa_status === 'sent' ? 'is-sent' : 'is-pending');
    badge.title = 'Klik untuk ubah status pengiriman';
    badge.textContent = guest.wa_status === 'sent' ? 'Terkirim' : 'Belum Kirim';
    badge.addEventListener('click', () => {
      const nextStatus = guest.wa_status === 'sent' ? 'pending' : 'sent';
      markWaStatus(guest.id, nextStatus);
    });
    tdStatus.appendChild(badge);
    tr.appendChild(tdStatus);

    // 7. Actions (Send WA Web, Open Link, Copy Link, Edit, Delete)
    const tdActions = document.createElement('td');
    const actWrap = document.createElement('div');
    actWrap.className = 'row-actions';

    const waBtn = document.createElement('a');
    waBtn.className = 'btn btn-wa' + (guest.phone_wa && isSafeHttpUrl(guest.wa_url) ? '' : ' is-disabled');
    waBtn.textContent = 'Kirim WA Web';
    if (guest.phone_wa && isSafeHttpUrl(guest.wa_url)) {
      waBtn.href = guest.wa_url;
      waBtn.target = '_blank';
      waBtn.rel = 'noopener noreferrer';
      waBtn.addEventListener('click', () => {
        markWaStatus(guest.id, 'sent', true);
      });
    } else {
      waBtn.setAttribute('aria-disabled', 'true');
      waBtn.title = 'Isi No. HP/WhatsApp terlebih dahulu';
    }
    actWrap.appendChild(waBtn);

    const openLink = document.createElement('a');
    openLink.className = 'btn btn-plate';
    openLink.textContent = 'Buka';
    if (isSafeHttpUrl(guest.invitation_url)) {
      openLink.href = guest.invitation_url;
      openLink.target = '_blank';
      openLink.rel = 'noopener noreferrer';
    }
    openLink.title = 'Lihat tampilan undangan tamu ini';
    actWrap.appendChild(openLink);

    const copyBtn = document.createElement('button');
    copyBtn.type = 'button';
    copyBtn.className = 'btn btn-plate';
    copyBtn.textContent = 'Salin';
    copyBtn.title = 'Salin link undangan tamu';
    copyBtn.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(guest.invitation_url);
        showToast(`Link undangan untuk ${guest.salutation} ${guest.full_display_name} disalin.`, 'success');
      } catch {
        showToast('Gagal menyalin link ke clipboard.', 'error');
      }
    });
    actWrap.appendChild(copyBtn);

    const editBtn = document.createElement('button');
    editBtn.type = 'button';
    editBtn.className = 'btn btn-plate';
    editBtn.textContent = 'Edit';
    editBtn.addEventListener('click', () => openGuestModal(guest));
    actWrap.appendChild(editBtn);

    const delBtn = document.createElement('button');
    delBtn.type = 'button';
    delBtn.className = 'btn btn-ghost-danger';
    delBtn.textContent = 'Hapus';
    delBtn.addEventListener('click', () => {
      openConfirmModal(
        `Hapus "${guest.name}" dari daftar undangan?`,
        () => deleteSingleGuest(guest.id)
      );
    });
    actWrap.appendChild(delBtn);

    tdActions.appendChild(actWrap);
    tr.appendChild(tdActions);
    return tr;
  }

  /* ---------- Mutations ---------- */
  async function inlineUpdateGuest(id, patch, onRevert = null) {
    try {
      const data = await apiRequest('../api/guests.php?action=update', {
        method: 'POST',
        json: Object.assign({ id }, patch),
      });
      replaceGuestInState(data.guest);
      await refreshStatsOnly();
      renderTable();
      showToast(`Diperbarui: ${data.guest.salutation} ${data.guest.full_display_name}`, 'success');
    } catch (err) {
      if (typeof onRevert === 'function') onRevert();
      showToast(err.message, 'error');
    }
  }

  async function markWaStatus(id, waStatus, silent = false) {
    try {
      const data = await apiRequest('../api/guests.php?action=mark_wa', {
        method: 'POST',
        json: { id, wa_status: waStatus },
      });
      replaceGuestInState(data.guest);
      await refreshStatsOnly();
      renderTable();
      if (!silent) {
        showToast(waStatus === 'sent' ? 'Ditandai terkirim.' : 'Status dikembalikan ke belum kirim.', 'success');
      }
    } catch (err) {
      showToast(err.message, 'error');
    }
  }

  async function deleteSingleGuest(id) {
    try {
      await apiRequest('../api/guests.php?action=delete', {
        method: 'POST',
        json: { id },
      });
      state.selectedIds.delete(id);
      await loadGuests();
      showToast('Tamu berhasil dihapus.', 'success');
    } catch (err) {
      showToast(err.message, 'error');
    }
  }

  function replaceGuestInState(updated) {
    const idx = state.guests.findIndex((g) => g.id === updated.id);
    if (idx !== -1) {
      state.guests[idx] = updated;
    }
  }

  async function refreshStatsOnly() {
    const params = new URLSearchParams({
      filter: state.filter,
      gender: state.genderFilter,
      search: state.search,
    });
    const data = await apiRequest(`../api/guests.php?${params.toString()}`);
    state.guests = Array.isArray(data.guests) ? data.guests : state.guests;
    state.stats = data.stats || state.stats;
    renderStats();
  }

  /* ---------- Bulk Operations ---------- */
  function updateBulkBar() {
    const count = state.selectedIds.size;
    $('bulk-count').textContent = String(count);
    showEl($('bulk-bar'), count > 0);
  }

  async function runBulkOperation(payload) {
    const ids = Array.from(state.selectedIds);
    if (ids.length === 0) return;
    try {
      await apiRequest('../api/guests.php?action=bulk_update', {
        method: 'POST',
        json: Object.assign({ ids }, payload),
      });
      state.selectedIds.clear();
      await loadGuests();
      showToast(`Berhasil memperbarui ${ids.length} tamu.`, 'success');
    } catch (err) {
      showToast(err.message, 'error');
    }
  }

  /* ---------- Add / Edit Guest Modal + Live Preview ---------- */
  function defaultSalutationForGender(gender) {
    const s = state.settings || {};
    if (gender === 'male') return s.default_male_salutation || 'Bapak';
    if (gender === 'female') return s.default_female_salutation || 'Ibu';
    if (gender === 'couple') return s.default_couple_salutation || 'Bapak/ Ibu';
    return s.default_neutral_salutation || 'Bapak/ Ibu/ Saudara/ i';
  }

  function openGuestModal(guest = null) {
    showEl($('guest-form-error'), false);
    const isEdit = Boolean(guest && guest.id);
    $('guest-modal-title').textContent = isEdit ? 'Edit Tamu Undangan' : 'Tambah Tamu Undangan';
    $('guest-id').value = isEdit ? String(guest.id) : '';
    $('guest-name').value = isEdit ? guest.name : '';
    $('guest-suffix').value = isEdit ? (guest.name_suffix || '') : '';
    $('guest-phone').value = isEdit ? (guest.phone_wa || guest.phone_raw || '') : '';
    $('guest-category').value = isEdit ? (guest.category || '') : '';
    $('guest-notes').value = isEdit ? (guest.notes || '') : '';
    $('guest-display-mode').value = isEdit ? (guest.display_mode || 'default') : 'default';

    const gender = isEdit ? (guest.gender || 'neutral') : 'neutral';
    const salutation = isEdit ? (guest.salutation || defaultSalutationForGender(gender)) : defaultSalutationForGender('neutral');
    setModalGender(gender, false);
    $('guest-salutation').value = salutation;
    syncModalSalutationPreset(salutation);

    updateGuestModalPreview();
    showEl($('guest-modal'), true);
    $('guest-name').focus();
  }

  function setModalGender(gender, updateSalutation = true) {
    $('guest-gender').value = gender;
    document.querySelectorAll('#modal-gender-group .seg-btn').forEach((btn) => {
      btn.classList.toggle('is-active', btn.getAttribute('data-gender-pick') === gender);
    });
    if (updateSalutation) {
      const def = defaultSalutationForGender(gender);
      $('guest-salutation').value = def;
      syncModalSalutationPreset(def);
    }
    updateGuestModalPreview();
  }

  function syncModalSalutationPreset(salText) {
    const presetEl = $('guest-salutation-preset');
    const matched = Array.from(presetEl.options).some((o) => o.value === salText && o.value !== '__custom__');
    presetEl.value = matched ? salText : '__custom__';
  }

  function updateGuestModalPreview() {
    const name = $('guest-name').value.trim() || 'Nama Tamu';
    const suffix = $('guest-suffix').value.trim();
    const salutation = $('guest-salutation').value.trim() || 'Bapak/ Ibu/ Saudara/ i';
    const fullName = suffix ? `${name} ${suffix}` : name;

    const globalMode = (state.settings && state.settings.invitation_display_mode) || 'stacked';
    const selectedMode = $('guest-display-mode').value;
    const effectiveMode = selectedMode === 'default' ? globalMode : selectedMode;

    if (effectiveMode === 'inline') {
      $('preview-salutation').textContent = `${salutation} ${fullName}`;
      $('preview-guest-name').textContent = '';
    } else {
      $('preview-salutation').textContent = salutation;
      $('preview-guest-name').textContent = fullName;
    }

    const base = state.resolvedBaseUrl || `${window.location.origin}/java-13/`;
    const qp = new URLSearchParams();
    qp.set('sapaan', salutation);
    qp.set('to', fullName);
    if (effectiveMode === 'inline') qp.set('mode', 'inline');
    const link = `${base}${base.includes('?') ? '&' : '?'}${qp.toString()}`;

    const tpl = (state.settings && state.settings.wa_message_template) ||
      'Kepada Yth. {sapaan} {nama_lengkap},\n\nLink undangan: {link}';
    const rendered = tpl
      .replaceAll('{sapaan}', salutation)
      .replaceAll('{nama}', name)
      .replaceAll('{nama_tambahan}', suffix)
      .replaceAll('{nama_lengkap}', fullName)
      .replaceAll('{link}', link);

    $('preview-wa-text').textContent = rendered;
  }

  async function handleGuestSubmit(evt) {
    evt.preventDefault();
    const errBox = $('guest-form-error');
    showEl(errBox, false);

    const id = Number($('guest-id').value || 0);
    const payload = {
      name: $('guest-name').value.trim(),
      gender: $('guest-gender').value,
      salutation: $('guest-salutation').value.trim(),
      name_suffix: $('guest-suffix').value.trim(),
      display_mode: $('guest-display-mode').value,
      phone_raw: $('guest-phone').value.trim(),
      category: $('guest-category').value.trim(),
      notes: $('guest-notes').value.trim(),
    };

    const btn = $('guest-submit-btn');
    btn.disabled = true;
    try {
      const action = id > 0 ? 'update' : 'create';
      if (id > 0) payload.id = id;
      await apiRequest(`../api/guests.php?action=${action}`, {
        method: 'POST',
        json: payload,
      });
      showEl($('guest-modal'), false);
      await loadGuests();
      showToast(id > 0 ? 'Data tamu diperbarui.' : 'Tamu baru ditambahkan.', 'success');
    } catch (err) {
      errBox.textContent = err.message;
      showEl(errBox, true);
    } finally {
      btn.disabled = false;
    }
  }

  /* ---------- Import Modal ---------- */
  async function runProjectImport() {
    const mode = $('import-mode').value;
    if (mode === 'replace') {
      openConfirmModal(
        'Mode Reset akan menghapus seluruh daftar tamu saat ini lalu mengimpor ulang UNDANGAN RABI.xlsx. Lanjutkan?',
        () => executeProjectImport(mode)
      );
      return;
    }
    await executeProjectImport(mode);
  }

  async function executeProjectImport(mode) {
    const fb = $('import-feedback');
    showEl(fb, false);
    const btn = $('btn-import-project-xlsx');
    btn.disabled = true;
    try {
      const data = await apiRequest('../api/import.php', {
        method: 'POST',
        json: { source: 'project_default', mode },
      });
      const r = data.result;
      fb.className = 'form-alert';
      fb.textContent = `Berhasil: ${r.total_rows} baris dibaca · ${r.inserted_rows} ditambah · ${r.updated_rows} diperbarui · ${r.skipped_rows} dilewati.`;
      showEl(fb, true);
      await loadGuests();
    } catch (err) {
      fb.className = 'form-alert is-error';
      fb.textContent = err.message;
      showEl(fb, true);
    } finally {
      btn.disabled = false;
    }
  }

  async function handleFileUploadImport(evt) {
    evt.preventDefault();
    const fb = $('import-feedback');
    showEl(fb, false);
    const fileInput = $('import-file-input');
    const file = fileInput.files && fileInput.files[0];
    if (!file) {
      fb.className = 'form-alert is-error';
      fb.textContent = 'Pilih file .xlsx atau .csv terlebih dahulu.';
      showEl(fb, true);
      return;
    }

    const mode = $('import-mode').value;
    const runUpload = async () => {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('mode', mode);
      fd.append('csrf_token', state.csrfToken);

      const btn = $('btn-import-upload');
      btn.disabled = true;
      try {
        const data = await apiRequest('../api/import.php', {
          method: 'POST',
          formData: fd,
        });
        const r = data.result;
        fb.className = 'form-alert';
        fb.textContent = `Berhasil: ${r.total_rows} baris · ${r.inserted_rows} ditambah · ${r.updated_rows} diperbarui · ${r.skipped_rows} dilewati.`;
        showEl(fb, true);
        fileInput.value = '';
        await loadGuests();
      } catch (err) {
        fb.className = 'form-alert is-error';
        fb.textContent = err.message;
        showEl(fb, true);
      } finally {
        btn.disabled = false;
      }
    };

    if (mode === 'replace') {
      openConfirmModal(
        'Mode Reset akan mengganti seluruh isi tabel tamu dengan file ini. Lanjutkan?',
        runUpload
      );
      return;
    }
    await runUpload();
  }

  /* ---------- Settings Modal ---------- */
  function openSettingsModal() {
    const s = state.settings || {};
    $('set-base-url').value = s.base_invitation_url || '';
    $('set-wa-mode').value = s.wa_mode || 'web';
    $('set-display-mode').value = s.invitation_display_mode || 'stacked';
    $('set-male-sal').value = s.default_male_salutation || 'Bapak';
    $('set-female-sal').value = s.default_female_salutation || 'Ibu';
    $('set-couple-sal').value = s.default_couple_salutation || 'Bapak/ Ibu';
    $('set-neutral-sal').value = s.default_neutral_salutation || 'Bapak/ Ibu/ Saudara/ i';
    $('set-wa-template').value = s.wa_message_template || '';
    showEl($('settings-feedback'), false);
    showEl($('settings-modal'), true);
  }

  async function handleSettingsSubmit(evt) {
    evt.preventDefault();
    const fb = $('settings-feedback');
    showEl(fb, false);
    try {
      const data = await apiRequest('../api/settings.php', {
        method: 'POST',
        json: {
          base_invitation_url: $('set-base-url').value.trim(),
          wa_mode: $('set-wa-mode').value,
          invitation_display_mode: $('set-display-mode').value,
          default_male_salutation: $('set-male-sal').value.trim(),
          default_female_salutation: $('set-female-sal').value.trim(),
          default_couple_salutation: $('set-couple-sal').value.trim(),
          default_neutral_salutation: $('set-neutral-sal').value.trim(),
          wa_message_template: $('set-wa-template').value,
        },
      });
      state.settings = data.settings;
      state.resolvedBaseUrl = data.resolved_base_url;
      fb.className = 'form-alert';
      fb.textContent = 'Pengaturan disimpan. Semua link undangan & pesan WhatsApp sudah diperbarui.';
      showEl(fb, true);
      await loadGuests();
    } catch (err) {
      fb.className = 'form-alert is-error';
      fb.textContent = err.message;
      showEl(fb, true);
    }
  }

  /* ---------- Custom Confirm Modal ---------- */
  function openConfirmModal(message, onConfirm) {
    $('confirm-message').textContent = message;
    state.confirmCallback = onConfirm;
    showEl($('confirm-modal'), true);
  }

  /* ---------- Event Wiring ---------- */
  function bindEvents() {
    $('auth-form').addEventListener('submit', handleAuthSubmit);
    $('btn-logout').addEventListener('click', handleLogout);

    $('btn-toggle-material').addEventListener('click', () => {
      const root = document.documentElement;
      const isReduced = root.getAttribute('data-transparency') === 'reduce';
      if (isReduced) {
        root.removeAttribute('data-transparency');
        $('material-label').textContent = 'Glass Mode';
      } else {
        root.setAttribute('data-transparency', 'reduce');
        $('material-label').textContent = 'Solid Mode';
      }
    });

    // Search debounce
    let searchTimer = null;
    $('search-input').addEventListener('input', () => {
      window.clearTimeout(searchTimer);
      searchTimer = window.setTimeout(() => {
        state.search = $('search-input').value.trim();
        loadGuests();
      }, 220);
    });

    $('gender-filter').addEventListener('change', () => {
      state.genderFilter = $('gender-filter').value;
      loadGuests();
    });

    document.querySelectorAll('.filter-pill').forEach((pill) => {
      pill.addEventListener('click', () => {
        state.filter = pill.getAttribute('data-filter') || 'all';
        document.querySelectorAll('.filter-pill').forEach((p) => p.classList.toggle('is-active', p === pill));
        loadGuests();
      });
    });

    document.querySelectorAll('[data-kpi-filter]').forEach((card) => {
      card.addEventListener('click', () => {
        const f = card.getAttribute('data-kpi-filter') || 'all';
        state.filter = f;
        document.querySelectorAll('.filter-pill').forEach((p) => {
          p.classList.toggle('is-active', p.getAttribute('data-filter') === f);
        });
        loadGuests();
      });
    });

    $('select-all-visible').addEventListener('change', (evt) => {
      const checked = evt.target.checked;
      const start = (state.page - 1) * PAGE_SIZE;
      const slice = state.guests.slice(start, start + PAGE_SIZE);
      for (const g of slice) {
        if (checked) state.selectedIds.add(g.id);
        else state.selectedIds.delete(g.id);
      }
      renderTable();
    });

    $('btn-prev-page').addEventListener('click', () => {
      if (state.page > 1) {
        state.page -= 1;
        renderTable();
      }
    });
    $('btn-next-page').addEventListener('click', () => {
      const totalPages = Math.max(1, Math.ceil(state.guests.length / PAGE_SIZE));
      if (state.page < totalPages) {
        state.page += 1;
        renderTable();
      }
    });

    // Bulk buttons
    document.querySelectorAll('[data-bulk-gender]').forEach((btn) => {
      btn.addEventListener('click', () => {
        runBulkOperation({ operation: 'set_gender', gender: btn.getAttribute('data-bulk-gender') });
      });
    });
    document.querySelectorAll('[data-bulk-salutation]').forEach((btn) => {
      btn.addEventListener('click', () => {
        runBulkOperation({ operation: 'set_salutation', salutation: btn.getAttribute('data-bulk-salutation') });
      });
    });
    document.querySelectorAll('[data-bulk-wa]').forEach((btn) => {
      btn.addEventListener('click', () => {
        runBulkOperation({ operation: 'set_wa_status', wa_status: btn.getAttribute('data-bulk-wa') });
      });
    });
    $('btn-bulk-delete').addEventListener('click', () => {
      const count = state.selectedIds.size;
      openConfirmModal(`Hapus ${count} tamu yang dipilih dari database?`, () => {
        runBulkOperation({ operation: 'delete' });
      });
    });

    // Modals open/close
    $('btn-open-add').addEventListener('click', () => openGuestModal(null));
    $('btn-open-import').addEventListener('click', () => {
      showEl($('import-feedback'), false);
      showEl($('import-modal'), true);
    });
    $('btn-empty-import').addEventListener('click', () => {
      showEl($('import-feedback'), false);
      showEl($('import-modal'), true);
    });
    $('btn-empty-reset').addEventListener('click', () => {
      state.filter = 'all';
      state.genderFilter = 'all';
      state.search = '';
      $('search-input').value = '';
      $('gender-filter').value = 'all';
      document.querySelectorAll('.filter-pill').forEach((p) => p.classList.toggle('is-active', p.getAttribute('data-filter') === 'all'));
      loadGuests();
    });
    $('btn-retry-load').addEventListener('click', loadGuests);
    $('btn-open-settings').addEventListener('click', openSettingsModal);

    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const modalId = btn.getAttribute('data-close-modal');
        if (modalId) showEl($(modalId), false);
      });
    });

    document.querySelectorAll('.modal-scrim').forEach((scrim) => {
      scrim.addEventListener('click', (evt) => {
        if (evt.target === scrim) showEl(scrim, false);
      });
    });

    // Guest modal live updates
    document.querySelectorAll('#modal-gender-group .seg-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        setModalGender(btn.getAttribute('data-gender-pick') || 'neutral', true);
      });
    });
    $('guest-salutation-preset').addEventListener('change', () => {
      const val = $('guest-salutation-preset').value;
      if (val !== '__custom__') {
        $('guest-salutation').value = val;
        updateGuestModalPreview();
      } else {
        $('guest-salutation').focus();
      }
    });
    ['guest-name', 'guest-salutation', 'guest-suffix', 'guest-display-mode'].forEach((id) => {
      const el = $(id);
      el.addEventListener('input', () => {
        if (id === 'guest-salutation') syncModalSalutationPreset(el.value.trim());
        updateGuestModalPreview();
      });
      el.addEventListener('change', updateGuestModalPreview);
    });

    $('guest-form').addEventListener('submit', handleGuestSubmit);
    $('btn-import-project-xlsx').addEventListener('click', runProjectImport);
    $('import-upload-form').addEventListener('submit', handleFileUploadImport);
    $('settings-form').addEventListener('submit', handleSettingsSubmit);

    $('confirm-cancel').addEventListener('click', () => {
      state.confirmCallback = null;
      showEl($('confirm-modal'), false);
    });
    $('confirm-accept').addEventListener('click', async () => {
      const cb = state.confirmCallback;
      state.confirmCallback = null;
      showEl($('confirm-modal'), false);
      if (typeof cb === 'function') await cb();
    });

    document.addEventListener('keydown', (evt) => {
      if (evt.key === 'Escape') {
        ['guest-modal', 'import-modal', 'settings-modal', 'confirm-modal'].forEach((id) => showEl($(id), false));
      }
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    bindEvents();
    bootstrapAuth();
  });
})();
