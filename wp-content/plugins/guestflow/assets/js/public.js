(function ($) {
  'use strict';
  function responseCopy(key, fallback) { return window.GFLOW?.responseCopy?.[key] || fallback; }

  var session = window.GFLOW?.codeSession;
  var sessionUntil = session ? Date.now() + session.remaining * 1000 : 0;
  var renewal;
  function renewCode() {
    if (!session) return Promise.resolve(false);
    if (renewal) return renewal;
    var en = GFLOW.language === 'en';
    var form = document.createElement('form');
    form.className = 'gflow-code-renew';
    var label = document.createElement('label');
    var input = document.createElement('input');
    var button = document.createElement('button');
    var feedback = document.createElement('p');
    label.textContent = en ? 'Invitation access code' : 'Kode akses undangan';
    input.type = 'password'; input.inputMode = 'numeric'; input.required = true;
    input.pattern = '[0-9]{4,6}'; input.maxLength = 6;
    button.type = 'submit'; button.textContent = en ? 'Continue' : 'Lanjutkan';
    feedback.setAttribute('role', 'status');
    label.append(input); form.append(label, button, feedback);
    var renewed = false;
    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (button.disabled) return;
      button.disabled = true;
      feedback.textContent = en ? 'Checking code…' : 'Memeriksa kode…';
      try {
        var response = await fetch(location.href, {
          method: 'POST', credentials: 'same-origin',
          body: new URLSearchParams({_gflow_code_renew:'1', _gflow_browser_nonce:session.nonce, gflow_guest_access_code:input.value})
        });
        var result = await response.json();
        if (result.success && result.data?.remaining > 0) {
          session = result.data;
          sessionUntil = Date.now() + session.remaining * 1000;
          renewed = true;
          form.closest('dialog')?.close();
          return;
        }
        feedback.textContent = result.data?.wait > 0
          ? (en ? 'Try again in ' : 'Coba lagi dalam ') + Math.ceil(result.data.wait / 60) + (en ? ' min.' : ' menit.')
          : result.data?.message || (en ? 'Access could not be verified.' : 'Akses belum dapat diverifikasi.');
      } catch (_) {
        feedback.textContent = en ? 'Access could not be verified. Check your connection or reopen the invitation.' : 'Akses belum dapat diverifikasi. Periksa koneksi atau buka ulang undangan.';
      } finally {
        button.disabled = false;
      }
    });
    renewal = GFLOWUI.show({
      title: en ? 'Access session expired' : 'Sesi akses berakhir',
      text: en ? 'Enter the invitation code to continue.' : 'Masukkan kembali kode undangan untuk melanjutkan.',
      content: form
    }).then(function () { return renewed; }).finally(function () { renewal = null; });
    input.focus();
    return renewal;
  }

  document.addEventListener('submit', function (event) {
    if (!session || Date.now() < sessionUntil || !event.target.matches('.gflow-form, form.elementor-form')) return;
    if (!event.target.matches('.gflow-form') && !event.target.querySelector('[name="form_fields[invitation_group_id]"]')) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    renewCode();
  }, true);

  function uuid() {
    if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
    var bytes = new Uint8Array(16);
    if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(bytes);
    else for (var i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256);
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    return Array.prototype.map.call(bytes, function (byte, index) {
      return ([4, 6, 8, 10].indexOf(index) !== -1 ? '-' : '') + ('0' + byte.toString(16)).slice(-2);
    }).join('');
  }

  function fillSubmissionUuid(scope, force) {
    $(scope).find('input[name="submission_uuid"], input[name="form_fields[submission_uuid]"]').each(function () {
      if (force || !this.value) this.value = uuid();
    });
  }

  document.addEventListener('submit',function(event){
    var form=event.target;if(!form.matches('form.elementor-form,form.gflow-form'))return;
    var field=form.querySelector('[name="form_fields[ucapan]"],[name="ucapan"]');if(!field||field.disabled)return;
    var message=field.value.trim(),english=window.GFLOW?.language==='en';
    var url=/(?:https?:\/\/|www\.|\b[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.(?:[\p{L}]{2,63}|xn--[a-z0-9-]{2,59})\b)/iu;
    var issue=Array.from(message).length<3||Array.from(message).length>1000?(english?'Please write 3–1,000 characters.':'Ucapan harus berisi 3–1.000 karakter.'):(url.test(message)?(english?'Messages cannot contain links.':'Ucapan tidak boleh mengandung tautan.'):'');
    field.setCustomValidity(issue);if(issue){event.preventDefault();event.stopImmediatePropagation();field.reportValidity();}
  },true);
  document.addEventListener('input',function(event){if(event.target.matches('[name="form_fields[ucapan]"],[name="ucapan"]'))event.target.setCustomValidity('');});
  document.addEventListener('submit', function (event) { fillSubmissionUuid(event.target, false); initGuestIdentity(event.target); var field=event.target.querySelector('[name="form_fields[submission_uuid]"],[name="submission_uuid"]'); if(field)event.target.dataset.gflowSubmittedUuid=field.value; }, true);

  $(function () {
    fillSubmissionUuid(document, false);
    initWishTrap(document);
    initGuestIdentity(document);
    initPersonalName(document);
    initRsvpClosure(document);
    initRsvpStatus(document);
    initReadOnlyPreview(document);
    initWishStatus(document);
    initRsvpSummary(document);
    initGroupCapacity(document);
    initEventAttendance(document);
    initRsvpPlaceholders(document);
    initLists(document);
    if (window.MutationObserver) {
      new MutationObserver(function (changes) {
        changes.forEach(function (change) { Array.prototype.forEach.call(change.addedNodes, function (node) { if (node.nodeType === 1) { fillSubmissionUuid(node, false); initWishTrap(node); initGuestIdentity(node); initPersonalName(node); initRsvpClosure(node); initRsvpStatus(node); initReadOnlyPreview(node); initWishStatus(node); initRsvpSummary(node); initGroupCapacity(node); initEventAttendance(node); initRsvpPlaceholders(node); initLists(node); } }); });
      }).observe(document.body, { childList: true, subtree: true });
    }
  });

  function initWishTrap(scope) {
    $(scope).find('form.elementor-form').add($(scope).filter('form.elementor-form')).each(function(){
      if(!this.querySelector('[name="form_fields[ucapan]"]')||!this.querySelector('[name="form_fields[invitation_group_id]"]')||this.querySelector('[name="form_fields[gflow_website]"]'))return;
      var field=document.createElement('input');field.type='text';field.name='form_fields[gflow_website]';field.tabIndex=-1;field.autocomplete='off';field.setAttribute('aria-hidden','true');field.className='gflow-hp';this.appendChild(field);
    });
  }

  function initGuestIdentity(scope) {
    if (!window.GFLOWGuestIdentity) return;
    var uid = new URLSearchParams(window.location.search).get('guest') || new URLSearchParams(window.location.search).get('guest_uid') || '';
    if (!/^[A-Za-z0-9_-]{1,32}$/.test(uid)) return;
    $(scope).find('form.elementor-form,form.gflow-form').add($(scope).filter('form.elementor-form,form.gflow-form')).each(function () {
      var form = this;
      var group = form.querySelector('input[name="form_fields[invitation_group_id]"],input[name="invitation_group_id"]');
      if (!group || group.value !== window.GFLOWGuestIdentity.group) return;
      var fieldName = form.classList.contains('elementor-form') ? 'form_fields[guest_uid]' : 'guest_uid';
      var field = Array.prototype.find.call(form.querySelectorAll('input[name="guest_uid"],input[name="form_fields[guest_uid]"]'), function (item) { return item.name === fieldName; });
      if (!field) { field = document.createElement('input'); field.type = 'hidden'; field.name = fieldName; form.appendChild(field); }
      field.value = uid;
    });
  }

  function initPersonalName(scope) {
    if (!window.GFLOWPersonalGuest) return;
    $(scope).find('form.elementor-form,form.gflow-form').add($(scope).filter('form.elementor-form,form.gflow-form')).each(function () {
      var form = this;
      var group = form.querySelector('input[name="form_fields[invitation_group_id]"],input[name="invitation_group_id"]');
      if (!group || group.value !== window.GFLOWPersonalGuest.group) return;
      var name = form.querySelector('input[name="form_fields[nama]"],input[name="nama"]');
      if (!name) return;
      name.value = window.GFLOWPersonalGuest.name;
      name.readOnly = true;
      name.setAttribute('aria-readonly', 'true');
    });
  }

  function initRsvpClosure(scope) {
    var status = window.GFLOWRSVPClosure;
    if (!status || (!status.closed && !status.reminder)) return;
    $(scope).find('form.elementor-form,form.gflow-form').add($(scope).filter('form.elementor-form,form.gflow-form')).each(function () {
      var form = this;
      if (form.dataset.gflowRsvpClosure) return;
      var group = form.querySelector('input[name="form_fields[invitation_group_id]"],input[name="invitation_group_id"]');
      var attendance = form.querySelector('[name="form_fields[konfirmasi_kehadiran]"],[name="konfirmasi_kehadiran"]');
      var rsvpGroup = form.querySelector('input[name="form_fields[rsvp_group]"],input[name="rsvp_group"]');
      if (!group || group.value !== status.group || !attendance || (rsvpGroup ? rsvpGroup.value : 'utama') !== status.rsvpGroup) return;
      form.dataset.gflowRsvpClosure = '1';
      var panel = document.createElement('div'); panel.className = 'gflow-rsvp-result gflow-rsvp-closed';
      if (!status.closed) { panel.className='gflow-rsvp-result gflow-rsvp-reminder';panel.textContent=status.reminder;form.parentNode.insertBefore(panel,form);return; }
      var title = document.createElement('strong'); title.textContent = status.language === 'en' ? 'RSVP Closed' : 'RSVP Ditutup'; panel.appendChild(title);
      if (status.message) { var detail = document.createElement('p'); detail.textContent = status.message; panel.appendChild(detail); }
      form.parentNode.insertBefore(panel, form); form.hidden = true;
    });
  }

  function initWishStatus(scope) {
    var state=window.GFLOWWishStatus;
    if(!state)return;
    $(scope).find('form.elementor-form,form.gflow-form').add($(scope).filter('form.elementor-form,form.gflow-form')).each(function(){
      var form=this,group=form.querySelector('[name="form_fields[invitation_group_id]"],[name="invitation_group_id"]'),message=form.querySelector('[name="form_fields[ucapan]"],[name="ucapan"]');
      if(!group||group.value!==state.group||!message||form.dataset.gflowWishBound)return;
      form.dataset.gflowWishBound='1';
      function locked(success){if(form.dataset.gflowWishLocked)return;form.dataset.gflowWishLocked='1';var panel=document.createElement('div');panel.className='gflow-rsvp-result gflow-wish-result';panel.setAttribute('role','status');panel.textContent=responseCopy(success?'wish_sent':'wish_locked',window.GFLOW?.language==='en'?(success?'Thank you, your message has been sent.':'You have already sent a message for this invitation.'):(success?'Terima kasih, ucapan Anda sudah terkirim.':'Anda sudah mengirim ucapan untuk undangan ini.'));form.parentNode.insertBefore(panel,form);form.hidden=true;}
      if(state.locked)locked(false);
      $(form).on('submit_success',function(){locked(true);});
      $(form).on('gflow_wish_success',function(){locked(true);});
    });
  }

  function initReadOnlyPreview(scope) {
    if(!window.GFLOWPreview)return;
    $(scope).find('form.elementor-form,form.gflow-form').add($(scope).filter('form.elementor-form,form.gflow-form')).each(function(){
      var form=this,group=form.querySelector('[name="form_fields[invitation_group_id]"],[name="invitation_group_id"]');
      if(!group||group.value!==window.GFLOWPreview.group||form.dataset.gflowReadOnlyPreview)return;
      if(!form.querySelector('[name="form_fields[konfirmasi_kehadiran]"],[name="form_fields[ucapan]"],[name="konfirmasi_kehadiran"],[name="ucapan"]'))return;
      form.dataset.gflowReadOnlyPreview='1';
      form.querySelectorAll('button[type=submit],input[type=submit],button:not([type])').forEach(function(button){button.disabled=true;button.setAttribute('aria-disabled','true')});
      var note=document.createElement('p');note.className='gflow-preview-notice';note.textContent=window.GFLOW?.language==='en'?'Preview only. RSVP and wishes cannot be sent.':'Mode preview. RSVP dan ucapan tidak dapat dikirim.';form.appendChild(note);
      form.addEventListener('submit',function(e){e.preventDefault();e.stopImmediatePropagation()},true);
    });
  }
  if(window.GFLOWPreview){
    var previewCfg=window.GFLOWPreview,previewStart=performance.now(),previewDuration=Math.max(0,(previewCfg.expires-(previewCfg.server_now||Date.now()/1000))*1000),previewEnded=false;
    function endPreview(){if(previewEnded)return;previewEnded=true;var copy=previewCfg.invalid||{},screen=document.createElement('main');screen.style.cssText='min-height:100vh;display:grid;place-content:center;text-align:center;padding:24px;background:#f6f8f7;color:#24332d;font-family:system-ui';var title=document.createElement('h1'),message=document.createElement('p');title.textContent=copy.title||'Link tidak valid';message.textContent=copy.message||'Sesi preview telah berakhir. Buka preview baru dari dashboard.';screen.append(title,message);document.body.replaceChildren(screen);document.title=title.textContent;}
    function checkPreview(){if(performance.now()-previewStart>=previewDuration)endPreview();}
    setTimeout(endPreview,Math.min(previewDuration,2147483647));document.addEventListener('visibilitychange',checkPreview);window.addEventListener('pageshow',checkPreview);
  }

  function initRsvpStatus(scope) {
    if (!window.GFLOWRsvpStatus) return;
    var status = window.GFLOWRsvpStatus;
    $(scope).find('form.elementor-form').add($(scope).filter('form.elementor-form')).each(function () {
      var form = this;
      if (form.dataset.gflowRsvpStatus) return;
      var group = form.querySelector('input[name="form_fields[invitation_group_id]"]');
      var attendance = form.querySelector('[name="form_fields[konfirmasi_kehadiran]"]');
      if (!group || group.value !== status.group || !attendance) return;
      if(status.canRetryCombined&&form.querySelector('[name="form_fields[ucapan]"]'))return;
      form.dataset.gflowRsvpStatus = '1';
      var english = window.GFLOW?.language === 'en';
      var panel = document.createElement('div'); panel.className = 'gflow-rsvp-result';
      var title = document.createElement('strong'); title.textContent = responseCopy('saved',english ? 'Your RSVP is saved' : 'RSVP Anda sudah tersimpan'); panel.appendChild(title);
      if(status.name){var name=document.createElement('p');name.textContent=(responseCopy('name',english?'Name:':'Nama:')+' ')+status.name;panel.appendChild(name);}
      (status.guestInfos||[]).forEach(function(entry){var info=document.createElement('p');info.textContent=entry.label+': '+entry.value;panel.appendChild(info);});
      if(status.guestInfo){var info=document.createElement('p');info.textContent=(status.guestInfoLabel||(english?'Additional information':'Informasi tambahan'))+': '+status.guestInfo;panel.appendChild(info);}
      var detail = document.createElement('p'); detail.textContent = (responseCopy('response',english ? 'Response:' : 'Jawaban:') + ' ') + status.attendanceLabel + (status.guestCount === null ? '' : ' · ' + status.guestCount + (' ' + responseCopy('people',english ? 'guest(s)' : 'orang'))); panel.appendChild(detail);
      if(status.events&&status.events.length){var events=document.createElement('p');events.textContent=responseCopy('events',english?'Events:':'Acara dihadiri:')+' '+status.events.join(' + ');panel.appendChild(events);}
      var help = document.createElement('p'); help.textContent = responseCopy('help',english ? 'Need to change your response? Contact the inviter.' : 'Ingin mengubah jawaban? Hubungi pengundang.'); panel.appendChild(help);
      form.parentNode.insertBefore(panel, form); form.hidden = true;
      $(form).on('submit_success', function () { window.location.reload(); });
    });
  }

  function initRsvpSummary(scope) {
    $(scope).find('form.elementor-form').add($(scope).filter('form.elementor-form')).each(function () {
      var form = this;
      if (form.dataset.gflowSummary || !form.querySelector('[name="form_fields[konfirmasi_kehadiran]"]') || !form.querySelector('[name="form_fields[invitation_group_id]"]')) return;
      form.dataset.gflowSummary = '1';
      $(form).on('submit_success', function () {
        var read = function (name) { var field = form.querySelector('[name="form_fields[' + name + ']"]'); return field ? field.value : ''; };
        var uuidValue = form.dataset.gflowSubmittedUuid || read('submission_uuid');
        var panel = form.parentNode.querySelector('.gflow-rsvp-result[data-gflow-submitted]');
        if (!panel) { panel = document.createElement('div'); panel.className = 'gflow-rsvp-result'; panel.dataset.gflowSubmitted = '1'; form.parentNode.insertBefore(panel, form.nextSibling); }
        var english = window.GFLOW?.language === 'en';
        panel.textContent = responseCopy('loading',english ? 'RSVP saved. Loading your response…' : 'RSVP tersimpan. Memuat ringkasan jawaban…');
        $.post(GFLOW.ajaxUrl, {action:'gflow_rsvp_summary',nonce:GFLOW.nonce,gflow_source_post:read('gflow_source_post'),gflow_source_nonce:read('gflow_source_nonce'),submission_uuid:uuidValue,invitation_group_id:read('invitation_group_id'),guest_uid:read('guest_uid'),guest_token:read('guest_token'),rsvp_group:read('rsvp_group')}).done(function (response) {
          if (!response.success || !response.data) { panel.textContent = responseCopy('unavailable',english ? 'RSVP saved. Refresh to view the response; do not submit again.' : 'RSVP tersimpan. Segarkan halaman untuk melihat jawaban; jangan kirim ulang.'); return; }
          var summary = response.data;
          panel.textContent = '';
          var title = document.createElement('strong'); title.textContent = responseCopy('saved',english ? 'Your RSVP is saved' : 'RSVP Anda sudah tersimpan'); panel.appendChild(title);
          if(summary.name){var name=document.createElement('p');name.textContent=(responseCopy('name',english?'Name:':'Nama:')+' ')+summary.name;panel.appendChild(name);}
          (summary.guest_infos||[]).forEach(function(entry){var info=document.createElement('p');info.textContent=entry.label+': '+entry.value;panel.appendChild(info);});
          if(summary.guest_info){var info=document.createElement('p');info.textContent=(summary.guest_info_label||(english?'Additional information':'Informasi tambahan'))+': '+summary.guest_info;panel.appendChild(info);}
          var detail = document.createElement('p'); detail.textContent = (responseCopy('response',english ? 'Response:' : 'Jawaban:') + ' ') + summary.attendance + ' · ' + summary.guest_count + (' ' + responseCopy('people',english ? 'guest(s)' : 'orang')); panel.appendChild(detail);
          if (summary.events && summary.events.length) { var events = document.createElement('p'); events.textContent = (responseCopy('events',english ? 'Events:' : 'Acara dihadiri:') + ' ') + summary.events.join(' + '); panel.appendChild(events); }
          var help = document.createElement('p'); help.textContent = responseCopy('help',english ? 'Need to change your response? Contact the inviter.' : 'Ingin mengubah jawaban? Hubungi pengundang.'); panel.appendChild(help);
          form.hidden = true;
        }).fail(function () { panel.textContent = responseCopy('unavailable',english ? 'RSVP saved. Refresh to view the response; do not submit again.' : 'RSVP tersimpan. Segarkan halaman untuk melihat jawaban; jangan kirim ulang.'); });
      });
    });
  }

  function initGroupCapacity(scope) {
    var group = window.GFLOWGroupGuest;
    if (!group) return;
    $(scope).find('form.elementor-form').add($(scope).filter('form.elementor-form')).each(function () {
      var form = this;
      if (form.dataset.gflowGroupCapacity || !form.querySelector('[name="form_fields[konfirmasi_kehadiran]"]')) return;
      var identity = form.querySelector('[name="form_fields[invitation_group_id]"]');
      if (!identity || identity.value !== group.group) return;
      form.dataset.gflowGroupCapacity = '1';
      var note = document.createElement('p'); note.className = 'gflow-group-capacity';
      var english = window.GFLOW?.language === 'en';
      note.textContent = group.capacity == null ? (english ? 'Group: ' + group.name + ' · Member count not set; contact your host.' : 'Grup: ' + group.name + ' · Jumlah anggota belum diatur; hubungi pengundang.') : Number(group.remaining) <= 0 ? (english ? 'Group: ' + group.name + ' · Member limit reached; contact your host.' : 'Grup: ' + group.name + ' · Batas anggota penuh; hubungi pengundang.') : (english ? 'Group: ' + group.name + ' · Remaining member slots: ' + group.remaining : 'Grup: ' + group.name + ' · Sisa kuota anggota: ' + group.remaining);
      form.insertBefore(note, form.firstChild);
      if (group.capacity == null || Number(group.remaining) <= 0) form.querySelectorAll('button[type="submit"],input[type="submit"]').forEach(function (button) { button.disabled = true; });
    });
  }

  function initRsvpPlaceholders(scope) {
    var copy = window.GFLOWRsvpFormCopy || {};
    var english = window.GFLOW?.language === 'en';
    $(scope).find('form.elementor-form').add($(scope).filter('form.elementor-form')).each(function () {
      var form = this;
      var select = form.querySelector('select[name="form_fields[konfirmasi_kehadiran]"]');
      if (select && !select.dataset.gflowPlaceholder) {
        select.dataset.gflowPlaceholder = '1';
        var hint = document.createElement('option');
        hint.value = '';
        hint.textContent = copy.confirmPlaceholder || (english ? '-- Select attendance --' : '-- Pilih kehadiran --');
        hint.disabled = true;
        select.add(hint, 0);
        if (!select.value || select.selectedIndex === 1) select.selectedIndex = 0;
        select.required = true;
      }
      var manual = form.querySelector('input[type="number"][name="form_fields[jumlah_tamu_manual]"]');
      if (manual && !manual.dataset.gflowPlaceholder) {
        manual.dataset.gflowPlaceholder = '1';
        manual.placeholder = copy.manualGuestPlaceholder || (english ? 'Enter the number of guests attending' : 'Isi jumlah tamu yang akan datang');
      }
    });
  }

  function initEventAttendance(scope) {
    $(scope).find('form.elementor-form').add($(scope).filter('form.elementor-form')).each(function () {
      var form = this;
      if (form.dataset.gflowEventAttendance) return;
      var group = form.querySelector('.elementor-field-group-acara_dihadiri');
      var attendance = form.querySelector('[name="form_fields[konfirmasi_kehadiran]"]');
      if (!group || !attendance) return;
      form.dataset.gflowEventAttendance = '1';
      var choices = group.querySelectorAll('input,select');
      Array.prototype.forEach.call(choices, function (choice) { choice.required = false; });
      var english = window.GFLOW?.language === 'en';
      var eventChoice = group.querySelector('input[type="checkbox"],input[type="radio"],select');
      var previousCount = '';
      function selectedValue() {
        var selected = form.querySelector('input[name="form_fields[konfirmasi_kehadiran]"]:checked');
        return selected ? selected.value : (attendance.tagName === 'SELECT' ? attendance.value : '');
      }
      function activeCount() {
        return Array.prototype.find.call(form.querySelectorAll('[name="form_fields[jumlah_tamu_pilihan]"],[name="form_fields[jumlah_tamu_manual]"],[name="form_fields[jumlah_tamu]"]'), function (field) {
          var wrapper = field.closest('.elementor-field-group');
          return !field.disabled && !(wrapper && wrapper.hidden) && (field.type !== 'radio' || field.checked);
        });
      }
      function clearEvents() {
        Array.prototype.forEach.call(choices, function (choice) {
          choice.setCustomValidity('');
          if (choice.type === 'checkbox' || choice.type === 'radio') choice.checked = false;
          else if (choice.tagName === 'SELECT') choice.selectedIndex = 0;
        });
      }
      function sync() {
        var value = selectedValue();
        var meaning = ((window.GFLOWAddons?.attendance || {})[value] || {}).status;
        var attending = meaning ? meaning === 'attending' : (value === 'yes' || value === 'hadir' || value.indexOf('hadir_') === 0);
        var notAttending = meaning ? meaning === 'not_attending' : (value === 'no' || value === 'tidak_hadir');
        // Before the guest chooses, leave the fields visible as configured in Elementor.
        group.hidden = notAttending;
        group.style.display = notAttending ? 'none' : '';
        if (notAttending) {
          clearEvents();
          var count = form.querySelector('[name="form_fields[gflow_addon_context]"]') ? null : activeCount();
          if (count) {
            if (Number(count.value) > 0) previousCount = count.value;
            if (count.tagName === 'SELECT' && !count.querySelector('option[value="0"]')) {
              var zero = document.createElement('option'); zero.value = '0'; zero.textContent = '0'; count.add(zero, 0);
            }
            count.value = '0';
            if (count.type === 'number') count.min = '0';
            count.setCustomValidity('');
            count.dispatchEvent(new Event('change', { bubbles: false }));
            count.disabled = true;
            count.setAttribute('aria-disabled', 'true');
          }
        } else if (attending) {
          var active = form.querySelector('[name="form_fields[gflow_addon_context]"]') ? null : activeCount();
          if (active) {
            active.disabled = false;
            active.removeAttribute('aria-disabled');
            if (active.type === 'number') active.min = '1';
            if (active.value === '0' && previousCount) active.value = previousCount;
            active.setCustomValidity('');
          }
        }
      }
      form.addEventListener('change', function (event) { if (event.target.name === 'form_fields[konfirmasi_kehadiran]') sync(); });
      form.addEventListener('input', function (event) {
        if (event.target === activeCount() || event.target.closest('.elementor-field-group-acara_dihadiri')) {
          event.target.setCustomValidity('');
        }
      });
      form.addEventListener('change', function (event) {
        if (event.target === activeCount()) event.target.setCustomValidity('');
        if (event.target.closest('.elementor-field-group-acara_dihadiri')) {
          Array.prototype.forEach.call(choices, function (choice) { choice.setCustomValidity(''); });
        }
      });
      form.addEventListener('submit', function (event) {
        var value = selectedValue();
        var meaning = ((window.GFLOWAddons?.attendance || {})[value] || {}).status;
        var attending = meaning ? meaning === 'attending' : (value === 'yes' || value === 'hadir' || value.indexOf('hadir_') === 0);
        if (!attending) return;
        var count = activeCount();
        if (count && (!Number.isInteger(Number(count.value)) || Number(count.value) < 1)) count.setCustomValidity(english ? 'Enter at least 1 guest.' : 'Isi jumlah tamu minimal 1 orang.');
        var hasEvent = Array.prototype.some.call(choices, function (choice) {
          return choice.type === 'checkbox' || choice.type === 'radio' ? choice.checked : !!choice.value;
        });
        if (eventChoice && !hasEvent) eventChoice.setCustomValidity(english ? 'Select an event to attend.' : 'Pilih acara yang akan dihadiri.');
        if ((count && !count.checkValidity()) || (eventChoice && !eventChoice.checkValidity())) {
          event.preventDefault(); event.stopImmediatePropagation(); form.reportValidity();
        }
      }, true);
      // A preselected "Tidak Hadir" must not submit stale event/count values.
      if (selectedValue() === 'no' || selectedValue() === 'tidak_hadir') sync();
    });
  }

  function initLists(scope) {
    $(scope).find('.gflow-list').add($(scope).filter('.gflow-list')).each(function () {
      var $list = $(this);
      if ($list.data('gflowState')) return;
      var items = $list.find('.gflow-list__items')[0];
      var state = {busy:false, failed:false, offset:items.querySelectorAll('.gflow-wish').length, total:Number($list.attr('data-total')) || 0, generation:0};
      $list.data('gflowState', state);
      if ($list.attr('data-mode') === 'scroll') {
        items.addEventListener('scroll', function () { maybeLoad($list); }, {passive:true});
        if (window.ResizeObserver) {
          var observer = new ResizeObserver(function () {
            if (!document.documentElement.contains(items)) { observer.disconnect(); return; }
            maybeLoad($list);
          });
          observer.observe(items);
        }
        requestAnimationFrame(function () { maybeLoad($list); });
      }
    });
  }

  function maybeLoad($list) {
    var state = $list.data('gflowState'), items = $list.find('.gflow-list__items')[0];
    if (!state || state.busy || state.failed || state.finished || state.offset >= state.total || !items.clientHeight) return;
    if ($list.attr('data-mode') === 'scroll' && items.scrollHeight - items.scrollTop - items.clientHeight < 100) requestList($list, true);
  }

  function requestList($list, append) {
    initLists($list[0]);
    var state = $list.data('gflowState');
    var copy = $list.data('copy');
    if (append && (state.busy || state.finished)) return;
    // A new submission supersedes an in-flight page, preventing stale append results.
    if (!append && state.xhr) { state.generation++; state.xhr.abort(); }
    var generation = ++state.generation;
    state.busy = true; state.failed = false;
    var $items = $list.find('.gflow-list__items');
    var $button = $list.find('.gflow-load-more');
    var $status = $list.find('.gflow-list__status');
    var offset = append ? state.offset : 0;
    state.retryAppend = append;
    $items.attr('aria-busy', 'true');
    $list.find('.gflow-list__retry').prop('hidden', true);
    $status.removeClass('is-error').prop('hidden', false).text(copy.loading);
    $button.prop('disabled', true).text(copy.loading);
    function error(message) {
      state.failed = true;
      $status.addClass('is-error').text(copy.error).prop('hidden', false);
      $list.find('.gflow-list__retry').prop('hidden', false);
    }
    state.xhr = $.post(GFLOW.ajaxUrl, {
      action: 'gflow_list_wishes', nonce: GFLOW.nonce, source_post: $list.attr('data-source-post') || GFLOW.post, bubble_scope: $list.attr('data-bubble-scope') || 'all', bubble_context: $list.attr('data-bubble-context') || '', guest_uid: GFLOW.guest, preview_uid: GFLOW.guest, list_source_nonce: GFLOW.listSourceNonce,
      group: $list.data('group'), limit: $list.data('limit'),
      order: $list.data('order'), offset: offset
    }).done(function (response) {
      if (generation !== state.generation) return;
      if (!response.success) { error(response.data?.message); return; }
      var data = response.data;
      if (!append) { $items.empty(); $items[0].scrollTop = 0; }
      var seen = new Set($items.children('.gflow-wish').map(function () { return this.getAttribute('data-wish-id'); }).get());
      // Concurrent arrivals can shift an offset page. Never show the same bubble twice.
      $($.parseHTML(data.html, document, false)).filter('.gflow-wish').each(function () {
        var id = this.getAttribute('data-wish-id');
        if (!seen.has(id)) { seen.add(id); $items.append(this); }
      });
      $items.find('time[data-age]').each(function () {
        var age = Math.max(0, Number(this.dataset.age)), text = copy.now;
        var units = {year:31536000, month:2592000, week:604800, day:86400, hour:3600, minute:60};
        for (var unit in units) if (age >= units[unit]) { var count = Math.floor(age / units[unit]); text = copy[unit + (count === 1 ? '' : '_plural')].replace(/\{count\}/g, count); break; }
        this.textContent = text;
      });
      state.offset = Number(data.next_offset); state.total = Number(data.total);
      state.finished = !data.has_more;
      $list.find('.gflow-empty').prop('hidden', response.data.total > 0);
      $button.prop('hidden', state.finished);
      $status.removeClass('is-error').text(state.finished && state.total ? copy.end : '').prop('hidden', !state.finished || !state.total);
    }).fail(function (xhr, status) { if (generation !== state.generation || status === 'abort') return;
      error();
      if (session && xhr.responseJSON?.data?.code === 'gflow_passcode') {
        renewCode().then(function (ok) { if (ok && generation === state.generation) requestList($list, append); });
      } })
      .always(function () {
        if (generation !== state.generation) return;
        state.busy = false; state.xhr = null;
        $items.attr('aria-busy', 'false');
        $button.prop('disabled', false).text(copy.more);
        if (!state.failed) requestAnimationFrame(function () { maybeLoad($list); });
      });
    return state.xhr;
  }

  $(document).on('click', '.gflow-load-more', function () { requestList($(this).closest('.gflow-list'), true); });
  $(document).on('click', '.gflow-list__retry', function () { var $list = $(this).closest('.gflow-list'); requestList($list, $list.data('gflowState').retryAppend); });

  $(document).on('submit', '.gflow-form', function (event) {
    event.preventDefault();
    var $form = $(this), $notice = $form.find('.gflow-form__notice'), data = $form.serializeArray();
    data.push({ name: 'action', value: 'gflow_submit_wish' }, { name: 'nonce', value: GFLOW.nonce });
    $form.find('button').prop('disabled', true);
    $.post(GFLOW.ajaxUrl, data).done(function (response) {
      $notice.empty(); GFLOWUI.toast(response.data.message, response.success ? 'success' : 'error');
      if (response.success) {
        if(window.GFLOWWishStatus)$form.trigger('gflow_wish_success');
        $form[0].reset();
        fillSubmissionUuid($form, true);
        var group = String($form.find('[name=invitation_group_id]').val());
        $('.gflow-list').filter(function () { return String($(this).data('group')) === group; }).each(function () { requestList($(this), false); });
      }
    }).fail(function (xhr) { $notice.empty(); if (session && xhr.responseJSON?.data?.code === 'gflow_passcode') renewCode(); else GFLOWUI.toast(xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : GFLOW.i18n.error, 'error'); })
      .always(function () { $form.find('button').prop('disabled', false); });
  });

  $(document).on('submit_success', function () {
	fillSubmissionUuid(document, true);
    $('.gflow-list').each(function () { requestList($(this), false); });
  });
})(jQuery);
