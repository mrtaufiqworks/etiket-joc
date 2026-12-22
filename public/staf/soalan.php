<?php
require __DIR__ . '/../../app/bootstrap.php';
perlu_staf(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_map('intval', (array)($_POST['id'] ?? []));
    if ($ids && post('aksi') === 'abai') {
        q("UPDATE soalan_tak_terjawab SET status = 'diabaikan' WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        flash('ok', count($ids) . ' soalan diabaikan.');
    }
    redirect('staf/soalan.php');
}

$tapis = get('status') ?: 'baru';
if (!in_array($tapis, ['baru', 'dijadikan_faq', 'diabaikan'], true)) $tapis = 'baru';
$senarai = rows('SELECT s.*, c.tiket_id, t.kod FROM soalan_tak_terjawab s
                 LEFT JOIN chat_sesi c ON c.id = s.chat_id LEFT JOIN tiket t ON t.id = c.tiket_id
                 WHERE s.status = ? ORDER BY s.id DESC LIMIT 300', [$tapis]);

atas('Soalan Tak Terjawab', 'staf');
?>
<h1>Soalan Tak Terjawab</h1>
<p class="hint">Soalan yang chatbot tidak dapat jawab daripada FAQ. Jadikan FAQ supaya soalan yang sama dijawab pada masa akan datang.</p>
<div class="tabs">
  <?php foreach (['baru' => 'Baharu', 'dijadikan_faq' => 'Sudah jadi FAQ', 'diabaikan' => 'Diabaikan'] as $k => $l): ?>
    <a class="tab <?= $tapis === $k ? 'on' : '' ?>" href="<?= e(url('staf/soalan.php?status=' . $k)) ?>"><?= e($l) ?></a>
  <?php endforeach; ?>
</div>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="aksi" value="abai">
  <div class="card p0"><div class="tbl"><table>
    <thead><tr><?php if ($tapis === 'baru'): ?><th><input type="checkbox" data-pilih-semua></th><?php endif; ?><th>Soalan</th><th>Masa</th><th>Jadi tiket?</th><th></th></tr></thead>
    <tbody>
      <?php if (!$senarai): ?><tr><td colspan="5" class="kosong">Tiada soalan.</td></tr><?php endif; ?>
      <?php foreach ($senarai as $r): ?>
        <tr>
          <?php if ($tapis === 'baru'): ?><td><input type="checkbox" name="id[]" value="<?= (int)$r['id'] ?>"></td><?php endif; ?>
          <td><?= e($r['soalan']) ?></td>
          <td class="nowrap"><?= e(fmt_tarikh($r['masa'])) ?></td>
          <td><?= $r['kod'] ? '<a href="' . e(url('staf/lihat.php?kod=' . urlencode($r['kod']))) . '">' . e($r['kod']) . '</a>' : '—' ?></td>
          <td class="nowrap"><?php if ($tapis !== 'dijadikan_faq'): ?><a class="btn sm" href="<?= e(url('staf/faq.php?dari_soalan=' . $r['id'])) ?>">Jadikan FAQ</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div></div>
  <?php if ($tapis === 'baru' && $senarai): ?><button class="btn sec mt">Abaikan yang dipilih</button><?php endif; ?>
</form>
<?php bawah();
