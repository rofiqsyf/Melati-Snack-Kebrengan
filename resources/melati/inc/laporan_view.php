<?php
require_once __DIR__ . '/export_helper.php';
// Dasbor Analitik & Laporan Penjualan bersama (Admin & Pemilik):
// - Tampilan layar: KPI, Chart.js interaktif, breakdown lengkap, CSV.
// - Tampilan PDF/Cetak: dokumen resmi A4 kertas putih polos, tanpa gambar/grafik, sistematika laporan keuangan & penjualan formal.
function tampil_laporan(array $u): void {
    $awal  = $_GET['awal'] ?? date('Y-m-01');
    $akhir = $_GET['akhir'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $awal) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $akhir) || $awal > $akhir) {
        flash('Periode tidak valid.', 'err'); $awal = date('Y-m-01'); $akhir = date('Y-m-d');
    }
    if ($u['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = Laporan::buat($u['id'], $_POST['awal'], $_POST['akhir']);
        flash("Laporan #$id tersimpan ke arsip.");
        ms_redirect('admin/laporan.php?awal=' . $_POST['awal'] . '&akhir=' . $_POST['akhir']);
    }

    $r      = Laporan::rekap($awal, $akhir);
    $trx    = Laporan::transaksi($awal, $akhir);
    $top    = Laporan::produkTerlaris($awal, $akhir);
    $har    = Laporan::harian($awal, $akhir);
    $kat    = Laporan::perKategori($awal, $akhir);
    $bayar  = Laporan::perMetodeBayar($awal, $akhir);
    $ambil  = Laporan::perMetodeAmbil($awal, $akhir);
    $jam    = Laporan::perJam($awal, $akhir);
    $cust   = Laporan::pelangganTeratas($awal, $akhir);
    $stAll  = Laporan::statusBreakdown($awal, $akhir);

    $exp = $_GET['export'] ?? '';
    if ($exp === 'csv') {
        log_aktivitas('Ekspor CSV', "Mengekspor laporan penjualan periode $awal s.d. $akhir.");
        $rows = [
            ['Laporan Penjualan - ' . setting('nama_toko', 'Melati Snack')],
            ['Periode', $awal . ' s.d. ' . $akhir],
            ['Dicetak', now()],
            [],
            ['RINGKASAN'],
            ['Total Penjualan', $r['total']],
            ['Jumlah Pesanan', $r['jumlah']],
            ['Total Item Terjual', $r['item']],
            ['Rata-rata / Pesanan', round($r['avg'], 2)],
            ['Total Diskon Voucher', $r['diskon']],
            ['Total Ongkos Kirim', $r['ongkir']],
            [],
            ['RINCIAN TRANSAKSI'],
            ['No Pesanan', 'Tanggal', 'Pelanggan', 'Metode', 'Status', 'Kode Promo', 'Diskon', 'Ongkir', 'Jarak (km)', 'Total'],
        ];
        foreach ($trx as $t) {
            $rows[] = [
                $t['id_pesanan'], $t['tgl_pesanan'], $t['nama'],
                ($t['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Delivery' : 'Ambil di Tempat',
                $t['status'], $t['kode_promo'] ?? '', (float)($t['diskon'] ?? 0),
                (float)($t['ongkir'] ?? 0), (float)($t['jarak_km'] ?? 0), (float)$t['tot_harga'],
            ];
        }
        $rows[] = [];
        $rows[] = ['PRODUK / PAKET TERLARIS'];
        $rows[] = ['Nama Item', 'Qty Terjual', 'Omzet'];
        foreach ($top as $tp) $rows[] = [$tp['nm_produk'], (int)$tp['qty'], (float)$tp['omzet']];
        $rows[] = [];
        $rows[] = ['PENJUALAN PER KATEGORI'];
        $rows[] = ['Kategori', 'Qty Terjual', 'Omzet'];
        foreach ($kat as $k) $rows[] = [$k['kategori'], (int)$k['qty'], (float)$k['omzet']];
        export_csv('laporan_penjualan_' . $awal . '_sd_' . $akhir . '.csv', $rows);
    } elseif ($exp === 'xlsx') {
        log_aktivitas('Ekspor XLSX', "Mengekspor laporan penjualan periode $awal s.d. $akhir ke XLSX.");
        $shRingkasan = [
            ['Uraian', 'Nilai'],
            ['Toko', setting('nama_toko', 'Melati Snack')],
            ['Periode', "$awal s.d. $akhir"],
            ['Dicetak', now()],
            ['Total Penjualan Bersih', (float)$r['total']],
            ['Jumlah Pesanan Terbayar', (int)$r['jumlah']],
            ['Total Item Terjual', (int)$r['item']],
            ['Rata-rata / Pesanan', round((float)$r['avg'], 2)],
            ['Total Diskon Voucher', (float)$r['diskon']],
            ['Total Ongkos Kirim', (float)$r['ongkir']],
        ];
        $shTrx = [['No Pesanan', 'Tanggal', 'Pelanggan', 'Metode', 'Status', 'Kode Promo', 'Diskon', 'Ongkir', 'Jarak (km)', 'Total']];
        foreach ($trx as $t) {
            $shTrx[] = [
                (int)$t['id_pesanan'], $t['tgl_pesanan'], $t['nama'],
                ($t['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Delivery' : 'Ambil di Tempat',
                $t['status'], $t['kode_promo'] ?? '', (float)($t['diskon'] ?? 0),
                (float)($t['ongkir'] ?? 0), (float)($t['jarak_km'] ?? 0), (float)$t['tot_harga'],
            ];
        }
        $shTop = [['Nama Item', 'Tipe', 'Qty Terjual', 'Omzet']];
        foreach ($top as $tp) $shTop[] = [$tp['nm_produk'], $tp['is_paket'] ? 'Paket Hemat' : 'Produk Satuan', (int)$tp['qty'], (float)$tp['omzet']];
        $shKat = [['Kategori', 'Qty Terjual', 'Omzet']];
        foreach ($kat as $k) $shKat[] = [$k['kategori'], (int)$k['qty'], (float)$k['omzet']];
        $shHar = [['Tanggal', 'Jumlah Pesanan', 'Omzet Harian']];
        foreach ($har as $h) $shHar[] = [$h['tgl'], (int)$h['jml'], (float)$h['total']];
        $shCust = [['Nama Pelanggan', 'Username', 'Jumlah Pesanan', 'Total Belanja']];
        foreach ($cust as $c) $shCust[] = [$c['nama'], $c['username'], (int)$c['jml'], (float)$c['total']];
        export_xlsx('laporan_penjualan_' . $awal . '_sd_' . $akhir . '.xlsx', [
            'Ringkasan'       => $shRingkasan,
            'Transaksi'       => $shTrx,
            'Produk Terlaris' => $shTop,
            'Kategori'        => $shKat,
            'Omzet Harian'    => $shHar,
            'Pelanggan'       => $shCust,
        ]);
    }

    $basePath = ($u['role'] === 'admin' ? 'admin/' : 'owner/') . 'laporan.php';
    $csvUrl  = url($basePath . '?awal=' . urlencode($awal) . '&akhir=' . urlencode($akhir) . '&export=csv');
    $xlsxUrl = url($basePath . '?awal=' . urlencode($awal) . '&akhir=' . urlencode($akhir) . '&export=xlsx');
    $totSemuaStatus = array_sum(array_column($stAll, 'jml'));
    $convRate = $totSemuaStatus > 0 ? round($r['jumlah'] / $totSemuaStatus * 100, 1) : 0;
    $totOmzetTop = array_sum(array_column($top, 'omzet')) ?: 1;
    $totOmzetKat = array_sum(array_column($kat, 'omzet')) ?: 1;
    $penjualanKotor = max(0, (float)$r['total'] + (float)$r['diskon'] - (float)$r['ongkir']);

    $pemilikRow  = fetch_one('SELECT nama FROM pemilik LIMIT 1');
    $adminRow    = fetch_one('SELECT nama FROM admin LIMIT 1');
    $namaPemilik = $pemilikRow['nama'] ?? 'Pemilik Usaha';
    $namaAdmin   = $adminRow['nama'] ?? 'Admin';
    $noDok       = 'LAP/MS/' . date('Ym', strtotime($awal)) . '/' . str_pad((string)count($trx), 3, '0', STR_PAD_LEFT);
    $tokoNama    = setting('nama_toko', 'Melati Snack');

    $today = date('Y-m-d');
    $presets = [
        'Hari Ini'   => [$today, $today],
        '7 Hari'     => [date('Y-m-d', strtotime('-6 day')), $today],
        '30 Hari'    => [date('Y-m-d', strtotime('-29 day')), $today],
        'Bulan Ini'  => [date('Y-m-01'), $today],
        'Bulan Lalu' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last month'))],
    ];

    header_html('Analitik & Laporan Penjualan'); ?>

<!-- ==================== TAMPILAN CETAK / PDF RESMI (KERTAS PUTIH A4, TANPA GRAFIK/GAMBAR) ==================== -->
<div class="print-only doc-pdf">
<table class="print-frame">
<thead><tr><td><div class="pf-space"></div></td></tr></thead>
<tfoot><tr><td><div class="pf-space"></div></td></tr></tfoot>
<tbody><tr><td>
  <div class="kop-laporan">
    <div class="kop-title"><?= e(strtoupper($tokoNama)) ?></div>
    <div class="kop-sub"><?= e(setting('alamat_gerai')) ?> | Telp/WA: <?= e(setting('wa_gerai')) ?></div>
    <div class="kop-doc">LAPORAN KEUANGAN DAN PENJUALAN</div>
  </div>

  <table class="doc-meta-tbl">
    <tr>
      <td style="width:18%">Nomor Dokumen</td><td style="width:32%">: <b><?= e($noDok) ?></b></td>
      <td style="width:18%">Tanggal Cetak</td><td style="width:32%">: <?= e(date('d F Y, H:i')) ?> WIB</td>
    </tr>
    <tr>
      <td>Periode Laporan</td><td>: <?= e(date('d F Y', strtotime($awal))) ?> s.d. <?= e(date('d F Y', strtotime($akhir))) ?></td>
      <td>Dicetak Oleh</td><td>: <?= e($u['nama']) ?> (<?= e(ucfirst($u['role'])) ?>)</td>
    </tr>
  </table>

  <h2>I. Ikhtisar Kinerja Keuangan &amp; Penjualan</h2>
  <table class="doc-tbl">
    <tr><th style="width:55%">Uraian</th><th class="r" style="width:45%">Nilai</th></tr>
    <tr><td>Penjualan Kotor (Produk &amp; Paket)</td><td class="r"><?= rp($penjualanKotor) ?></td></tr>
    <tr><td>Dikurangi: Total Diskon / Potongan Voucher</td><td class="r">(-) <?= rp($r['diskon']) ?></td></tr>
    <tr><td>Ditambah: Total Ongkos Kirim (Delivery)</td><td class="r">(+) <?= rp($r['ongkir']) ?></td></tr>
    <tr class="doc-total-row"><td><b>Total Penerimaan Bersih (Net Sales)</b></td><td class="r"><b><?= rp($r['total']) ?></b></td></tr>
    <tr><td>Jumlah Pesanan Terbayar / Total Pesanan</td><td class="r"><?= (int)$r['jumlah'] ?> / <?= $totSemuaStatus ?> pesanan (konversi <?= $convRate ?>%)</td></tr>
    <tr><td>Total Kuantitas Item Terjual</td><td class="r"><?= (int)$r['item'] ?> unit</td></tr>
    <tr><td>Rata-rata Nilai per Transaksi</td><td class="r"><?= rp($r['avg']) ?></td></tr>
    <?php if ($r['growth'] !== null): ?>
    <tr><td>Pertumbuhan vs Periode Sebelumnya (<?= rp($r['prev_total']) ?>)</td><td class="r"><?= $r['growth'] >= 0 ? '+' : '' ?><?= $r['growth'] ?>%</td></tr>
    <?php endif; ?>
  </table>

  <h2>II. Rekapitulasi Penjualan per Kategori</h2>
  <table class="doc-tbl">
    <tr><th style="width:6%" class="c">No</th><th>Kategori</th><th class="r" style="width:16%">Qty Terjual</th><th class="r" style="width:24%">Omzet</th><th class="r" style="width:14%">Porsi</th></tr>
    <?php if ($kat): foreach ($kat as $i => $k): ?>
    <tr>
      <td class="c"><?= $i + 1 ?></td>
      <td><?= e($k['kategori']) ?></td>
      <td class="r"><?= (int)$k['qty'] ?></td>
      <td class="r"><?= rp($k['omzet']) ?></td>
      <td class="r"><?= number_format((float)$k['omzet'] / $totOmzetKat * 100, 1) ?>%</td>
    </tr>
    <?php endforeach; else: ?><tr><td colspan="5" class="c">Tidak ada data penjualan pada periode ini.</td></tr><?php endif; ?>
  </table>

  <h2>III. Distribusi Metode Pembayaran &amp; Penerimaan</h2>
  <table class="doc-tbl" style="margin-bottom:8px">
    <tr><th>Metode Pembayaran</th><th class="r" style="width:20%">Jumlah Pesanan</th><th class="r" style="width:26%">Total Nominal</th></tr>
    <?php if ($bayar): foreach ($bayar as $b): ?>
    <tr><td><?= e(ucfirst($b['metode'])) ?></td><td class="r"><?= (int)$b['jml'] ?></td><td class="r"><?= rp($b['total']) ?></td></tr>
    <?php endforeach; else: ?><tr><td colspan="3" class="c">Tidak ada data pembayaran.</td></tr><?php endif; ?>
  </table>
  <table class="doc-tbl">
    <tr><th>Metode Penerimaan</th><th class="r" style="width:20%">Jumlah Pesanan</th><th class="r" style="width:18%">Rata-rata Jarak</th><th class="r" style="width:22%">Total Nominal</th></tr>
    <?php if ($ambil): foreach ($ambil as $a): $isD = $a['metode'] === 'delivery'; ?>
    <tr>
      <td><?= $isD ? 'Delivery (Antar)' : 'Ambil di Tempat' ?></td>
      <td class="r"><?= (int)$a['jml'] ?></td>
      <td class="r"><?= $isD && $a['avg_jarak'] > 0 ? number_format((float)$a['avg_jarak'], 2) . ' km' : '-' ?></td>
      <td class="r"><?= rp($a['total']) ?></td>
    </tr>
    <?php endforeach; else: ?><tr><td colspan="4" class="c">Tidak ada data penerimaan.</td></tr><?php endif; ?>
  </table>

  <h2>IV. Rekapitulasi Omzet Harian</h2>
  <table class="doc-tbl">
    <tr><th style="width:6%" class="c">No</th><th>Tanggal</th><th class="r" style="width:22%">Jumlah Pesanan</th><th class="r" style="width:26%">Omzet Harian</th></tr>
    <?php if ($har): foreach ($har as $i => $h): ?>
    <tr>
      <td class="c"><?= $i + 1 ?></td>
      <td><?= e(date('d F Y', strtotime($h['tgl']))) ?></td>
      <td class="r"><?= (int)$h['jml'] ?></td>
      <td class="r"><?= rp($h['total']) ?></td>
    </tr>
    <?php endforeach; else: ?><tr><td colspan="4" class="c">Tidak ada transaksi harian pada periode ini.</td></tr><?php endif; ?>
  </table>

  <h2>V. Peringkat Produk &amp; Paket Terlaris</h2>
  <table class="doc-tbl">
    <tr><th style="width:6%" class="c">No</th><th>Nama Item</th><th style="width:16%">Tipe</th><th class="r" style="width:12%">Qty</th><th class="r" style="width:22%">Omzet</th><th class="r" style="width:12%">Porsi</th></tr>
    <?php if ($top): foreach ($top as $i => $t): ?>
    <tr>
      <td class="c"><?= $i + 1 ?></td>
      <td><?= e($t['nm_produk']) ?></td>
      <td><?= $t['is_paket'] ? 'Paket Hemat' : 'Produk Satuan' ?></td>
      <td class="r"><?= (int)$t['qty'] ?></td>
      <td class="r"><?= rp($t['omzet']) ?></td>
      <td class="r"><?= number_format((float)$t['omzet'] / $totOmzetTop * 100, 1) ?>%</td>
    </tr>
    <?php endforeach; else: ?><tr><td colspan="6" class="c">Tidak ada data produk terjual.</td></tr><?php endif; ?>
  </table>

  <h2>VI. Pelanggan Teratas</h2>
  <table class="doc-tbl">
    <tr><th style="width:6%" class="c">No</th><th>Nama Pelanggan</th><th style="width:22%">Username</th><th class="r" style="width:18%">Jumlah Pesanan</th><th class="r" style="width:24%">Total Belanja</th></tr>
    <?php if ($cust): foreach ($cust as $i => $c): ?>
    <tr>
      <td class="c"><?= $i + 1 ?></td>
      <td><?= e($c['nama']) ?></td>
      <td>@<?= e($c['username']) ?></td>
      <td class="r"><?= (int)$c['jml'] ?></td>
      <td class="r"><?= rp($c['total']) ?></td>
    </tr>
    <?php endforeach; else: ?><tr><td colspan="5" class="c">Tidak ada data pelanggan.</td></tr><?php endif; ?>
  </table>

  <h2>VII. Daftar Rincian Transaksi (<?= count($trx) ?>)</h2>
  <table class="doc-tbl">
    <tr><th style="width:5%" class="c">No</th><th style="width:8%" class="c">ID</th><th style="width:18%">Tanggal</th><th>Pelanggan</th><th style="width:12%">Metode</th><th class="r" style="width:13%">Diskon</th><th class="r" style="width:12%">Ongkir</th><th class="r" style="width:15%">Total</th></tr>
    <?php if ($trx): foreach ($trx as $i => $t): ?>
    <tr>
      <td class="c"><?= $i + 1 ?></td>
      <td class="c">#<?= $t['id_pesanan'] ?></td>
      <td><?= e(date('d/m/Y H:i', strtotime($t['tgl_pesanan']))) ?></td>
      <td><?= e($t['nama']) ?></td>
      <td><?= ($t['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Delivery' : 'Pickup' ?></td>
      <td class="r"><?= (float)($t['diskon'] ?? 0) > 0 ? rp($t['diskon']) : '-' ?></td>
      <td class="r"><?= (float)($t['ongkir'] ?? 0) > 0 ? rp($t['ongkir']) : '-' ?></td>
      <td class="r"><?= rp($t['tot_harga']) ?></td>
    </tr>
    <?php endforeach; ?>
    <tr class="doc-total-row">
      <td colspan="5" class="r"><b>JUMLAH TOTAL</b></td>
      <td class="r"><b><?= rp($r['diskon']) ?></b></td>
      <td class="r"><b><?= rp($r['ongkir']) ?></b></td>
      <td class="r"><b><?= rp($r['total']) ?></b></td>
    </tr>
    <?php else: ?><tr><td colspan="8" class="c">Tidak ada transaksi terbayar pada periode ini.</td></tr><?php endif; ?>
  </table>

  <div class="ttd-wrap" style="display:flex!important;justify-content:flex-end">
    <div class="ttd-box" style="min-width:220px">
      <div>Wonosobo, <?= e(date('d F Y')) ?></div>
      <div>Mengetahui, Pemilik <?= e($tokoNama) ?></div>
      <div class="ttd-space"></div>
      <b><?= e($namaPemilik) ?></b>
    </div>
  </div>
</td></tr></tbody>
</table>
</div>

<!-- ==================== TAMPILAN LAYAR INTERAKTIF (WEB) ==================== -->
<div class="noprint">
  <div class="page-head">
    <div>
      <h1>Analitik &amp; laporan penjualan.</h1>
      <p>Periode <b><?= e(date('d M Y', strtotime($awal))) ?></b> s.d. <b><?= e(date('d M Y', strtotime($akhir))) ?></b> · Konversi terbayar <b><?= $convRate ?>%</b></p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php if ($u['role'] === 'admin'): ?>
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="awal" value="<?= e($awal) ?>"><input type="hidden" name="akhir" value="<?= e($akhir) ?>"><button class="btn small sec">Simpan Arsip</button></form>
      <?php endif; ?>
      <a class="btn small sec" href="<?= e($csvUrl) ?>">Ekspor CSV</a>
      <a class="btn small sec" href="<?= e($xlsxUrl) ?>">Ekspor XLSX</a>
      <button type="button" class="btn small fire" onclick="print()">Ekspor PDF</button>
    </div>
  </div>

  <div class="notif-tabs" style="margin-bottom:12px">
    <?php foreach ($presets as $lbl => [$pa, $pb]): ?>
      <a href="<?= e(url("$basePath?awal=$pa&akhir=$pb")) ?>" class="<?= ($awal === $pa && $akhir === $pb) ? 'on' : '' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>

  <form class="row card" style="margin-bottom:20px;padding:16px 18px">
    <div><label style="margin-top:0">Dari Tanggal</label><input type="date" name="awal" value="<?= e($awal) ?>"></div>
    <div><label style="margin-top:0">Sampai Tanggal</label><input type="date" name="akhir" value="<?= e($akhir) ?>"></div>
    <div style="flex:0"><button class="btn fire">Tampilkan</button></div>
  </form>

  <div class="stats">
    <div class="stat">
      <span>Total Omzet</span>
      <b><?= rp($r['total']) ?></b>
      <?php if ($r['growth'] !== null): ?>
        <small class="kpi-sub <?= $r['growth'] >= 0 ? 'up' : 'dn' ?>"><?= $r['growth'] >= 0 ? '+' : '' ?><?= $r['growth'] ?>% vs periode lalu</small>
      <?php endif; ?>
    </div>
    <div class="stat"><span>Pesanan Terbayar</span><b><?= (int)$r['jumlah'] ?></b><small class="kpi-sub">Dari <?= $totSemuaStatus ?> total pesanan</small></div>
    <div class="stat"><span>Rata-rata / Pesanan</span><b><?= rp($r['avg']) ?></b><small class="kpi-sub"><?= (int)$r['item'] ?> item terjual</small></div>
    <div class="stat"><span>Diskon &amp; Ongkir</span><b><?= rp($r['diskon']) ?></b><small class="kpi-sub">Ongkir terkumpul <?= rp($r['ongkir']) ?></small></div>
  </div>

  <div class="chart-grid">
    <div class="card">
      <div class="sec-head" style="margin-bottom:10px"><h2 style="margin:0">Tren Omzet Harian</h2><span class="muted" style="font-size:.8rem"><?= count($har) ?> hari bertransaksi</span></div>
      <div style="height:260px;position:relative"><canvas id="ch-harian"></canvas></div>
    </div>
    <div class="card">
      <div class="sec-head" style="margin-bottom:10px"><h2 style="margin:0">Komposisi Kategori</h2></div>
      <div style="height:260px;position:relative"><canvas id="ch-kat"></canvas></div>
    </div>
  </div>

  <div class="chart-grid" style="margin-top:18px">
    <div class="card">
      <div class="sec-head" style="margin-bottom:10px"><h2 style="margin:0">Distribusi Jam Ramai (WIB)</h2></div>
      <div style="height:220px;position:relative"><canvas id="ch-jam"></canvas></div>
    </div>
    <div class="card">
      <h2 style="margin:0 0 12px">Metode Bayar &amp; Pengambilan</h2>
      <div class="adm-sec-lbl">Metode Pembayaran</div>
      <?php foreach ($bayar as $b): ?>
        <div class="adm-item-row"><span><?= e(ucfirst($b['metode'])) ?> <span class="muted">(<?= (int)$b['jml'] ?>)</span></span><b><?= rp($b['total']) ?></b></div>
      <?php endforeach; if (!$bayar) echo '<p class="muted" style="margin:0 0 10px">Belum ada data.</p>'; ?>
      <div class="adm-sec-lbl" style="margin-top:14px">Metode Penerimaan</div>
      <?php foreach ($ambil as $a): $isD = $a['metode'] === 'delivery'; ?>
        <div class="adm-item-row">
          <span><?= $isD ? 'Delivery' : 'Ambil di Tempat' ?> <span class="muted">(<?= (int)$a['jml'] ?><?= $isD && $a['avg_jarak'] > 0 ? ', rata-rata ' . number_format((float)$a['avg_jarak'], 2) . ' km' : '' ?>)</span></span>
          <b><?= rp($a['total']) ?></b>
        </div>
      <?php endforeach; if (!$ambil) echo '<p class="muted" style="margin:0">Belum ada data.</p>'; ?>
      <div class="adm-sec-lbl" style="margin-top:14px">Status Seluruh Pesanan</div>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <?php foreach ($stAll as $sa): ?><span class="tag gray"><?= e($sa['status']) ?>: <b><?= (int)$sa['jml'] ?></b></span><?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="chart-grid" style="margin-top:18px">
    <div class="card">
      <h2>Produk &amp; Paket Terlaris</h2>
      <div class="tw" style="box-shadow:none"><table>
        <tr><th>Item</th><th class="r">Qty</th><th class="r">Omzet</th><th style="width:90px">Porsi</th></tr>
        <?php foreach ($top as $t): $pct = round((float)$t['omzet'] / $totOmzetTop * 100); ?>
        <tr>
          <td><b><?= e($t['nm_produk']) ?></b><?= $t['is_paket'] ? ' <span class="tag orange">Paket</span>' : '' ?></td>
          <td class="r"><?= (int)$t['qty'] ?></td>
          <td class="r"><b><?= rp($t['omzet']) ?></b></td>
          <td><div class="quota-bar"><i style="width:<?= $pct ?>%"></i></div><small class="muted"><?= $pct ?>%</small></td>
        </tr>
        <?php endforeach; if (!$top) echo '<tr><td colspan="4" class="muted">Belum ada penjualan pada periode ini.</td></tr>'; ?>
      </table></div>
    </div>

    <div class="card">
      <h2>Pelanggan Teratas</h2>
      <div class="tw" style="box-shadow:none"><table>
        <tr><th>Pelanggan</th><th class="r">Pesanan</th><th class="r">Total Belanja</th></tr>
        <?php foreach ($cust as $c): ?>
        <tr>
          <td><b><?= e($c['nama']) ?></b><div class="muted" style="font-size:.75rem">@<?= e($c['username']) ?></div></td>
          <td class="r"><?= (int)$c['jml'] ?></td>
          <td class="r"><b><?= rp($c['total']) ?></b></td>
        </tr>
        <?php endforeach; if (!$cust) echo '<tr><td colspan="3" class="muted">Belum ada data pelanggan.</td></tr>'; ?>
      </table></div>
    </div>
  </div>

  <div class="card" style="margin-top:18px">
    <h2>Rincian Transaksi (<?= count($trx) ?>)</h2>
    <div class="tw" style="box-shadow:none"><table>
      <tr><th>#</th><th>Tanggal</th><th>Pelanggan</th><th>Metode</th><th class="r">Diskon</th><th class="r">Ongkir</th><th class="r">Total</th><th>Status</th></tr>
      <?php foreach ($trx as $t): ?>
      <tr>
        <td><a href="<?= url('pesanan.php?id=' . $t['id_pesanan']) ?>"><b>#<?= $t['id_pesanan'] ?></b></a></td>
        <td style="white-space:nowrap"><?= e(date('d M Y, H:i', strtotime($t['tgl_pesanan']))) ?></td>
        <td><?= e($t['nama']) ?></td>
        <td><span class="tag <?= ($t['metode_ambil'] ?? 'pickup') === 'delivery' ? 'blue' : 'gray' ?>"><?= ($t['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Delivery' : 'Pickup' ?></span></td>
        <td class="r"><?= (float)($t['diskon'] ?? 0) > 0 ? '- ' . rp($t['diskon']) : '-' ?></td>
        <td class="r"><?= (float)($t['ongkir'] ?? 0) > 0 ? rp($t['ongkir']) : '-' ?></td>
        <td class="r"><b><?= rp($t['tot_harga']) ?></b></td>
        <td><?= badge_status($t['status']) ?></td>
      </tr>
      <?php endforeach; if (!$trx) echo '<tr><td colspan="8" class="muted">Belum ada transaksi terbayar.</td></tr>'; ?>
    </table></div>
  </div>

  <div class="card" style="margin-top:18px">
    <h2>Arsip Laporan Tersimpan</h2>
    <div class="tw" style="box-shadow:none"><table>
      <tr><th>#</th><th>Dibuat</th><th>Periode</th><th class="r">Penjualan</th><th class="r">Pesanan</th></tr>
      <?php foreach (fetch_all('SELECT * FROM laporan ORDER BY id_laporan DESC LIMIT 20') as $l): ?>
      <tr>
        <td><?= $l['id_laporan'] ?></td>
        <td><?= e(date('d M Y, H:i', strtotime($l['tanggal']))) ?></td>
        <td><a href="<?= e(url("$basePath?awal={$l['periode_awal']}&akhir={$l['periode_akhir']}")) ?>"><?= e($l['periode_awal']) ?> – <?= e($l['periode_akhir']) ?></a></td>
        <td class="r"><b><?= rp($l['tot_penjualan']) ?></b></td>
        <td class="r"><?= (int)$l['jml_pesanan'] ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function(){
  if(typeof Chart==='undefined') return;
  Chart.defaults.font.family='Figtree,system-ui,sans-serif';
  Chart.defaults.color='#7e6d63';
  var harLabels = <?= json_encode(array_column($har, 'tgl')) ?>;
  var harData   = <?= json_encode(array_map('floatval', array_column($har, 'total'))) ?>;
  var katLabels = <?= json_encode(array_column($kat, 'kategori')) ?>;
  var katData   = <?= json_encode(array_map('floatval', array_column($kat, 'omzet'))) ?>;
  var jamLabels = <?= json_encode(array_map(fn($j) => sprintf('%02d:00', $j['jam']), $jam)) ?>;
  var jamData   = <?= json_encode(array_map('intval', array_column($jam, 'jml'))) ?>;

  new Chart(document.getElementById('ch-harian'),{
    type:'line',
    data:{labels:harLabels.length?harLabels:['Belum ada'],datasets:[{label:'Omzet (Rp)',data:harData.length?harData:[0],borderColor:'#e86a24',backgroundColor:'rgba(232,106,36,0.14)',fill:true,tension:0.35,pointRadius:4,pointBackgroundColor:'#e86a24'}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,grid:{color:'#efe7dd'}},x:{grid:{display:false}}}}
  });
  new Chart(document.getElementById('ch-kat'),{
    type:'doughnut',
    data:{labels:katLabels.length?katLabels:['Belum ada'],datasets:[{data:katData.length?katData:[1],backgroundColor:['#e86a24','#5a4236','#d17e22','#b04e36','#f5a25d','#9c7f6e'],borderWidth:2,borderColor:'#fff'}]},
    options:{responsive:true,maintainAspectRatio:false,cutout:'62%',plugins:{legend:{position:'bottom'}}}
  });
  new Chart(document.getElementById('ch-jam'),{
    type:'bar',
    data:{labels:jamLabels,datasets:[{label:'Pesanan',data:jamData,backgroundColor:'#e86a24',borderRadius:6}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:'#efe7dd'}},x:{grid:{display:false},ticks:{maxTicksLimit:12}}}}
  });
})();
</script>
<?php footer_html(); }
