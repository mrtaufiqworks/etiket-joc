(function () {
  'use strict';
  const $ = (s, el) => (el || document).querySelector(s);
  const $$ = (s, el) => Array.from((el || document).querySelectorAll(s));
  const csrf = ($('meta[name=csrf]') || {}).content || '';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // ---------- Pengendali tanpa JS sebaris (patuh Content-Security-Policy) ----------
  $$('[data-menu-toggle]').forEach(b => b.addEventListener('click', () => document.body.classList.toggle('nav-open')));
  $$('[data-auto-submit]').forEach(s => s.addEventListener('change', () => s.form.submit()));
  $$('tr[data-href]').forEach(tr => tr.addEventListener('click', ev => { if (!ev.target.closest('a,button,input,select')) location.href = tr.dataset.href; }));

  // ---------- Semakan automatik tiket baharu (panel staf) ----------
  const semak = $('#semakAuto');
  if (semak) {
    const tajukAsal = document.title;
    let idAkhir = Number(semak.dataset.id), kemaskini = semak.dataset.kemaskini, gagal = 0;
    const papar = (baru, ubah) => {
      const t = [];
      if (baru > 0) t.push(baru + ' tiket baharu');
      if (ubah) t.push('ada tiket yang dikemas kini');
      $('#bannerTeks').textContent = t.join(' dan ') + '.';
      $('#bannerBaru').hidden = false;
      document.title = (baru > 0 ? '(' + baru + ') ' : '• ') + tajukAsal;
    };
    const semakSekarang = async () => {
      if (document.hidden) return;
      try {
        const r = await fetch(semak.dataset.url, { credentials: 'same-origin', cache: 'no-store' }).then(x => x.json());
        if (!r.ok) return;
        gagal = 0;
        const baru = r.id_akhir > idAkhir ? r.id_akhir - idAkhir : 0;
        if (baru > 0 || r.kemaskini !== kemaskini) papar(baru, r.kemaskini !== kemaskini && baru === 0);
      } catch (e) { gagal++; }
    };
    setInterval(semakSekarang, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) semakSekarang(); });
  }

  // ---------- Pengesahan & butang loading ----------
  $$('form[data-confirm]').forEach(f => f.addEventListener('submit', ev => {
    if (!confirm(f.dataset.confirm)) ev.preventDefault();
  }));
  document.addEventListener('submit', ev => {
    if (ev.defaultPrevented) return;
    const b = ev.submitter || $('button[data-loading]', ev.target);
    if (b && b.dataset.loading) { setTimeout(() => { b.disabled = true; b.textContent = b.dataset.loading; }, 0); }
  });
  $$('[data-pilih-semua]').forEach(c => c.addEventListener('change', () => {
    $$('input[type=checkbox][name="id[]"]', c.closest('form')).forEach(x => { x.checked = c.checked; });
  }));

  // ---------- Chatbot ----------
  const chat = $('#chat');
  if (chat) {
    const log = $('#chatLog'), form = $('#chatForm'), input = $('#chatInput');
    const tambah = (peranan, html) => {
      const d = document.createElement('div');
      d.className = 'msg ' + peranan;
      d.innerHTML = '<div class="bubble">' + html + '</div>';
      log.appendChild(d);
      log.scrollTop = log.scrollHeight;
      return d;
    };
    form.addEventListener('submit', async ev => {
      ev.preventDefault();
      const mesej = input.value.trim();
      if (!mesej) return;
      input.value = '';
      tambah('user', esc(mesej));
      const tunggu = tambah('bot', '<span class="taip"><i></i><i></i><i></i></span>');
      form.querySelector('button').disabled = true;
      try {
        const r = await fetch(chat.dataset.api, {
          method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf },
          body: JSON.stringify({ mesej: mesej }), credentials: 'same-origin'
        }).then(x => x.json());
        tunggu.remove();
        if (!r.ok) { tambah('bot err', esc(r.ralat || 'Ralat.')); return; }
        let h = esc(r.jawapan).replace(/\n/g, '<br>');
        const pautTiket = chat.dataset.tiket + '?dari=chat' + (r.kategori_id ? '&kat=' + encodeURIComponent(r.kategori_id) : '');
        if (r.ada_jawapan === false) {
          h += '<div class="chat-acts"><a class="btn sm" href="' + esc(pautTiket) + '">Buka Tiket Aduan</a></div>';
        } else if (r.ada_jawapan === null || (r.faq && r.faq.length)) {
          h += '<div class="chat-acts"><span class="hint">Masih belum selesai?</span> <a class="btn sm sec" href="' + esc(pautTiket) + '">Buka Tiket</a></div>';
        }
        tambah('bot', h);
      } catch (e) {
        tunggu.remove();
        tambah('bot err', 'Sambungan gagal. Sila cuba lagi.');
      } finally {
        form.querySelector('button').disabled = false;
        input.focus();
      }
    });
  }

  // ---------- Borang tiket: medan tambahan ikut kategori ----------
  const fTiket = $('#fTiket');
  if (fTiket) {
    const KAT = JSON.parse(fTiket.dataset.kategori || '{}');
    const wrap = $('#medanTambahan');
    const nilai = JSON.parse(wrap.dataset.nilai || '{}');
    const render = () => {
      const k = KAT[$('#kategori_id').value];
      wrap.innerHTML = (k ? k.medan : []).map(m =>
        '<label class="req" for="m_' + m.key + '">' + esc(m.label) + '</label>' +
        '<input id="m_' + m.key + '" name="medan[' + m.key + ']" type="' + esc(m.type) + '" required' +
        (m.placeholder ? ' placeholder="' + esc(m.placeholder) + '"' : '') +
        ' value="' + esc(nilai[m.key] || '') + '">' +
        (m.hint ? '<div class="hint">' + esc(m.hint) + '</div>' : '')
      ).join('');
      const wajib = !!(k && k.lampiranWajib);
      $('#lblFail').classList.toggle('req', wajib);
      $('#hintFail').textContent = (wajib ? 'WAJIB: lampirkan screenshot. ' : 'Pilihan. ') + 'Maksimum 3 fail, 5MB setiap satu (JPG, PNG atau PDF).';
    };
    $('#kategori_id').addEventListener('change', render);
    render();
    fTiket.addEventListener('submit', ev => {
      const f = $('#fail').files;
      if (f.length > 3) { ev.preventDefault(); alert('Maksimum 3 fail sahaja.'); return; }
      for (const x of f) if (x.size > 5 * 1024 * 1024) { ev.preventDefault(); alert('Fail "' + x.name + '" melebihi 5MB.'); return; }
      const k = KAT[$('#kategori_id').value];
      if (k && k.lampiranWajib && !f.length) { ev.preventDefault(); alert('Kategori ini memerlukan lampiran (screenshot).'); }
    });
  }

  // ---------- Profil: Pelajar / Staf ----------
  const jenis = $$('[data-toggle-jenis]');
  if (jenis.length) {
    const t = () => {
      const staf = ($('[data-toggle-jenis]:checked') || {}).value === 'Staf';
      $('#wMatrik').hidden = staf; $('#wStaf').hidden = !staf;
      $('#no_matrik').required = !staf; $('#no_staf').required = staf;
    };
    jenis.forEach(r => r.addEventListener('change', t)); t();
  }

  // ---------- Staf: status yang perlukan catatan ----------
  const sel = $('select[data-status-wajib]');
  if (sel) {
    const wajib = sel.dataset.statusWajib.split('|');
    const t = () => {
      const w = wajib.indexOf(sel.value) >= 0;
      $('#lblCatatan').classList.toggle('req', w);
      $('#catatan').required = w;
      const p = $('#papar'); if (w) p.checked = true; p.disabled = w;
      $('#hintCatatan').textContent = sel.value === 'Perlu Maklumat Tambahan' ? 'Nyatakan maklumat atau dokumen yang diperlukan daripada pelajar.'
        : sel.value === 'Selesai' ? 'Terangkan penyelesaian kepada pelajar.' : 'Pilihan. Tandakan "Papar" jika catatan ini untuk pelajar.';
    };
    sel.addEventListener('change', t); t();
    // checkbox disabled tidak dihantar — hantar nilai melalui medan tersembunyi
    sel.form.addEventListener('submit', ev => {
      const p = $('#papar');
      if (p.disabled && p.checked) { const h = document.createElement('input'); h.type = 'hidden'; h.name = 'papar'; h.value = '1'; sel.form.appendChild(h); }
      const b = $('[data-confirm-if-status]', sel.form);
      if (b && b.dataset.confirmIfStatus.split('|').indexOf(sel.value) >= 0 && !confirm('Tukar status tiket kepada "' + sel.value + '"?')) ev.preventDefault();
    });
  }
})();
