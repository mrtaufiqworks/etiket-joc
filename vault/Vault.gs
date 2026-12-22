/**
 * ============================================================
 *  eTiketJoC — VAULT (data peribadi + lampiran)
 * ============================================================
 *  Projek Apps Script BARU (standalone) di script.google.com, dimiliki akaun JoC.
 *  Menyimpan: Nama, Jenis (Pelajar/Staf), No Matrik, No Staf, No IC  -> Google Sheets
 *             Lampiran tiket                                          -> Google Drive
 *  Hanya pelayan etiketjoc.site boleh memanggilnya (tandatangan HMAC + nonce).
 *
 *  PEMASANGAN
 *   1. Tampal fail ini, Simpan.
 *   2. Project Settings > Script Properties, tambah:
 *        FOLDER_ID     = ID folder Drive lampiran (guna folder lampiran lama supaya pautan lama kekal)
 *        OLD_SHEET_ID  = ID Spreadsheet sistem lama (untuk migrasi sahaja; boleh dibuang selepas itu)
 *   3. Jalankan setupVault() sekali. Ia mencipta Spreadsheet "eTiketJoC — Data Peribadi",
 *      menjana VAULT_SECRET dan memaparkannya dalam Log (salin ke app/config.php).
 *   4. Deploy > New deployment > Web app: Execute as = Me, Who has access = Anyone.
 *      Salin URL /exec ke app/config.php (vault.url).
 */

const LAJUR = ['Ref', 'Nama', 'Jenis', 'NoMatrik', 'NoStaf', 'NoIC', 'Dikemaskini'];
const BOLEH_TULIS = ['Nama', 'Jenis', 'NoMatrik', 'NoStaf', 'NoIC'];
const JENIS_FAIL = ['image/jpeg', 'image/png', 'application/pdf'];
const MAKS_SAIZ = 5 * 1024 * 1024;

// =====================================================================
//  PINTU MASUK
// =====================================================================
function doPost(e) {
  try {
    const body = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    const secret = prop_('VAULT_SECRET');
    const ts = Number(body.ts);
    if (!secret || !body.p || !body.sig || !ts || Math.abs(Date.now() / 1000 - ts) > 300) return out_({ ok: false, ralat: 'Tidak dibenarkan.' });
    const sig = hex_(Utilities.computeHmacSha256Signature(String(body.ts) + '.' + body.p, secret, Utilities.Charset.UTF_8));
    if (sig !== String(body.sig)) return out_({ ok: false, ralat: 'Tidak dibenarkan.' });

    const req = JSON.parse(body.p);
    const cache = CacheService.getScriptCache();
    const nk = 'n_' + String(req.nonce || '');
    if (!req.nonce || cache.get(nk)) return out_({ ok: false, ralat: 'Permintaan berulang ditolak.' });
    cache.put(nk, '1', 600);

    const tindakan = { simpan: simpan_, simpanBanyak: simpanBanyak_, dapat: dapat_, cari: cari_, muatNaik: muatNaik_, eksportLama: eksportLama_ };
    const fn = tindakan[req.action];
    if (!fn) return out_({ ok: false, ralat: 'Tindakan tidak dikenali.' });
    return out_({ ok: true, data: fn(req.data || {}) });
  } catch (err) {
    console.error(err);
    return out_({ ok: false, ralat: String(err && err.message ? err.message : err) });
  }
}

function doGet() { return out_({ ok: true, data: 'Vault aktif.' }); }

// =====================================================================
//  DATA PERIBADI
// =====================================================================
function sheet_() {
  const s = SpreadsheetApp.openById(prop_('SHEET_ID')).getSheetByName('Pelajar');
  if (!s) throw new Error('Tab Pelajar tiada. Jalankan setupVault().');
  return s;
}
function semuaBaris_(s) {
  const n = s.getLastRow() - 1;
  return n > 0 ? s.getRange(2, 1, n, LAJUR.length).getValues() : [];
}
function keObjek_(r) {
  const o = {};
  LAJUR.forEach((k, i) => { if (k !== 'Ref' && k !== 'Dikemaskini') o[k] = r[i] === null ? '' : String(r[i]); });
  return o;
}
function bersih_(data) {
  const o = {};
  BOLEH_TULIS.forEach(k => {
    if (data[k] === undefined || data[k] === null) return;
    let v = String(data[k]).trim().slice(0, 150);
    if (k === 'NoIC') v = v.replace(/\D/g, '');
    if (k === 'Jenis') v = v === 'Staf' ? 'Staf' : 'Pelajar';
    o[k] = v;
  });
  return o;
}

/** { ref, data:{Nama,...} } — kemas kini medan yang diberi sahaja. */
function simpan_(d) {
  return simpanBanyak_({ rekod: [{ ref: d.ref, data: d.data || {} }] });
}

