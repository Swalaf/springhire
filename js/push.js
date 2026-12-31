/*
 * SpringHire push alerts. Registers the service worker; never asks for permission on its own.
 * A small bar offers alerts on pages that contain [data-push-prompt] (jobs pages, dashboards),
 * and any [data-push-enable] button turns them on. The browser's permission prompt only
 * appears after the person taps "Turn on".
 */
(function () {
  const key = document.querySelector('meta[name="sh-vapid"]')?.content;
  const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && key;
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
  if (!supported) return;

  const store = { get(k) { try { return localStorage.getItem(k); } catch (_) { return null; } }, set(k, v) { try { localStorage.setItem(k, v); } catch (_) {} } };
  const b64 = (s) => { const p = '='.repeat((4 - s.length % 4) % 4); const r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map((c) => c.charCodeAt(0))); };

  async function enable(prefs) {
    const perm = await Notification.requestPermission();
    if (perm !== 'granted') return false;
    const reg = await navigator.serviceWorker.ready;
    let sub = await reg.pushManager.getSubscription();
    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(key) });
    const enc = (PushManager.supportedContentEncodings || ['aes128gcm'])[0];
    const res = await fetch('/push-subscribe.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin',
      body: JSON.stringify(Object.assign(sub.toJSON(), { contentEncoding: enc }, prefs || {})) });
    store.set('sh_push_on', '1');
    return res.ok;
  }
  window.shPush = { enable };

  const prefsFrom = (el) => ({
    types: (el.dataset.pushTypes || '').split('|').filter(Boolean),
    states: (el.dataset.pushStates || '').split('|').filter(Boolean)
  });

  document.querySelectorAll('[data-push-enable]').forEach((btn) => {
    if (Notification.permission === 'granted' && store.get('sh_push_on')) { btn.textContent = '✓ Alerts are on'; btn.disabled = true; return; }
    btn.addEventListener('click', async () => {
      btn.disabled = true;
      const ok = await enable(prefsFrom(btn)).catch(() => false);
      btn.textContent = ok ? '✓ Alerts are on' : 'Alerts are blocked in your browser settings';
    });
  });

  const host = document.querySelector('[data-push-prompt]');
  if (!host || Notification.permission !== 'default') return;
  const snooze = parseInt(store.get('sh_push_snooze') || '0', 10);
  if (snooze > Date.now()) return;
  const employer = host.dataset.pushPrompt === 'employer';
  setTimeout(() => {
    const bar = document.createElement('div');
    bar.className = 'push-bar';
    bar.innerHTML = '<i class="fa-solid fa-bell"></i><span>' + (employer ? 'Get an alert on this phone when drivers apply to your jobs.' : 'Get an alert on this phone when new driver jobs are posted.') +
      '</span><button class="btn btn-primary btn-sm" data-on>Turn on</button><button class="btn btn-white btn-sm" data-off>Not now</button>';
    document.body.appendChild(bar);
    bar.querySelector('[data-off]').onclick = () => { store.set('sh_push_snooze', String(Date.now() + 14 * 864e5)); bar.remove(); };
    bar.querySelector('[data-on]').onclick = async () => {
      const ok = await enable(prefsFrom(host)).catch(() => false);
      bar.querySelector('span').textContent = ok ? 'Done! We\'ll alert you.' : 'Alerts are blocked in your browser settings.';
      setTimeout(() => bar.remove(), 2500);
    };
  }, 6000);
})();
