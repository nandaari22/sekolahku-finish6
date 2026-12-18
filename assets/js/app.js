/**
 * Sistem Kelas Sekolah Digital — Client JS Helpers (PHP 8.0 Edition)
 */
window.SKSD = {
  _tokenKey: 'sksd_auth_token',

  getToken() {
    try {
      return window.sessionStorage.getItem(this._tokenKey) || '';
    } catch {
      return '';
    }
  },

  setToken(token) {
    try {
      if (token) {
        window.sessionStorage.setItem(this._tokenKey, String(token));
      }
    } catch {
      // ignore storage errors
    }
  },

  clearToken() {
    try {
      window.sessionStorage.removeItem(this._tokenKey);
    } catch {
      // ignore storage errors
    }
  },

  initAuthPersistence(hasCookie) {
    window.__SKSD_HAS_COOKIE = !!hasCookie;
    const url = new URL(window.location.href);
    const urlToken = url.searchParams.get('sksd_token');
    if (urlToken) {
      this.setToken(urlToken);
    }
    const token = this.getToken();

    if (hasCookie && urlToken) {
      url.searchParams.delete('sksd_token');
      window.history.replaceState({}, '', url.pathname + (url.search ? url.search : '') + url.hash);
    } else if (!hasCookie && token && !urlToken) {
      url.searchParams.set('sksd_token', token);
      window.history.replaceState({}, '', url.pathname + url.search + url.hash);
    }

    const ensureFormToken = (form) => {
      if (!form || hasCookie || !token) return;
      const m = (form.getAttribute('method') || 'get').toLowerCase();
      if (m !== 'get') return;
      let hidden = form.querySelector('input[name="sksd_token"]');
      if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'sksd_token';
        form.appendChild(hidden);
      }
      hidden.value = token;
    };

    if (!hasCookie && token) {
      document.querySelectorAll('form').forEach(ensureFormToken);
      const nativeSubmit = HTMLFormElement.prototype.submit;
      HTMLFormElement.prototype.submit = function patchedSubmit() {
        ensureFormToken(this);
        return nativeSubmit.call(this);
      };
      document.addEventListener('submit', (ev) => {
        ensureFormToken(ev.target);
      }, true);
    }

    document.addEventListener('click', (ev) => {
      const a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
      if (!a) return;
      const href = a.getAttribute('href') || '';
      if (href.includes('action=auth_logout')) {
        const sid = this.getPresenceSessionId();
        if (sid && !href.includes('sid=')) {
          const target = new URL(href, window.location.href);
          target.searchParams.set('sid', sid);
          a.setAttribute('href', target.pathname + target.search + target.hash);
        }
        this.clearToken();
        return;
      }
      if (!hasCookie && token && (href === 'index.php' || href.startsWith('index.php?'))) {
        const target = new URL(href, window.location.href);
        if (!target.searchParams.get('sksd_token')) {
          target.searchParams.set('sksd_token', token);
          a.setAttribute('href', target.pathname + target.search + target.hash);
        }
      }
    });
  },

  getPresenceSessionId() {
    const key = 'sksd_presence_sid';
    try {
      const existing = window.sessionStorage.getItem(key);
      if (existing && /^[A-Za-z0-9._-]{8,64}$/.test(existing)) {
        return existing;
      }
      const generated =
        typeof window.crypto !== 'undefined' && typeof window.crypto.randomUUID === 'function'
          ? 'sid-' + window.crypto.randomUUID()
          : 'sid-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
      window.sessionStorage.setItem(key, generated);
      return generated;
    } catch {
      return 'sid-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
    }
  },

  _emitPresence(summary) {
    if (!summary || typeof summary !== 'object') return;
    window.__SKSD_PRESENCE = summary;
    window.__SKSD_LAST_PRESENCE_AT = Date.now();
    try {
      window.dispatchEvent(new CustomEvent('sksd:presence-updated', { detail: summary }));
    } catch {
      // ignore CustomEvent errors
    }
  },

  async refreshPresence() {
    try {
      window.dispatchEvent(new CustomEvent('sksd:presence-loading', { detail: true }));
    } catch {
      // ignore
    }
    try {
      const data = await this.get('presence_list', { _t: String(Date.now()) });
      this._emitPresence(data);
      return data;
    } finally {
      try {
        window.dispatchEvent(new CustomEvent('sksd:presence-loading', { detail: false }));
      } catch {
        // ignore
      }
    }
  },

  async getPresenceHistory(dateStr) {
    const params = { _t: String(Date.now()) };
    if (dateStr) {
      params.date = String(dateStr);
    }
    return this.get('presence_history', params);
  },

  async deletePresenceHistory(dateStr, accountKey) {
    return this.post('presence_history_delete', {
      date: dateStr || '',
      accountKey: accountKey || '',
    });
  },

  initPresenceHeartbeat(activeMenuLabel) {
    const sid = this.getPresenceSessionId();
    const siteUrl = window.__SKSD_CANONICAL_URL || 'https://sekolah.ayobelajarmandiri.my.id/';
    let inFlight = false;
    const scheduleNextInterval = () => {
      if (window.__SKSD_PRESENCE_TIMER) {
        window.clearInterval(window.__SKSD_PRESENCE_TIMER);
      }
      window.__SKSD_PRESENCE_TIMER = window.setInterval(push, 5000);
    };
    const push = () => {
      if (inFlight) return Promise.resolve();
      inFlight = true;
      try {
        window.dispatchEvent(new CustomEvent('sksd:presence-loading', { detail: true }));
      } catch {
        // ignore
      }
      return this.post('presence_heartbeat', {
        sessionId: sid,
        activeMenuLabel: activeMenuLabel || '',
        sksd_token: this.getToken(),
        siteUrl,
      })
        .then((res) => {
          if (res && res.presence) {
            this._emitPresence(res.presence);
          } else {
            return this.refreshPresence().catch(() => {});
          }
        })
        .catch(() => this.refreshPresence().catch(() => {}))
        .finally(() => {
          inFlight = false;
          try {
            window.dispatchEvent(new CustomEvent('sksd:presence-loading', { detail: false }));
          } catch {
            // ignore
          }
        });
    };
    this._triggerPresencePush = () => {
      scheduleNextInterval();
      return push();
    };
    push();
    scheduleNextInterval();

    if (!window.__SKSD_PRESENCE_LISTENERS_BOUND) {
      window.__SKSD_PRESENCE_LISTENERS_BOUND = true;
      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
          if (typeof this._triggerPresencePush === 'function') this._triggerPresencePush();
          else push();
        }
      });
      window.addEventListener('focus', () => {
        if (typeof this._triggerPresencePush === 'function') this._triggerPresencePush();
        else push();
      });
      window.addEventListener('pagehide', () => {
        try {
          if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
            navigator.sendBeacon(
              'api.php?action=presence_leave',
              new Blob([JSON.stringify({ sessionId: sid })], { type: 'application/json' })
            );
          }
        } catch {
          // Abaikan kegagalan beacon
        }
      });
    }
  },

  triggerPresenceSync() {
    if (typeof this._triggerPresencePush === 'function') {
      return this._triggerPresencePush();
    }
    return this.refreshPresence();
  },

  async post(action, payload = {}) {
    const headers = { 'Content-Type': 'application/json' };
    const token = this.getToken();
    if (token) {
      headers['X-SKSD-Token'] = token;
    }
    const qs = new URLSearchParams({ action, _t: String(Date.now()) }).toString();
    const res = await fetch(`api.php?${qs}`, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers,
      body: JSON.stringify(payload),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.error || `Permintaan gagal (${res.status})`);
    }
    return data;
  },

  async get(action, params = {}) {
    const headers = {};
    const token = this.getToken();
    if (token) {
      headers['X-SKSD-Token'] = token;
    }
    const qs = new URLSearchParams({ action, ...params }).toString();
    const res = await fetch(`api.php?${qs}`, {
      credentials: 'same-origin',
      cache: 'no-store',
      headers,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.error || `Permintaan gagal (${res.status})`);
    }
    return data;
  },

  exportCsv(filename, headers, rows) {
    const lines = [
      headers.map((h) => `"${String(h).replace(/"/g, '""')}"`).join(','),
      ...rows.map((r) => r.map((c) => `"${String(c ?? '').replace(/"/g, '""')}"`).join(',')),
    ];
    const blob = new Blob(["\uFEFF" + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  },

  exportExcel(filename, sheetName, headers, rows) {
    const escXml = (val) =>
      String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&apos;');
    const safeSheet = String(sheetName || 'Data').replace(/[:\\/?*[\]]/g, '').slice(0, 31) || 'Data';
    const headerRow = `<Row>${headers
      .map((h) => `<Cell ss:StyleID="hdr"><Data ss:Type="String">${escXml(h)}</Data></Cell>`)
      .join('')}</Row>`;
    const bodyRows = rows
      .map(
        (r) =>
          `<Row>${r
            .map((c) => {
              const isNum = typeof c === 'number' && Number.isFinite(c);
              return `<Cell><Data ss:Type="${isNum ? 'Number' : 'String'}">${escXml(c)}</Data></Cell>`;
            })
            .join('')}</Row>`
      )
      .join('');
    const xml =
      `<?xml version="1.0" encoding="UTF-8"?>` +
      `<?mso-application progid="Excel.Sheet"?>` +
      `<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">` +
      `<Styles><Style ss:ID="hdr"><Font ss:Bold="1"/><Interior ss:Color="#EEF2FF" ss:Pattern="Solid"/></Style></Styles>` +
      `<Worksheet ss:Name="${escXml(safeSheet)}"><Table>${headerRow}${bodyRows}</Table></Worksheet>` +
      `</Workbook>`;
    const blob = new Blob([xml], { type: 'application/vnd.ms-excel;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  },

  parseCsvText(text) {
    const lines = text.split(/\r?\n/).filter((l) => l.trim() !== '');
    return lines.map((line) => {
      const cells = [];
      let cur = '';
      let inQuotes = false;
      const sep = line.includes(';') && !line.includes(',') ? ';' : ',';
      for (let i = 0; i < line.length; i++) {
        const ch = line[i];
        if (ch === '"') {
          if (inQuotes && line[i + 1] === '"') {
            cur += '"';
            i++;
          } else {
            inQuotes = !inQuotes;
          }
        } else if (ch === sep && !inQuotes) {
          cells.push(cur.trim());
          cur = '';
        } else {
          cur += ch;
        }
      }
      cells.push(cur.trim());
      return cells;
    });
  },

  async readAndResizeImage(file, { maxWidth = 1280, maxHeight = 960, preserveAlpha = false } = {}) {
    const dataUrl = await new Promise((resolve, reject) => {
      const r = new FileReader();
      r.onload = () => resolve(String(r.result || ''));
      r.onerror = () => reject(new Error('Gagal membaca berkas gambar.'));
      r.readAsDataURL(file);
    });
    return await new Promise((resolve, reject) => {
      const img = new Image();
      img.onload = () => {
        const ratio = Math.min(maxWidth / img.width, maxHeight / img.height, 1);
        const w = Math.max(1, Math.round(img.width * ratio));
        const h = Math.max(1, Math.round(img.height * ratio));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        if (!ctx) return resolve(dataUrl);
        ctx.drawImage(img, 0, 0, w, h);
        const mime = preserveAlpha ? 'image/png' : 'image/jpeg';
        resolve(canvas.toDataURL(mime, preserveAlpha ? undefined : 0.86));
      };
      img.onerror = () => reject(new Error('Format gambar tidak valid atau rusak.'));
      img.src = dataUrl;
    });
  },

  reloadWithMenu(menu, extraParams = {}) {
    const params = new URLSearchParams({ menu, ...extraParams });
    const token = this.getToken();
    if (!window.__SKSD_HAS_COOKIE && token && !params.get('sksd_token')) {
      params.set('sksd_token', token);
    }
    window.location.href = `index.php?${params.toString()}`;
  },

  toast(message, tone = 'success', durationMs = 3600) {
    const host = document.getElementById('sksd-toast-container');
    if (!host) return;
    const toneStyles = {
      success: 'bg-emerald-50 border-emerald-200 text-emerald-800',
      error: 'bg-rose-50 border-rose-200 text-rose-800',
      info: 'bg-indigo-50 border-indigo-200 text-indigo-800',
      warning: 'bg-amber-50 border-amber-200 text-amber-800',
    };
    const cls = toneStyles[tone] || toneStyles.info;
    const el = document.createElement('div');
    el.className = `pointer-events-auto border rounded-xl px-4 py-3 text-xs font-semibold shadow-lg transition-all duration-200 flex items-center justify-between gap-3 ${cls}`;
    const span = document.createElement('span');
    span.textContent = String(message || '');
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'opacity-60 hover:opacity-100 text-sm leading-none px-1 cursor-pointer';
    closeBtn.innerHTML = '&times;';
    closeBtn.onclick = () => el.remove();
    el.appendChild(span);
    el.appendChild(closeBtn);
    host.appendChild(el);
    if (durationMs > 0) {
      setTimeout(() => {
        if (el.parentNode) el.remove();
      }, durationMs);
    }
  },

  confirmModal({
    title = 'Konfirmasi Tindakan',
    message = '',
    messageHtml = '',
    confirmText = 'Ya, Lanjutkan',
    cancelText = 'Batal',
    danger = true,
    onConfirm = null,
  } = {}) {
    const modal = document.getElementById('sksd-confirm-modal');
    if (!modal) {
      if (typeof onConfirm === 'function') onConfirm();
      return;
    }
    const bar = document.getElementById('sksd-confirm-bar');
    const iconWrap = document.getElementById('sksd-confirm-icon-wrap');
    const titleEl = document.getElementById('sksd-confirm-title');
    const bodyEl = document.getElementById('sksd-confirm-body');
    const okBtn = document.getElementById('sksd-confirm-ok');
    const cancelBtn = document.getElementById('sksd-confirm-cancel');

    titleEl.textContent = title;
    if (messageHtml) {
      bodyEl.innerHTML = messageHtml;
    } else {
      bodyEl.textContent = message;
    }
    okBtn.textContent = confirmText;
    cancelBtn.textContent = cancelText;

    if (danger) {
      bar.className = 'h-1.5 bg-gradient-to-r from-rose-500 to-orange-500';
      iconWrap.className = 'w-10 h-10 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0';
      okBtn.className = 'px-4 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-xl shadow-xs cursor-pointer disabled:opacity-50';
    } else {
      bar.className = 'h-1.5 bg-gradient-to-r from-indigo-500 to-emerald-500';
      iconWrap.className = 'w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0';
      okBtn.className = 'px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs cursor-pointer disabled:opacity-50';
    }

    const close = () => {
      modal.classList.add('hidden');
      okBtn.disabled = false;
      okBtn.onclick = null;
      cancelBtn.onclick = null;
      modal.onclick = null;
    };

    cancelBtn.onclick = close;
    modal.onclick = (ev) => {
      if (ev.target === modal && !okBtn.disabled) close();
    };
    okBtn.onclick = async () => {
      if (typeof onConfirm !== 'function') {
        close();
        return;
      }
      okBtn.disabled = true;
      okBtn.textContent = 'Memproses...';
      try {
        await onConfirm();
        close();
      } catch (err) {
        okBtn.disabled = false;
        okBtn.textContent = confirmText;
        this.toast(err instanceof Error ? err.message : 'Gagal memproses tindakan.', 'error');
      }
    };

    modal.classList.remove('hidden');
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  },

  exportExcelXlsx(filename, sheetName, headers, rows, colWidths = []) {
    if (window.XLSX) {
      const safeName = String(sheetName || 'Data').replace(/[:\\/?*[\]]/g, '').slice(0, 31) || 'Data';
      const aoa = [headers, ...rows];
      const ws = window.XLSX.utils.aoa_to_sheet(aoa);
      if (Array.isArray(colWidths) && colWidths.length > 0) {
        ws['!cols'] = colWidths.map((wch) => ({ wch }));
      }
      const wb = window.XLSX.utils.book_new();
      window.XLSX.utils.book_append_sheet(wb, ws, safeName);
      window.XLSX.writeFile(wb, filename);
      return;
    }
    this.exportExcel(filename.replace(/\.xlsx$/i, '.xls'), sheetName, headers, rows);
  },

  async readSpreadsheetRows(file) {
    const name = String(file && file.name ? file.name : '').toLowerCase();
    if (window.XLSX && (name.endsWith('.xlsx') || name.endsWith('.xls'))) {
      const buf = await file.arrayBuffer();
      const wb = window.XLSX.read(buf, { type: 'array' });
      const firstSheet = wb.SheetNames[0];
      if (!firstSheet) return [];
      const ws = wb.Sheets[firstSheet];
      return window.XLSX.utils.sheet_to_json(ws, { header: 1, raw: true });
    }
    const text = await file.text();
    return this.parseCsvText(text);
  },
};
