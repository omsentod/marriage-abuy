(function () {
  'use strict';
  let stack, dialogId = 0;
  function offset() {
    const bar = document.getElementById('wpadminbar');
    document.documentElement.style.setProperty('--gflow-toast-top', (Math.max(0, bar ? bar.getBoundingClientRect().bottom : 0) + 12) + 'px');
  }
  function toast(message, type = 'success') {
    if (!message) return;
    if (!stack) {
      stack = document.createElement('div'); stack.className = 'gflow-toast-stack';
      document.body.append(stack);
      window.addEventListener('resize', offset); window.addEventListener('scroll', offset, {passive:true});
    }
    offset();
    if (Array.from(stack.children).some(el => el.dataset.message === String(message))) return;
    const item = document.createElement('div'), text = document.createElement('span'), close = document.createElement('button');
    item.className = 'gflow-toast gflow-toast--' + (type === 'error' ? 'error' : 'success');
    item.dataset.message = String(message); item.setAttribute('role', type === 'error' ? 'alert' : 'status');
    text.textContent = message; close.type = 'button'; close.textContent = '×'; close.setAttribute('aria-label', 'Tutup notifikasi');
    item.append(text, close); stack.append(item);
    while (stack.children.length > 3) stack.firstElementChild.remove();
    let timer;
    const pause = () => clearTimeout(timer);
    const resume = () => { pause(); timer = setTimeout(() => item.remove(), type === 'error' ? 6000 : 3000); };
    close.addEventListener('click', () => { pause(); item.remove(); });
    item.addEventListener('mouseenter', pause); item.addEventListener('mouseleave', resume);
    item.addEventListener('focusin', pause); item.addEventListener('focusout', resume); resume();
  }
  function dialog(options) {
    const previous = Array.from(document.querySelectorAll('dialog[open]')).at(-1);
    previous?.classList.add('gflow-dialog-suspended');
    const trigger = document.activeElement;
    return new Promise(resolve => {
      const panel = document.createElement('dialog'), head = document.createElement('div'), title = document.createElement('h2'), close = document.createElement('button'), body = document.createElement('div');
      panel.className = 'gflow-dialog' + (options.confirm ? ' gflow-action-confirmation' : ''); if (options.width) panel.style.width = options.width + 'px';
      title.id = 'gflow-dialog-title-' + (++dialogId); title.textContent = options.title;
      panel.setAttribute('aria-labelledby', title.id); head.className = 'gflow-dialog-head';
      close.type = 'button'; close.className = 'gflow-dialog-close'; close.textContent = '×'; close.setAttribute('aria-label', options.closeLabel || 'Tutup dialog');
      body.className = 'gflow-dialog-body';
      if (options.content) body.append(options.content);
      if (options.text) { const p = document.createElement('p'); p.textContent = options.text; body.append(p); }
      head.append(title, close); panel.append(head, body);
      let input, pending = false, result = {isConfirmed:false};
      if (options.confirm) {
        const actions = document.createElement('div'), cancel = document.createElement('button'), yes = document.createElement('button'), error = document.createElement('p');
        if (options.input) {
          const label = document.createElement('label'); label.textContent = 'Ketik Invitation ID: ' + options.inputPlaceholder;
          input = document.createElement('input'); input.type = 'text'; input.autocomplete = 'off'; input.placeholder = options.inputPlaceholder;
          label.append(input); body.append(label);
        }
        actions.className = 'gflow-dialog-actions'; cancel.type = yes.type = 'button'; cancel.textContent = options.cancelButtonText || 'Batal'; yes.textContent = options.confirmButtonText || 'Setuju';
        yes.className = 'gflow-dialog-confirm' + (options.danger ? ' is-danger' : '');
        cancel.addEventListener('click', () => panel.close());
        error.className = 'gflow-dialog-error';
        error.setAttribute('role','alert');
        if (input || options.onConfirm) body.append(error);
        yes.addEventListener('click', async () => {
          if (pending) return;
          const value = input ? input.value : undefined;
          const invalid = options.inputValidator ? options.inputValidator(value) : undefined;
          if (invalid) { error.textContent = invalid; input.setAttribute('aria-invalid', 'true'); input.focus(); return; }
          if (options.onConfirm) {
            pending = true;
            yes.disabled = cancel.disabled = close.disabled = true;
            error.textContent = '';
            try { await options.onConfirm(value); }
            catch (failure) {
              error.textContent = failure.message;
              return;
            } finally {
              pending = false;
              yes.disabled = cancel.disabled = close.disabled = false;
            }
          }
          result = {isConfirmed:true, value}; panel.close();
        });
        actions.append(cancel, yes); panel.append(actions);
        cancel.autofocus = true;
      } else close.autofocus = true;
      close.addEventListener('click', () => panel.close());
      panel.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
      panel.addEventListener('click', event => { if (!pending && event.target === panel) { const rect = panel.getBoundingClientRect(); if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) panel.close(); } });
      panel.addEventListener('close', () => {
        panel.remove();
        previous?.classList.remove('gflow-dialog-suspended');
        if (trigger?.isConnected) trigger.focus({preventScroll:true});
        resolve(result);
      }, {once:true});
      document.body.append(panel); panel.showModal();
    });
  }
  async function ask(message, button, onConfirm) {
    const en = document.documentElement.lang.toLowerCase().startsWith('en');
    const question = message.indexOf('?');
    const title = question < 0 ? (en ? 'Confirm action' : 'Konfirmasi tindakan') : message.slice(0, question + 1).trim();
    const description = question < 0 ? message : message.slice(question + 1).trim();
    const present = window.GFLOWUI.clientConfirm || dialog;
    const result = await present({
      title, text:description, confirm:true, onConfirm,
      danger:/^(hapus|delete|remove|buang|discard|reset)/i.test(title),
      cancelButtonText:en ? 'Cancel' : 'Batal',
      closeLabel:en ? 'Close dialog' : 'Tutup dialog',
      confirmButtonText:button || (en ? 'Continue' : 'Lanjutkan')
    });
    return result.isConfirmed;
  }
  const formConfirmations = new WeakMap();
  function confirmSubmit(event, key, message, button) {
    if (event.defaultPrevented) return false;
    const form = event.target;
    let state = formConfirmations.get(form);
    if (state?.approved.has(key)) return true;
    event.preventDefault();
    if (state?.pending) return false;
    if (!state) {
      state = {approved:new Set(),pending:false};
      formConfirmations.set(form,state);
    }
    const submitter = event.submitter;
    state.pending = true;
    ask(message,button).then(confirmed => {
      state.pending = false;
      if (confirmed && form.isConnected) {
        state.approved.add(key);
        form.requestSubmit(submitter || undefined);
      }
    }).finally(() => { if (!state.pending) formConfirmations.delete(form); });
    return false;
  }
  document.addEventListener('submit',event => {
    const message = event.submitter?.dataset.gflowConfirm;
    if (message) confirmSubmit(event,'submitter',message,event.submitter.textContent.trim());
  },true);
  window.GFLOWUI = {toast, ask, confirmSubmit, confirm:options => dialog({...options, confirm:true}), show:dialog};
  function boot() {
    document.querySelectorAll('[data-gflow-toast]').forEach(node => {
      toast(node.textContent.trim(), node.dataset.gflowToast); node.remove();
    });
    try {
      const key = 'gflow-toast:' + location.pathname + location.search;
      const flash = sessionStorage.getItem(key);
      if (flash) { sessionStorage.removeItem(key); toast(flash); }
    } catch (_) { /* Storage may be disabled; regular notifications still work. */ }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
