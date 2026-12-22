<?php
require __DIR__ . '/../../app/bootstrap.php';
$s = perlu_staf();
$admin = adalah_admin($s);
$kod = get('kod');
$balik = 'staf/lihat.php?kod=' . urlencode($kod);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        switch (post('aksi')) {
            case 'status':
                $r = staf_kemaskini_status($s, $kod, post('status'), post('catatan'), post('papar') === '1');
                flash('ok', 'Status dikemas kini.');
                if (post('buka_emel') === '1') $balik .= '&templat=' . $r['cadangan'] . '#emel';
                break;
            case 'agih':
                $ok = staf_agih($s, $kod, (int)post('pic_id'));
                flash('ok', 'Tiket diagihkan.' . ($ok ? ' Emel makluman dihantar kepada PIC.' : ' (Emel makluman kepada PIC gagal dihantar.)'));
                break;
            case 'emel':
                staf_hantar_emel($s, $kod, post('subjek'), (string)($_POST['badan'] ?? ''));
                flash('ok', 'Emel berjaya dihantar kepada pelajar.');
                break;
            case 'lampiran':
                $t = tiket_untuk_staf($s, $kod);
                $files = baca_fail_muatnaik('fail');
                if (!$files) throw new RuntimeException('Sila pilih sekurang-kurangnya satu fail.');
                $n = simpan_lampiran($t, $files, 'staf');
                q('UPDATE tiket SET tarikh_kemaskini = NOW() WHERE id = ?', [$t['id']]);
                log_tiket((int)$t['id'], 'Lampiran dimuat naik oleh staf', '', '', $s['emel'], implode(', ', array_column($files, 'name')), 'Dalaman');
                flash('ok', $n . ' fail dimuat naik.');
                break;
        }
    } catch (RuntimeException $e) {
        flash('err', $e->getMessage());
    }
    redirect($balik);
}

try { $t = tiket_untuk_staf($s, $kod); }
catch (RuntimeException $e) { flash('err', $e->getMessage()); redirect('staf/tiket.php'); }

$kat = $t['kategori_id'] ? row('SELECT * FROM kategori WHERE id = ?', [$t['kategori_id']]) : null;
$pr = [];
$ralatVault = '';
try { $pr = peribadi($t['ref']); } catch (Throwable $e) { $ralatVault = 'Data peribadi tidak dapat dimuatkan (Vault).'; }
if (!$pr && !$ralatVault) $ralatVault = 'Data peribadi tidak dapat dimuatkan (Vault).';
$papIc = $kat && in_array('NoIC', medan_kategori($kat), true);
$medan = medan_tiket((int)$t['id']);
$lampiran = lampiran_tiket((int)$t['id']);
$log = rows('SELECT * FROM log_tiket WHERE tiket_id = ? ORDER BY masa DESC, id DESC', [$t['id']]);
$h = hari_bekerja($t['tarikh_hantar']);
$sasaran = (int)($kat['sla_sasaran'] ?? 5); $maks = (int)($kat['sla_maks'] ?? 7);
$pic = rows("SELECT id, nama, emel FROM staf WHERE aktif = 1 ORDER BY nama");
$chat = $t['dari_chat_id'] ? rows('SELECT peranan, teks FROM chat_mesej WHERE chat_id = ? ORDER BY id', [$t['dari_chat_id']]) : [];

// Pratonton emel
$templatKod = get('templat') ?: 'KEMASKINI';
$templatSenarai = ['KEMASKINI', 'PERLU_MAKLUMAT', 'SELESAI', 'TIKET_DITERIMA'];
$tp = row('SELECT * FROM templat_emel WHERE kod = ?', [in_array($templatKod, $templatSenarai, true) ? $templatKod : 'KEMASKINI']);
$de = data_emel($t, $pr) + ['NamaSistem' => tetapan('NAMA_SISTEM')];
$emelSubjek = $tp ? isi_templat($tp['subjek'], $de) : '';
$emelBadan = $tp ? isi_templat($tp['badan'], $de) : '';

