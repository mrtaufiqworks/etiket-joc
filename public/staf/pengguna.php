<?php
require __DIR__ . '/../../app/bootstrap.php';
$saya = perlu_staf(true);

$klBaru = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');
    try {
        switch (post('aksi')) {
            case 'tambah':
                $emel = strtolower(post('emel'));
                if (!emel_sah($emel)) throw new RuntimeException('Format emel tidak sah.');
                if (post('nama') === '') throw new RuntimeException('Nama wajib diisi.');
                if (val('SELECT id FROM staf WHERE emel = ?', [$emel])) throw new RuntimeException('Emel ini sudah berdaftar.');
                $kl = kata_laluan_sementara();
                q('INSERT INTO staf (emel, nama, peranan, kata_laluan, perlu_tukar) VALUES (?,?,?,?,1)',
                    [$emel, mb_substr(post('nama'), 0, 150), post('peranan') === 'admin' ? 'admin' : 'pic', password_hash($kl, PASSWORD_DEFAULT)]);
                $_SESSION['kl_papar'] = [$emel, $kl];
                break;
            case 'simpan':
                if ($id === (int)$saya['id'] && (post('aktif') !== '1' || post('peranan') !== 'admin')) throw new RuntimeException('Anda tidak boleh menyahaktifkan atau menurunkan peranan akaun sendiri.');
                q('UPDATE staf SET nama = ?, peranan = ?, aktif = ? WHERE id = ?',
                    [mb_substr(post('nama'), 0, 150), post('peranan') === 'admin' ? 'admin' : 'pic', post('aktif') === '1' ? 1 : 0, $id]);
                flash('ok', 'Maklumat staf disimpan.');
                break;
            case 'reset':
                $emel = (string)val('SELECT emel FROM staf WHERE id = ?', [$id]);
                if ($emel === '') throw new RuntimeException('Staf tidak dijumpai.');
                $kl = kata_laluan_sementara();
                q('UPDATE staf SET kata_laluan = ?, perlu_tukar = 1 WHERE id = ?', [password_hash($kl, PASSWORD_DEFAULT), $id]);
                $_SESSION['kl_papar'] = [$emel, $kl];
                break;
        }
    } catch (RuntimeException $e) {
        flash('err', $e->getMessage());
    }
    redirect('staf/pengguna.php');
}
if (!empty($_SESSION['kl_papar'])) { $klBaru = $_SESSION['kl_papar']; unset($_SESSION['kl_papar']); }

$senarai = rows('SELECT s.*, (SELECT COUNT(*) FROM tiket t WHERE t.pic_id = s.id AND t.status IN (' . implode(',', array_fill(0, count(STATUS_BUKA), '?')) . ')) AS buka FROM staf s ORDER BY s.aktif DESC, s.nama', STATUS_BUKA);
atas('Staf', 'staf');
?>
<h1>Akaun Staf</h1>
<?php if ($klBaru): ?>
  <div class="alert ok">Kata laluan sementara untuk <b><?= e($klBaru[0]) ?></b>: <code class="big"><?= e($klBaru[1]) ?></code><br>
  Salin dan berikan kepada staf sekarang. Kata laluan ini tidak akan dipaparkan lagi, dan staf wajib menukarnya semasa log masuk pertama.</div>
<?php endif; ?>

<div class="card">
  <h2>Tambah Staf</h2>
  <form method="post" class="filters">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
    <div><label class="req">Emel</label><input name="emel" type="email" required></div>
    <div><label class="req">Nama</label><input name="nama" required></div>
    <div><label>Peranan</label><select name="peranan"><option value="pic">PIC</option><option value="admin">Admin</option></select></div>
    <div><label>&nbsp;</label><button class="btn">Tambah</button></div>
  </form>
</div>

<div class="card p0"><div class="tbl"><table>
  <thead><tr><th>Emel</th><th>Nama</th><th>Peranan</th><th>Aktif</th><th>Tiket buka</th><th>Log masuk akhir</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($senarai as $x): $f = 'f' . $x['id']; ?>
    <tr>
      <td><?= e($x['emel']) ?><?= $x['perlu_tukar'] ? '<div class="hint">Kata laluan sementara</div>' : '' ?></td>
      <td><input form="<?= $f ?>" name="nama" value="<?= e($x['nama']) ?>"></td>
      <td><select form="<?= $f ?>" name="peranan"><option value="pic" <?= $x['peranan'] === 'pic' ? 'selected' : '' ?>>PIC</option><option value="admin" <?= $x['peranan'] === 'admin' ? 'selected' : '' ?>>Admin</option></select></td>
      <td><input form="<?= $f ?>" type="checkbox" name="aktif" value="1" <?= $x['aktif'] ? 'checked' : '' ?>></td>
      <td><?= (int)$x['buka'] ?></td>
      <td class="nowrap"><?= e(fmt_tarikh($x['log_masuk_akhir']) ?: '—') ?></td>
      <td class="nowrap">
        <form id="<?= $f ?>" method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="btn sm">Simpan</button></form>
        <form method="post" class="inline" data-confirm="Jana kata laluan sementara baharu untuk <?= e($x['emel']) ?>? Kata laluan lama tidak boleh digunakan lagi."><?= csrf_field() ?><input type="hidden" name="aksi" value="reset"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="btn sm sec">Reset kata laluan</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<?php bawah();
