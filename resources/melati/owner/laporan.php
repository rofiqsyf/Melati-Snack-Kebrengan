<?php
require __DIR__ . '/../inc/layout.php'; require __DIR__ . '/../inc/laporan_view.php';
tampil_laporan(require_role('pemilik'));