/** { rekod:[{ref, data}] } — satu tulisan untuk banyak rekod (digunakan oleh migrasi). */
function simpanBanyak_(d) {
  const rekod = Array.isArray(d.rekod) ? d.rekod : [];
  if (!rekod.length) return { bil: 0 };
  const lock = LockService.getScriptLock();
  lock.waitLock(30000);
  try {
    const s = sheet_();
    const baris = semuaBaris_(s);
    const indeks = {};
    baris.forEach((r, i) => { indeks[String(r[0])] = i; });
    const now = new Date();
    rekod.forEach(x => {
      const ref = String(x.ref || '');
      if (!/^[a-f0-9]{20}$/.test(ref)) throw new Error('Ref tidak sah.');
      const data = bersih_(x.data || {});
      let i = indeks[ref];
      if (i === undefined) { baris.push([ref, '', '', '', '', '', now]); i = baris.length - 1; indeks[ref] = i; }
      Object.keys(data).forEach(k => { baris[i][LAJUR.indexOf(k)] = data[k]; });
      baris[i][LAJUR.length - 1] = now;
    });
    if (baris.length) {
      const r = s.getRange(2, 1, baris.length, LAJUR.length);
      s.getRange(2, 1, baris.length, LAJUR.length - 1).setNumberFormat('@');
      r.setValues(baris.map(b => b.map((v, j) => (j < LAJUR.length - 1 ? String(v === null ? '' : v) : v))));
    }
    return { bil: rekod.length };
  } finally {
    lock.releaseLock();
  }
}

/** { refs:[...] } -> { ref: {Nama, Jenis, NoMatrik, NoStaf, NoIC} } */
function dapat_(d) {
  const mahu = {};
  (Array.isArray(d.refs) ? d.refs : []).slice(0, 1000).forEach(r => { mahu[String(r)] = true; });
  const out = {};
  semuaBaris_(sheet_()).forEach(r => { if (mahu[String(r[0])]) out[String(r[0])] = keObjek_(r); });
  return out;
}

/** { teks } -> [ref] yang Nama / No Matrik / No Staf / No IC sepadan. */
function cari_(d) {
  const t = String(d.teks || '').trim().toLowerCase();
  if (t.length < 3) return [];
  const digit = t.replace(/\D/g, '');
  const out = [];
  semuaBaris_(sheet_()).forEach(r => {
    const teks = [r[1], r[3], r[4]].join(' ').toLowerCase();
    if (teks.indexOf(t) >= 0 || (digit.length >= 6 && String(r[5]).indexOf(digit) >= 0)) out.push(String(r[0]));
  });
  return out.slice(0, 200);
}

// =====================================================================
//  LAMPIRAN (Drive)
// =====================================================================
/** { kod, files:[{name,type,data(base64)}] } -> [{id,url,nama}] */
function muatNaik_(d) {
  const kod = String(d.kod || '');
  if (!/^JOC-\d{4}-\d+$/.test(kod)) throw new Error('ID tiket tidak sah.');
  const files = Array.isArray(d.files) ? d.files : [];
  if (files.length > 3) throw new Error('Maksimum 3 fail.');
  const root = DriveApp.getFolderById(prop_('FOLDER_ID'));
  const it = root.getFoldersByName(kod);
  const folder = it.hasNext() ? it.next() : root.createFolder(kod);
  return files.map(f => {
    if (JENIS_FAIL.indexOf(f.type) < 0) throw new Error('Jenis fail tidak dibenarkan.');
    const bytes = Utilities.base64Decode(String(f.data || ''));
    if (bytes.length > MAKS_SAIZ) throw new Error('Fail melebihi 5MB.');
    const nama = String(f.name || 'lampiran').replace(/[\\\/:*?"<>|]/g, '_').slice(0, 200);
    const file = folder.createFile(Utilities.newBlob(bytes, f.type, nama));
    return { id: file.getId(), url: file.getUrl(), nama: nama };
  });
}

// =====================================================================
//  MIGRASI (baca sistem lama)
// =====================================================================
function eksportLama_() {
  const id = prop_('OLD_SHEET_ID');
  if (!id) throw new Error('OLD_SHEET_ID belum ditetapkan dalam Script Properties.');
  const ss = SpreadsheetApp.openById(id);
  const baca = name => {
    const s = ss.getSheetByName(name);
    if (!s || s.getLastRow() < 2) return [];
    const v = s.getDataRange().getValues();
    const h = v.shift().map(String);
    return v.map(r => {
      const o = {};
      h.forEach((k, i) => { o[k] = r[i] instanceof Date ? r[i].toISOString() : r[i]; });
      return o;
    });
  };
  return { aduan: baca('Aduan'), log: baca('Log'), pengguna: baca('Pengguna'), kategori: baca('Kategori') };
}

// =====================================================================
//  SETUP & HELPER
// =====================================================================
function setupVault() {
  const props = PropertiesService.getScriptProperties();
  if (!props.getProperty('SHEET_ID')) {
    const ss = SpreadsheetApp.create('eTiketJoC — Data Peribadi');
    const s = ss.getSheets()[0].setName('Pelajar');
    s.getRange(1, 1, 1, LAJUR.length).setValues([LAJUR]).setFontWeight('bold').setBackground('#0b4f8a').setFontColor('#ffffff');
    s.setFrozenRows(1);
    s.getRange('A:F').setNumberFormat('@');
    props.setProperty('SHEET_ID', ss.getId());
    Logger.log('Spreadsheet data peribadi dicipta: ' + ss.getUrl());
  }
  if (!props.getProperty('VAULT_SECRET')) {
    props.setProperty('VAULT_SECRET', (Utilities.getUuid() + Utilities.getUuid()).replace(/-/g, ''));
  }
  if (!props.getProperty('FOLDER_ID')) Logger.log('AMARAN: FOLDER_ID belum ditetapkan dalam Script Properties.');
  Logger.log('VAULT_SECRET (salin ke app/config.php > vault.secret): ' + props.getProperty('VAULT_SECRET'));
}

function prop_(k) { return PropertiesService.getScriptProperties().getProperty(k) || ''; }
function hex_(bytes) { return bytes.map(b => ('0' + (b & 0xff).toString(16)).slice(-2)).join(''); }
function out_(o) { return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON); }
