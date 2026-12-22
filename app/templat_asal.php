<?php
// Templat emel asal. Dimasukkan oleh pasang.php (INSERT IGNORE — tidak menimpa templat yang telah disunting).
$kaki = "\n\nTerima kasih.\n{{NamaSistem}}\n(Emel ini dijana oleh sistem e-Tiket.)";
return [
    ['KOD_LOG_MASUK', 'Kod log masuk e-Tiket: {{Kod}}',
        "Assalamualaikum dan salam sejahtera,\n\nKod log masuk e-Tiket anda ialah:\n\n{{Kod}}\n\nKod ini sah selama {{Minit}} minit. Jangan kongsi kod ini dengan sesiapa.\nJika anda tidak meminta kod ini, abaikan emel ini." . $kaki],
    ['TIKET_DITERIMA', '[{{IDTiket}}] Aduan anda telah diterima',
        "Assalamualaikum dan salam sejahtera {{Nama}},\n\nAduan anda telah diterima.\n\nID Tiket : {{IDTiket}}\nKategori : {{Kategori}}\nStatus   : {{Status}}\n\nSemak status tiket anda di:\n{{Link}}\n\nTempoh jangkaan penyelesaian ialah 5 hingga 7 hari bekerja." . $kaki],
    ['TIKET_DIAGIHKAN', '[{{IDTiket}}] Tiket baru diagihkan kepada anda',
        "Tiket baru telah diagihkan kepada anda.\n\nID Tiket   : {{IDTiket}}\nKategori   : {{Kategori}}\nNama       : {{Nama}}\nKeterangan :\n{{Keterangan}}\n\nBuka tiket:\n{{LinkStaf}}" . $kaki],
    ['KEMASKINI', '[{{IDTiket}}] Kemas kini aduan anda',
        "Assalamualaikum dan salam sejahtera {{Nama}},\n\nTerdapat kemas kini bagi aduan anda.\n\nID Tiket : {{IDTiket}}\nStatus   : {{Status}}\n\nCatatan:\n{{Catatan}}\n\nLihat tiket anda di:\n{{Link}}" . $kaki],
    ['PERLU_MAKLUMAT', '[{{IDTiket}}] Maklumat tambahan diperlukan',
        "Assalamualaikum dan salam sejahtera {{Nama}},\n\nKami memerlukan maklumat tambahan untuk meneruskan tindakan ke atas aduan anda ({{IDTiket}}):\n\n{{Catatan}}\n\nSila log masuk dan hantar maklumat atau lampiran di:\n{{Link}}" . $kaki],
    ['SELESAI', '[{{IDTiket}}] Aduan anda telah diselesaikan',
        "Assalamualaikum dan salam sejahtera {{Nama}},\n\nAduan anda ({{IDTiket}}) telah diselesaikan.\n\nCatatan:\n{{Catatan}}\n\nSila beri maklum balas di pautan berikut. Jika anda tidak berpuas hati, tiket akan dibuka semula:\n{{Link}}\n\nTiket akan ditutup secara automatik selepas 7 hari." . $kaki],
    ['PELAJAR_TAMBAH', '[{{IDTiket}}] Pelajar telah menghantar maklumat tambahan',
        "Pelajar {{Nama}} telah menghantar maklumat tambahan bagi tiket {{IDTiket}}:\n\n{{Maklumat}}\n\nStatus kini: Dalam Tindakan.\n\nBuka tiket:\n{{LinkStaf}}" . $kaki],
    ['DIBUKA_SEMULA', '[{{IDTiket}}] Tiket dibuka semula oleh pelajar',
        "Pelajar {{Nama}} tidak berpuas hati dan tiket {{IDTiket}} telah dibuka semula.\n\nUlasan pelajar:\n{{Ulasan}}\n\nBuka tiket:\n{{LinkStaf}}" . $kaki],
    ['PERINGATAN_PIC', 'Peringatan: {{Bilangan}} tiket mencapai SLA',
        "Tiket berikut telah mencapai sasaran SLA dan belum selesai:\n\n{{Senarai}}\n\nPanel staf:\n{{LinkStaf}}" . $kaki],
    ['PERINGATAN_ADMIN', 'Amaran: {{Bilangan}} tiket melebihi SLA maksimum',
        "Tiket berikut telah melebihi SLA maksimum:\n\n{{Senarai}}\n\nPanel staf:\n{{LinkStaf}}" . $kaki],
];