atas($t['kod'], 'staf');
?>
<p><a href="<?= e(url('staf/tiket.php')) ?>">← Senarai tiket</a></p>
<div class="row-between"><h1><?= e($t['kod']) ?></h1><?= lencana($t['status']) ?></div>
<?php if ($ralatVault): ?><div class="alert warn"><?= e($ralatVault) ?></div><?php endif; ?>

<div class="grid2">
  <div>
    <div class="card">
      <h3>Maklumat pengadu</h3>
      <div class="kv">
        <div>Nama</div><div><?= e($pr['Nama'] ?? '—') ?></div>
        <div><?= ($pr['Jenis'] ?? '') === 'Staf' ? 'No. Staf' : 'No. Matrik' ?></div><div><?= e(no_pengenalan($pr) ?: '—') ?></div>
        <?php if ($papIc): ?><div>No. IC</div><div><?= e($pr['NoIC'] ?? '—') ?></div><?php endif; ?>
        <div>Emel</div><div><?= e($t['emel']) ?></div>
        <div>No. Telefon</div><div><?= e(papar_telefon($t['no_telefon'])) ?></div>
        <?php foreach ($medan as $k => $v): ?><div><?= e(MEDAN[$k]['label'] ?? $k) ?></div><div><?= e($v) ?></div><?php endforeach; ?>
      </div>
      <h3>Tiket</h3>
      <div class="kv">
        <div>Kategori</div><div><?= e($t['kategori_nama']) ?></div>
        <div>Tarikh hantar</div><div><?= e(fmt_tarikh($t['tarikh_hantar'])) ?></div>
        <div>Kemas kini</div><div><?= e(fmt_tarikh($t['tarikh_kemaskini'])) ?></div>
        <div>PIC</div><div><?= e($t['pic_nama'] ?? '-') ?></div>
        <?php if (in_array($t['status'], STATUS_BUKA, true)): $c = $h > $maks ? 'lewat' : ($h >= $sasaran ? 'amaran' : 'ok'); ?>
          <div>SLA</div><div><span class="sla <?= $c ?>">Hari bekerja ke-<?= $h ?></span> <span class="hint">(sasaran <?= $sasaran ?>, maks <?= $maks ?>)</span></div>
        <?php endif; ?>
        <?php if ($t['tarikh_selesai']): ?><div>Tarikh selesai</div><div><?= e(fmt_tarikh($t['tarikh_selesai'])) ?></div><?php endif; ?>
        <?php if ($t['rating']): ?><div>Rating</div><div><?= str_repeat('★', (int)$t['rating']) ?> <?= e($t['maklum_balas']) ?></div><?php endif; ?>
      </div>
      <h3>Keterangan</h3><div class="box"><?= e($t['keterangan']) ?></div>
      <?php if ($t['catatan_pelajar']): ?><h3>Catatan dipaparkan kepada pelajar</h3><div class="box note"><?= e($t['catatan_pelajar']) ?></div><?php endif; ?>
      <h3>Lampiran</h3>
      <?php if (!$lampiran): ?><div class="hint">Tiada lampiran.</div><?php endif; ?>
      <?php foreach ($lampiran as $i => $l): ?>
        <div><a href="<?= e($l['url']) ?>" target="_blank" rel="noopener"><?= e($l['nama'] ?: 'Lampiran ' . ($i + 1)) ?></a> <span class="tag"><?= e($l['oleh']) ?></span></div>
      <?php endforeach; ?>
      <?php if ($chat): ?>
        <details class="mt"><summary>Perbualan dengan pembantu maya sebelum tiket dibuka (<?= count($chat) ?> mesej)</summary>
          <?php foreach ($chat as $m): ?><div class="chatlog-<?= e($m['peranan']) ?>"><b><?= $m['peranan'] === 'user' ? 'Pengadu' : 'Bot' ?>:</b> <?= nl2br(e($m['teks'])) ?></div><?php endforeach; ?>
        </details>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <div class="card">
      <h3>Kemas Kini Status</h3>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="status">
        <label class="req" for="status">Status baru</label>
        <select id="status" name="status" data-status-wajib="<?= e(S_PERLU . '|' . S_SELESAI) ?>">
          <?php foreach (STATUS_STAF as $st): ?><option <?= ($t['status'] === S_BARU ? S_TINDAKAN : $t['status']) === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?>
        </select>
        <label for="catatan" id="lblCatatan">Catatan</label>
        <textarea id="catatan" name="catatan" maxlength="3000"></textarea>
        <div class="hint" id="hintCatatan">Pilihan. Tandakan "Papar" jika catatan ini untuk pelajar.</div>
        <label class="chk"><input type="checkbox" name="papar" value="1" id="papar"> Papar catatan kepada pelajar</label>
        <label class="chk"><input type="checkbox" name="buka_emel" value="1" checked> Sediakan emel kepada pelajar selepas simpan</label>
        <button class="btn block" data-confirm-if-status="<?= e(S_TUTUP . '|' . S_BATAL) ?>">Simpan</button>
      </form>
    </div>

    <?php if ($admin): ?>
    <div class="card">
      <h3>Agih / Tukar PIC</h3>
      <form method="post" class="inline">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="agih">
        <select name="pic_id"><?php foreach ($pic as $x): ?><option value="<?= (int)$x['id'] ?>" <?= (int)$t['pic_id'] === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['nama'] . ' (' . $x['emel'] . ')') ?></option><?php endforeach; ?></select>
        <button class="btn">Simpan</button>
      </form>
    </div>
    <?php endif; ?>

    <div class="card" id="emel">
      <div class="row-between"><h3>Hantar Emel kepada Pelajar</h3><?php if ($admin): ?><a class="hint" href="<?= e(url('staf/emel.php?cari=' . urlencode($t['kod']))) ?>">Lihat emel tiket ini →</a><?php endif; ?></div>
      <form method="get" class="inline">
        <input type="hidden" name="kod" value="<?= e($t['kod']) ?>">
        <select name="templat" data-auto-submit>
          <?php foreach ($templatSenarai as $k): ?><option <?= $templatKod === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?>
        </select><noscript><button class="btn sec">Guna templat</button></noscript>
      </form>
      <form method="post" data-confirm="Hantar emel ini kepada <?= e($t['emel']) ?>?">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="emel">
        <label>Kepada</label><input value="<?= e($t['emel']) ?>" readonly>
        <label class="req" for="subjek">Subjek</label><input id="subjek" name="subjek" value="<?= e($emelSubjek) ?>" required>
        <label class="req" for="badan">Isi emel</label><textarea id="badan" name="badan" class="tinggi" required><?= e($emelBadan) ?></textarea>
        <button class="btn block">Hantar Emel</button>
      </form>
    </div>

    <div class="card">
      <h3>Muat Naik Lampiran</h3>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="lampiran">
        <input name="fail[]" type="file" accept=".jpg,.jpeg,.png,.pdf" multiple required>
        <div class="hint">Maksimum 3 fail, 5MB setiap satu.</div>
        <button class="btn sec block" data-loading="Memuat naik…">Muat Naik</button>
      </form>
    </div>

    <div class="card">
      <h3>Log Tindakan</h3>
      <ul class="tl">
        <?php foreach ($log as $l): ?>
          <li class="<?= $l['paparan'] === 'Dalaman' ? 'dal' : '' ?>">
            <div><b><?= e($l['tindakan']) ?></b><?= $l['status_baru'] ? ' → ' . e($l['status_baru']) : '' ?>
              <?= $l['paparan'] === 'Dalaman' ? '<span class="tag">dalaman</span>' : '' ?><?= $l['emel_dihantar'] ? '<span class="tag">emel</span>' : '' ?></div>
            <div class="m"><?= e(fmt_tarikh($l['masa'])) ?> · <?= e($l['oleh']) ?></div>
            <?php if ($l['catatan']): ?><div class="c"><?= e($l['catatan']) ?></div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php bawah();
