<?php
require __DIR__ . '/inc/bootstrap.php';
Auth::logout(); session_start(); flash('Anda telah keluar.'); ms_redirect('login.php');
