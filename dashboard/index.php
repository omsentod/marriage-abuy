<?php
declare(strict_types=1);

// Redirect .../dashboard (without trailing slash) to .../dashboard/ so relative assets/ and ../api/ paths resolve.
$rawRequestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
$requestPath = !str_starts_with($rawRequestUri, '//') ? (string) parse_url($rawRequestUri, PHP_URL_PATH) : '';
if (preg_match('#^(?:/[A-Za-z0-9._-]+)*/dashboard$#', $requestPath) === 1) {
    $rawQuery = (string) parse_url($rawRequestUri, PHP_URL_QUERY);
    $safeQuery = str_replace(["\r", "\n"], '', $rawQuery);
    header('Location: dashboard/' . ($safeQuery !== '' ? '?' . $safeQuery : ''), true, 302);
    exit;
}

require_once dirname(__DIR__) . '/api/lib/Security.php';

Security::sendSecurityHeaders(false);
Security::startHardenedSession();
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark" data-material="regular">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Guest Console · Erga &amp; Rifqi</title>
  <link rel="stylesheet" href="../vendor/fonts.googleapis.com/inter.css">
  <link rel="stylesheet" href="../vendor/fonts.googleapis.com/playfair-display.css">
  <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>
  <!-- Atmospheric backdrop so glass layers sample real color & luminance variation -->
  <div class="backdrop-stage" aria-hidden="true">
    <div class="orb orb-gold"></div>
    <div class="orb orb-indigo"></div>
    <div class="orb orb-emerald"></div>
    <div class="backdrop-grid"></div>
  </div>

  <!-- Optional Chromium SVG displacement filter for pill liquid-glass lensing -->
  <svg class="sr-only-svg" width="0" height="0" aria-hidden="true" focusable="false">
    <defs>
      <filter id="abuy-liquid-lens" x="-10%" y="-10%" width="120%" height="120%" color-interpolation-filters="sRGB">
        <feTurbulence type="fractalNoise" baseFrequency="0.015 0.025" numOctaves="2" seed="7" result="noise" />
        <feGaussianBlur in="noise" stdDeviation="2.5" result="smoothNoise" />
        <feDisplacementMap in="SourceGraphic" in2="smoothNoise" scale="6" xChannelSelector="R" yChannelSelector="G" />
      </filter>
    </defs>
  </svg>

  <!-- Layered top progressive blur -->
  <div class="progressive-blur-top" aria-hidden="true">
    <div></div><div></div><div></div><div></div>
  </div>

  <!-- Auth Gate Screen -->
  <main id="auth-screen" class="auth-screen hidden">
    <section class="glass auth-card" aria-labelledby="auth-title">
      <div class="auth-eyebrow">
        <span class="status-dot is-live"></span>
        <span>ERGA &amp; RIFQI · 24 JANUARI 2027</span>
      </div>
      <h1 id="auth-title" class="auth-heading">Masuk Guest Console</h1>
      <p id="auth-subtitle" class="auth-subtitle">Kelola daftar tamu, sapaan gender dinamis, dan pengiriman link undangan WhatsApp Web.</p>

      <div id="auth-error" class="form-alert is-error hidden" role="alert"></div>

      <form id="auth-form" class="glass-plate auth-form" novalidate>
        <div class="field-group">
          <label for="auth-username" class="field-label">Username Admin</label>
          <input id="auth-username" name="username" type="text" class="field-input" autocomplete="username" minlength="3" maxlength="32" required placeholder="contoh: admin_rabi">
        </div>
        <div class="field-group">
          <label for="auth-password" class="field-label">Kata Sandi</label>
          <input id="auth-password" name="password" type="password" class="field-input" autocomplete="current-password" minlength="12" maxlength="128" required placeholder="Minimal 12 karakter">
        </div>
        <div id="auth-confirm-wrap" class="field-group hidden">
          <label for="auth-password-confirm" class="field-label">Konfirmasi Kata Sandi</label>
          <input id="auth-password-confirm" name="password_confirm" type="password" class="field-input" autocomplete="new-password" minlength="12" maxlength="128" placeholder="Ulangi kata sandi">
        </div>
        <button id="auth-submit" type="submit" class="btn btn-primary btn-full">Masuk ke Dashboard</button>
      </form>
    </section>
  </main>

  <!-- Main Authenticated Dashboard -->
  <div id="app-shell" class="app-shell hidden">
    <div class="outer-rail outer-rail-left" aria-hidden="true"></div>
    <div class="outer-rail outer-rail-right" aria-hidden="true"></div>

    <!-- Top Floating Glass Pill Navigation -->
    <header class="topbar-wrap">
      <nav class="glass glass-pill topbar" aria-label="Navigasi Dashboard">
        <div class="topbar-brand">
          <div class="brand-mark" aria-hidden="true">E&amp;R</div>
          <div class="brand-copy">
            <span class="brand-title">Guest Console</span>
            <span class="brand-meta">
              <span class="status-dot is-live"></span>
              <span id="db-status-label">MySQL · marriage_abuy</span>
            </span>
          </div>
        </div>

        <div class="topbar-actions">
          <button id="btn-toggle-material" type="button" class="btn btn-glass-pill" title="Alihkan mode Glass / Solid">
            <span class="btn-dot"></span>
            <span id="material-label">Glass Mode</span>
          </button>
          <button id="btn-open-import" type="button" class="btn btn-glass-pill">Import Excel</button>
          <button id="btn-open-settings" type="button" class="btn btn-glass-pill">Pengaturan</button>
          <a id="btn-export-csv" href="../api/export.php" class="btn btn-glass-pill">Export CSV</a>
          <button id="btn-open-add" type="button" class="btn btn-primary btn-pill">+ Tambah Tamu</button>
          <button id="btn-logout" type="button" class="btn btn-ghost-danger" title="Keluar sesi admin">Keluar</button>
        </div>
      </nav>
    </header>

    <main class="workspace-container">
      <!-- KPI Bento Row (First-Glance Monitor) -->
      <section class="kpi-grid" aria-label="Ringkasan Tamu">
        <button type="button" class="glass kpi-card is-interactive" data-kpi-filter="all">
          <div class="kpi-top">
            <span class="kpi-label">Total Tamu</span>
            <span class="kpi-chip">Database</span>
          </div>
          <div class="kpi-value tabular-nums" id="kpi-total">0</div>
          <div class="kpi-foot">
            <span id="kpi-total-sub" class="kpi-sub">Semua daftar undangan</span>
          </div>
          <div class="share-track"><div class="share-fill fill-accent" id="bar-total"></div></div>
        </button>

        <button type="button" class="glass kpi-card is-interactive" data-kpi-filter="needs_gender">
          <div class="kpi-top">
            <span class="kpi-label">Perlu Cek Gender</span>
            <span class="kpi-chip chip-warn">Review</span>
          </div>
          <div class="kpi-value tabular-nums" id="kpi-neutral">0</div>
          <div class="kpi-foot">
            <span id="kpi-gender-sub" class="kpi-sub">L 0 · P 0 · Psg 0</span>
          </div>
          <div class="share-track"><div class="share-fill fill-warn" id="bar-gender"></div></div>
        </button>

        <button type="button" class="glass kpi-card is-interactive" data-kpi-filter="has_wa">
          <div class="kpi-top">
            <span class="kpi-label">No. WA Siap</span>
            <span class="kpi-chip chip-emerald">Kontak</span>
          </div>
          <div class="kpi-value tabular-nums" id="kpi-has-wa">0</div>
          <div class="kpi-foot">
            <span id="kpi-no-wa-sub" class="kpi-sub">0 belum ada nomor</span>
          </div>
          <div class="share-track"><div class="share-fill fill-emerald" id="bar-has-wa"></div></div>
        </button>

        <button type="button" class="glass kpi-card is-interactive" data-kpi-filter="sent">
          <div class="kpi-top">
            <span class="kpi-label">Terkirim WA Web</span>
            <span class="kpi-chip chip-blue">Progres</span>
          </div>
          <div class="kpi-value tabular-nums" id="kpi-sent">0</div>
          <div class="kpi-foot">
            <span id="kpi-pending-sub" class="kpi-sub">0 menunggu kirim</span>
          </div>
          <div class="share-track"><div class="share-fill fill-blue" id="bar-sent"></div></div>
        </button>
      </section>

      <!-- Main Workspace Glass Shell + Stabilized Plate for Dense Table -->
      <section class="glass workspace-panel" aria-label="Manajemen Daftar Tamu">
        <div class="workspace-header">
          <div>
            <h2 class="workspace-title">Daftar Undangan &amp; Pengiriman WhatsApp Web</h2>
            <p class="workspace-meta" id="workspace-meta">Memuat data tamu…</p>
          </div>
          <div class="workspace-controls">
            <div class="search-wrap">
              <label for="search-input" class="sr-only">Cari tamu</label>
              <input id="search-input" type="search" class="field-input search-input" placeholder="Cari nama, sapaan, atau no. WA…">
            </div>
            <label for="gender-filter" class="sr-only">Filter gender</label>
            <select id="gender-filter" class="field-select">
              <option value="all">Semua Gender</option>
              <option value="male">Laki-laki (Bapak/Saudara)</option>
              <option value="female">Perempuan (Ibu/Saudari)</option>
              <option value="couple">Pasangan (Bapak/ Ibu)</option>
              <option value="neutral">Netral (Default)</option>
            </select>
          </div>
        </div>

        <!-- Quick Filter Pills -->
        <div class="filter-bar" role="tablist" aria-label="Filter cepat status tamu">
          <button type="button" class="filter-pill is-active" data-filter="all">Semua</button>
          <button type="button" class="filter-pill" data-filter="needs_gender">Perlu Cek Gender</button>
          <button type="button" class="filter-pill" data-filter="has_wa">Ada No. WA</button>
          <button type="button" class="filter-pill" data-filter="no_wa">Belum Ada No. WA</button>
          <button type="button" class="filter-pill" data-filter="pending">Belum Dikirim</button>
          <button type="button" class="filter-pill" data-filter="sent">Sudah Terkirim</button>
        </div>

        <!-- Bulk Action Bar -->
        <div id="bulk-bar" class="glass-plate bulk-bar hidden" aria-live="polite">
          <div class="bulk-info">
            <strong id="bulk-count" class="tabular-nums">0</strong> tamu dipilih
          </div>
          <div class="bulk-actions">
            <button type="button" class="btn btn-plate" data-bulk-gender="male">Set Laki-laki (Bapak)</button>
            <button type="button" class="btn btn-plate" data-bulk-gender="female">Set Perempuan (Ibu)</button>
            <button type="button" class="btn btn-plate" data-bulk-gender="couple">Set Pasangan</button>
            <button type="button" class="btn btn-plate" data-bulk-salutation="Saudara">Saudara</button>
            <button type="button" class="btn btn-plate" data-bulk-salutation="Saudari">Saudari</button>
            <button type="button" class="btn btn-plate" data-bulk-wa="sent">Tandai Terkirim</button>
            <button type="button" class="btn btn-ghost-danger" id="btn-bulk-delete">Hapus</button>
          </div>
        </div>

        <!-- Stabilized Plate Container for Table -->
        <div class="glass-plate table-plate">
          <div id="table-loading" class="state-box hidden">
            <div class="spinner" aria-hidden="true"></div>
            <span>Memuat daftar undangan dari MySQL…</span>
          </div>

          <div id="table-error" class="state-box is-error hidden" role="alert">
            <span id="table-error-text">Gagal memuat data.</span>
            <button id="btn-retry-load" type="button" class="btn btn-plate">Coba Lagi</button>
          </div>

          <div id="table-empty" class="state-box hidden">
            <p class="empty-title">Belum ada tamu yang cocok dengan filter ini.</p>
            <p class="empty-sub">Import dari <code>UNDANGAN RABI.xlsx</code> atau tambahkan tamu baru.</p>
            <div class="empty-actions">
              <button id="btn-empty-import" type="button" class="btn btn-primary">Import UNDANGAN RABI.xlsx</button>
              <button id="btn-empty-reset" type="button" class="btn btn-plate">Reset Filter</button>
            </div>
          </div>

          <div id="table-scroll" class="table-scroll">
            <table class="guest-table">
              <thead>
                <tr>
                  <th class="col-check">
                    <input id="select-all-visible" type="checkbox" aria-label="Pilih semua tamu yang tampil">
                  </th>
                  <th class="col-no">No</th>
                  <th class="col-guest">Nama Tamu &amp; Tambahan</th>
                  <th class="col-gender">Gender &amp; Sapaan Dinamis</th>
                  <th class="col-phone">No. HP / WhatsApp</th>
                  <th class="col-status">Status</th>
                  <th class="col-actions">Link &amp; Kirim WA Web</th>
                </tr>
              </thead>
              <tbody id="guest-tbody"></tbody>
            </table>
          </div>

          <div class="table-footer">
            <span id="pagination-info" class="pagination-info tabular-nums">0 tamu</span>
            <div class="pagination-controls">
              <button id="btn-prev-page" type="button" class="btn btn-plate" disabled>Sebelumnya</button>
              <span id="page-indicator" class="page-indicator tabular-nums">1 / 1</span>
              <button id="btn-next-page" type="button" class="btn btn-plate" disabled>Berikutnya</button>
            </div>
          </div>
        </div>
      </section>
    </main>
  </div>

  <!-- Modal: Add / Edit Guest + Live Preview -->
  <div id="guest-modal" class="modal-scrim hidden" role="dialog" aria-modal="true" aria-labelledby="guest-modal-title">
    <div class="glass modal-shell modal-wide">
      <div class="modal-header">
        <div>
          <h3 id="guest-modal-title" class="modal-title">Tambah Tamu Undangan</h3>
          <p class="modal-sub">Atur gender, panggilan dinamis, nama tambahan, dan nomor WhatsApp.</p>
        </div>
        <button type="button" class="btn-icon-close" data-close-modal="guest-modal" aria-label="Tutup modal">&times;</button>
      </div>

      <form id="guest-form" class="modal-body-grid" novalidate>
        <input type="hidden" id="guest-id">
        <div class="glass-plate modal-form-col">
          <div class="field-group">
            <label for="guest-name" class="field-label">Nama Tamu *</label>
            <input id="guest-name" type="text" class="field-input" maxlength="160" required placeholder="Contoh: Rio, Aisyah, Putri &amp; Vian">
          </div>

          <div class="field-row-2">
            <div class="field-group">
              <label class="field-label">Gender (Otomatis ubah panggilan)</label>
              <div class="segmented-group" id="modal-gender-group">
                <button type="button" class="seg-btn" data-gender-pick="male">Laki-laki</button>
                <button type="button" class="seg-btn" data-gender-pick="female">Perempuan</button>
                <button type="button" class="seg-btn" data-gender-pick="couple">Pasangan</button>
                <button type="button" class="seg-btn is-active" data-gender-pick="neutral">Netral</button>
              </div>
              <input type="hidden" id="guest-gender" value="neutral">
            </div>

            <div class="field-group">
              <label for="guest-salutation-preset" class="field-label">Panggilan (Pengganti Bapak/ Ibu/ Saudara/ i)</label>
              <select id="guest-salutation-preset" class="field-select">
                <option value="Bapak">Bapak</option>
                <option value="Ibu">Ibu</option>
                <option value="Saudara">Saudara</option>
                <option value="Saudari">Saudari</option>
                <option value="Bapak/ Ibu">Bapak/ Ibu</option>
                <option value="Bapak/ Ibu/ Saudara/ i">Bapak/ Ibu/ Saudara/ i</option>
                <option value="Mas">Mas</option>
                <option value="Mbak">Mbak</option>
                <option value="Pak">Pak</option>
                <option value="Bu">Bu</option>
                <option value="Kak">Kak</option>
                <option value="__custom__">Ketik Kustom…</option>
              </select>
            </div>
          </div>

          <div class="field-row-2">
            <div class="field-group">
              <label for="guest-salutation" class="field-label">Teks Panggilan di Undangan</label>
              <input id="guest-salutation" type="text" class="field-input" maxlength="80" placeholder="Contoh: Bapak / Ibu / Saudara / Saudari">
            </div>
            <div class="field-group">
              <label for="guest-suffix" class="field-label">Nama / Keterangan Tambahan (Setelah Panggilan/Nama)</label>
              <input id="guest-suffix" type="text" class="field-input" maxlength="120" placeholder="Contoh: &amp; Partner, Sekeluarga, Alumni SMA">
            </div>
          </div>

          <div class="field-row-2">
            <div class="field-group">
              <label for="guest-phone" class="field-label">No. HP / WhatsApp</label>
              <input id="guest-phone" type="tel" class="field-input" maxlength="64" placeholder="Contoh: 081234567890 atau +62812...">
            </div>
            <div class="field-group">
              <label for="guest-display-mode" class="field-label">Tata Letak Nama di Cover</label>
              <select id="guest-display-mode" class="field-select">
                <option value="default">Ikuti Pengaturan Global</option>
                <option value="stacked">Terpisah (Baris Panggilan lalu Nama)</option>
                <option value="inline">Sebaris Setelah Panggilan (Bapak Nama)</option>
              </select>
            </div>
          </div>

          <div class="field-row-2">
            <div class="field-group">
              <label for="guest-category" class="field-label">Kategori / Lingkaran</label>
              <input id="guest-category" type="text" class="field-input" maxlength="80" placeholder="Teman SMA, Kantor, Keluarga…">
            </div>
            <div class="field-group">
              <label for="guest-notes" class="field-label">Catatan Internal</label>
              <input id="guest-notes" type="text" class="field-input" maxlength="255" placeholder="Opsional">
            </div>
          </div>

          <div id="guest-form-error" class="form-alert is-error hidden" role="alert"></div>

          <div class="modal-footer-actions">
            <button type="button" class="btn btn-plate" data-close-modal="guest-modal">Batal</button>
            <button id="guest-submit-btn" type="submit" class="btn btn-primary">Simpan Tamu</button>
          </div>
        </div>

        <!-- Live Cover & WA Preview -->
        <aside class="glass-plate preview-col" aria-label="Pratinjau Undangan">
          <div class="preview-block">
            <span class="preview-kicker">Pratinjau Cover Undangan</span>
            <div class="invitation-card-preview">
              <div class="inv-sub">THE WEDDING OF</div>
              <div class="inv-couple">Erga &amp; Rifqi</div>
              <div class="inv-divider"></div>
              <div class="inv-dear">Kepada Yth.</div>
              <div class="inv-salutation" id="preview-salutation">Bapak/ Ibu/ Saudara/ i</div>
              <div class="inv-name" id="preview-guest-name">Nama Tamu</div>
            </div>
          </div>
          <div class="preview-block">
            <span class="preview-kicker">Pratinjau Pesan WhatsApp Web</span>
            <pre class="wa-preview-box" id="preview-wa-text"></pre>
          </div>
        </aside>
      </form>
    </div>
  </div>

  <!-- Modal: Import Excel -->
  <div id="import-modal" class="modal-scrim hidden" role="dialog" aria-modal="true" aria-labelledby="import-modal-title">
    <div class="glass modal-shell">
      <div class="modal-header">
        <div>
          <h3 id="import-modal-title" class="modal-title">Import Daftar Tamu (.xlsx / .csv)</h3>
          <p class="modal-sub">Impor langsung dari <code>UNDANGAN RABI.xlsx</code> atau unggah file terbaru.</p>
        </div>
        <button type="button" class="btn-icon-close" data-close-modal="import-modal" aria-label="Tutup modal">&times;</button>
      </div>

      <div class="glass-plate modal-stack">
        <div class="field-group">
          <label for="import-mode" class="field-label">Mode Impor</label>
          <select id="import-mode" class="field-select">
            <option value="update">Update Data &amp; Tambah Tamu Baru (Pertahankan data yang ada)</option>
            <option value="skip">Hanya Tambah Tamu Baru (Lewati yang sudah ada)</option>
            <option value="replace">Reset Database &amp; Impor Ulang Semua Baris</option>
          </select>
        </div>

        <div class="import-project-box">
          <div>
            <strong>File Proyek Bawaan</strong>
            <p class="muted-small"><code>UNDANGAN RABI.xlsx</code> di folder proyek ini (deteksi gender &amp; panggilan otomatis).</p>
          </div>
          <button id="btn-import-project-xlsx" type="button" class="btn btn-primary">Import UNDANGAN RABI.xlsx</button>
        </div>

        <form id="import-upload-form" class="import-upload-zone" novalidate>
          <label for="import-file-input" class="field-label">Atau Unggah File Excel / CSV Sendiri (Maks 5 MB)</label>
          <input id="import-file-input" type="file" accept=".xlsx,.csv" class="field-input">
          <button id="btn-import-upload" type="submit" class="btn btn-plate">Unggah &amp; Import File</button>
        </form>

        <div id="import-feedback" class="form-alert hidden" role="status"></div>
      </div>
    </div>
  </div>

  <!-- Modal: Settings -->
  <div id="settings-modal" class="modal-scrim hidden" role="dialog" aria-modal="true" aria-labelledby="settings-modal-title">
    <div class="glass modal-shell modal-wide">
      <div class="modal-header">
        <div>
          <h3 id="settings-modal-title" class="modal-title">Pengaturan Link Undangan &amp; Template WhatsApp</h3>
          <p class="modal-sub">Atur URL undangan publik, tata letak nama setelah panggilan, dan teks pesan WhatsApp.</p>
        </div>
        <button type="button" class="btn-icon-close" data-close-modal="settings-modal" aria-label="Tutup modal">&times;</button>
      </div>

      <form id="settings-form" class="glass-plate modal-stack" novalidate>
        <div class="field-row-2">
          <div class="field-group">
            <label for="set-base-url" class="field-label">Base URL Undangan (Kosongkan untuk auto-detect host saat ini)</label>
            <input id="set-base-url" type="url" class="field-input" placeholder="https://domainanda.com/">
          </div>
          <div class="field-group">
            <label for="set-wa-mode" class="field-label">Target Link WhatsApp</label>
            <select id="set-wa-mode" class="field-select">
              <option value="web">WhatsApp Web (web.whatsapp.com/send)</option>
              <option value="wa_me">WhatsApp Link Universal (wa.me)</option>
            </select>
          </div>
        </div>

        <div class="field-row-2">
          <div class="field-group">
            <label for="set-display-mode" class="field-label">Posisi Nama Setelah Panggilan (Global)</label>
            <select id="set-display-mode" class="field-select">
              <option value="stacked">Terpisah di bawah panggilan (Kepada Yth. / Bapak / Nama)</option>
              <option value="inline">Sebaris langsung setelah panggilan (Kepada Yth. / Bapak Nama)</option>
            </select>
          </div>
          <div class="field-group">
            <label for="set-male-sal" class="field-label">Default Panggilan Laki-laki</label>
            <input id="set-male-sal" type="text" class="field-input" maxlength="80" required>
          </div>
        </div>

        <div class="field-row-3">
          <div class="field-group">
            <label for="set-female-sal" class="field-label">Default Panggilan Perempuan</label>
            <input id="set-female-sal" type="text" class="field-input" maxlength="80" required>
          </div>
          <div class="field-group">
            <label for="set-couple-sal" class="field-label">Default Panggilan Pasangan</label>
            <input id="set-couple-sal" type="text" class="field-input" maxlength="80" required>
          </div>
          <div class="field-group">
            <label for="set-neutral-sal" class="field-label">Default Panggilan Netral</label>
            <input id="set-neutral-sal" type="text" class="field-input" maxlength="80" required>
          </div>
        </div>

        <div class="field-group">
          <label for="set-wa-template" class="field-label">Template Pesan WhatsApp (Placeholder: <code>{sapaan}</code>, <code>{nama}</code>, <code>{nama_tambahan}</code>, <code>{nama_lengkap}</code>, <code>{link}</code>)</label>
          <textarea id="set-wa-template" class="field-textarea" rows="8" maxlength="2000" required></textarea>
        </div>

        <div id="settings-feedback" class="form-alert hidden" role="status"></div>

        <div class="modal-footer-actions">
          <button type="button" class="btn btn-plate" data-close-modal="settings-modal">Tutup</button>
          <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Custom Confirmation Modal (replaces native confirm/alert) -->
  <div id="confirm-modal" class="modal-scrim hidden" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
    <div class="glass modal-shell modal-compact">
      <div class="modal-header">
        <h3 id="confirm-title" class="modal-title">Konfirmasi Tindakan</h3>
        <button type="button" class="btn-icon-close" data-close-modal="confirm-modal" aria-label="Tutup modal">&times;</button>
      </div>
      <div class="glass-plate modal-stack">
        <p id="confirm-message" class="confirm-text">Apakah Anda yakin?</p>
        <div class="modal-footer-actions">
          <button id="confirm-cancel" type="button" class="btn btn-plate">Batal</button>
          <button id="confirm-accept" type="button" class="btn btn-danger">Ya, Lanjutkan</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Toast Stack -->
  <div id="toast-region" class="toast-region" aria-live="polite" aria-atomic="true"></div>

  <script src="assets/js/dashboard.js" defer></script>
</body>
</html>
