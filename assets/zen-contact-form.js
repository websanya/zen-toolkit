(() => {
  'use strict';
  document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('form.hf-form[data-slug="contact"]')) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (form.dataset.zenSending === 'true') return;
    const notify = (name) => form.dispatchEvent(new CustomEvent(`hf-${name}`));
    const message = (text, type) => {
      form.querySelectorAll('.hf-message').forEach((node) => node.remove());
      const node = document.createElement('p');
      node.className = `hf-message hf-message-${type}`;
      node.setAttribute('role', type === 'success' ? 'status' : 'alert');
      node.textContent = text;
      (form.querySelector('.hf-messages') || form).appendChild(node);
      notify('message');
    };
    const data = new FormData(form);
    const buttons = [...form.querySelectorAll('[type="submit"]')].map((node) => [node, node.disabled]);
    form.dataset.zenSending = 'true';
    form.setAttribute('aria-busy', 'true');
    buttons.forEach(([node]) => { node.disabled = true; });
    form.querySelectorAll('.hf-message').forEach((node) => node.remove());
    notify('submit');
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 30000);
    try {
      const response = await fetch(window.hf_js_vars.ajax_url, {
        method: 'POST', body: data, credentials: 'same-origin', signal: controller.signal,
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (!response.ok) throw new Error('HTTP failure');
      const result = await response.json();
      if (!result.message || typeof result.message.text !== 'string') throw new Error('Invalid response');
      notify('submitted');
      notify(result.error ? 'error' : 'success');
      message(result.message.text, result.message.type === 'success' ? 'success' : 'warning');
      if (!result.error || result.saved) form.reset();
      if (result.hide_form) {
        const fieldsWrap = form.querySelector('.hf-fields-wrap');
        if (fieldsWrap) fieldsWrap.hidden = true;
      }
      if (result.redirect_url) window.location.assign(result.redirect_url);
    } catch (error) {
      message('Не удалось получить ответ сайта. Текст остался в форме. Проверьте соединение и попробуйте ещё раз.', 'warning');
      notify('error');
    } finally {
      clearTimeout(timeout);
      delete form.dataset.zenSending;
      form.removeAttribute('aria-busy');
      buttons.forEach(([node, disabled]) => { node.disabled = disabled; });
    }
  }, true);
})();
