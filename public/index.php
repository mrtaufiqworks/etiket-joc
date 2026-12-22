<?php
require __DIR__ . '/../app/bootstrap.php';
atas('Tanya Kami');
?>
<section class="hero">
  <h1>Ada soalan atau masalah?</h1>
  <p>Tanya pembantu maya kami dahulu. Jika jawapan tiada, anda boleh terus membuka tiket aduan.</p>
</section>

<div class="chat card" id="chat"
     data-api="<?= e(url('api/chat.php')) ?>"
     data-tiket="<?= e(url('tiket-baru.php')) ?>">
  <div class="chat-log" id="chatLog" aria-live="polite">
    <div class="msg bot"><div class="bubble"><?= e(tetapan('MESEJ_ALUAN')) ?></div></div>
  </div>
  <form class="chat-form" id="chatForm" autocomplete="off">
    <input id="chatInput" maxlength="500" placeholder="Taip soalan anda…" aria-label="Soalan">
    <button class="btn" type="submit">Hantar</button>
  </form>
  <div class="hint chat-hint">Jangan masukkan No. IC, no. telefon atau maklumat peribadi lain dalam chat ini.</div>
</div>

<div class="grid2 pintas">
  <a class="card pintas-item" href="<?= e(url('tiket-baru.php')) ?>"><b>Buka Tiket Aduan</b><span>Hantar aduan atau permohonan terus kepada pegawai.</span></a>
  <a class="card pintas-item" href="<?= e(url('tiket-saya.php')) ?>"><b>Tiket Saya</b><span>Semak status dan kemas kini tiket anda.</span></a>
</div>
<?php bawah();
