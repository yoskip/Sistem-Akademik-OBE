<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/excel.php';
$pdo = db();
$can = can_manage_cpmk();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$can) { deny_access(); }
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $mkId = (int)($_POST['mk_id'] ?? 0);
        $cpmkId = (int)($_POST['cpmk_id'] ?? 0);
        $skor = $_POST['skor_maks'] !== '' ? (float)$_POST['skor_maks'] : null;
        $total = $_POST['total'] !== '' ? (float)$_POST['total'] : null;

        if ($id < 0 || ($id > 0 && !validate_id($id))) { http_response_code(422); flash('danger', 'ID rumusan tidak valid.'); redirect('rumusan_cpl.php'); }
        if (!validate_id($mkId)) { http_response_code(422); flash('danger', 'Mata kuliah wajib dipilih dengan ID valid.'); redirect('rumusan_cpl.php'); }
        if ($cpmkId > 0 && !validate_id($cpmkId)) { http_response_code(422); flash('danger', 'CPMK tidak valid.'); redirect('rumusan_cpl.php'); }
        if ($skor !== null && ($skor < 0 || $skor > 1000)) { http_response_code(422); flash('danger', 'Skor maksimal harus antara 0 dan 1000.'); redirect('rumusan_cpl.php'); }
        if ($total !== null && ($total < 0 || $total > 1000)) { http_response_code(422); flash('danger', 'Total/bobot harus antara 0 dan 1000.'); redirect('rumusan_cpl.php'); }

        $m = $pdo->prepare('SELECT kode_mk FROM mata_kuliah WHERE id=?'); $m->execute([$mkId]); $mkRaw = (string)$m->fetchColumn();
        $kc = null; $cplId = null; $kcp = null;
        if ($cpmkId) { $c = $pdo->prepare('SELECT kode_cpmk, cpl_id FROM cpmk WHERE id=?'); $c->execute([$cpmkId]); $cr = $c->fetch(); $kc = $cr['kode_cpmk'] ?? null; $cplId = $cr['cpl_id'] ?? null; if ($cplId) { $q = $pdo->prepare('SELECT kode_cpl FROM cpl WHERE id=?'); $q->execute([$cplId]); $kcp = $q->fetchColumn(); } }
        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE rumusan_akhir_cpl SET mk_id=?, kode_mk_raw=?, cpmk_id=?, kode_cpmk_raw=?, cpl_id=?, kode_cpl_raw=?, skor_maks=?, total=? WHERE id=?')
                    ->execute([$mkId, $mkRaw, $cpmkId ?: null, $kc, $cplId, $kcp, $skor, $total, $id]);
                log_activity('update', 'rumusan_cpl', "Rumusan akhir CPL $mkRaw diperbarui");
                flash('success', 'Rumusan akhir CPL diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO rumusan_akhir_cpl (mk_id, kode_mk_raw, cpmk_id, kode_cpmk_raw, cpl_id, kode_cpl_raw, skor_maks, total) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$mkId, $mkRaw, $cpmkId ?: null, $kc, $cplId, $kcp, $skor, $total]);
                log_activity('create', 'rumusan_cpl', "Rumusan akhir CPL $mkRaw ditambahkan");
                flash('success', 'Rumusan akhir CPL ditambahkan.');
            }
        } catch (PDOException $e) { obe_log_database_failure($e); flash('danger', 'Gagal menyimpan rumusan akhir CPL.'); }
        $redir = 'rumusan_cpl.php' . ($cplId ? '?cpl_id=' . (int)$cplId : '');
        redirect($redir);
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $cplId = (int)($_POST['cpl_id'] ?? 0);
        if (!validate_id($id)) { http_response_code(422); flash('danger', 'ID rumusan tidak valid.'); redirect('rumusan_cpl.php'); }
        $pdo->prepare('DELETE FROM rumusan_akhir_cpl WHERE id=?')->execute([$id]);
        log_activity('delete', 'rumusan_cpl', 'Rumusan akhir CPL dihapus');
        flash('success', 'Data dihapus.');
        redirect('rumusan_cpl.php' . ($cplId ? '?cpl_id=' . $cplId : ''));
    }
    redirect('rumusan_cpl.php');
}

$cplId = (int)($_GET['cpl_id'] ?? 0);
$cpls = $pdo->query('SELECT id, kode_cpl, deskripsi FROM cpl ORDER BY kode_cpl')->fetchAll();
$selectedCpl = null;
foreach ($cpls as $c) { if ((int)$c['id'] === $cplId) { $selectedCpl = $c; break; } }
if ($cplId && !$selectedCpl) { $cplId = 0; }

$mks = $pdo->query('SELECT id, kode_mk, nama_mk, semester FROM mata_kuliah ORDER BY CAST(semester AS UNSIGNED), kode_mk')->fetchAll();
$cpmks = $pdo->query('SELECT k.id, k.kode_cpmk, c.kode_cpl, k.cpl_id FROM cpmk k JOIN cpl c ON c.id=k.cpl_id ORDER BY k.kode_cpmk')->fetchAll();

$edit = null;
if (isset($_GET['edit']) && $_GET['edit'] !== '') {
    $eid = (int)$_GET['edit'];
    if ($eid > 0) { $s = $pdo->prepare('SELECT * FROM rumusan_akhir_cpl WHERE id=?'); $s->execute([$eid]); $edit = $s->fetch() ?: null; }
    else { $edit = ['id'=>0,'mk_id'=>0,'cpmk_id'=>0,'skor_maks'=>'','total'=>'']; }
}

// Export
if (isset($_GET['export'])) {
    $exportAll = ($_GET['export'] === 'all' || !$cplId);
    $params = []; $where = '';
    if (!$exportAll) { $where = 'WHERE r.cpl_id = ?'; $params[] = $cplId; }
    $st = $pdo->prepare("SELECT r.kode_cpl_raw, c.deskripsi AS rumusan_cpl, r.kode_mk_raw, m.nama_mk, r.kode_cpmk_raw, r.skor_maks, r.total
        FROM rumusan_akhir_cpl r
        LEFT JOIN cpl c ON c.id = r.cpl_id
        LEFT JOIN mata_kuliah m ON m.id = r.mk_id
        $where
        ORDER BY r.kode_cpl_raw, r.kode_mk_raw, r.kode_cpmk_raw");
    $st->execute($params);
    $data = [];
    foreach ($st as $row) {
        $data[] = [$row['kode_cpl_raw'] ?? '-', $row['rumusan_cpl'] ?? '-', $row['kode_mk_raw'] ?? '-', $row['nama_mk'] ?? '-', $row['kode_cpmk_raw'] ?? '-', $row['skor_maks'] ?? '', $row['total'] ?? ''];
    }
    $title = 'RUMUSAN AKHIR CPL';
    $meta = [];
    if (!$exportAll && $selectedCpl) $meta[] = 'Filter CPL: ' . $selectedCpl['kode_cpl'] . ' - ' . $selectedCpl['deskripsi'];
    else $meta[] = 'Filter: Semua CPL';
    $meta[] = 'Jumlah data: ' . count($data);
    $fname = 'rumusan_akhir_cpl' . ((!$exportAll && $selectedCpl) ? '_' . preg_replace('/[^A-Za-z0-9_-]/','', $selectedCpl['kode_cpl']) : '_semua') . '.xlsx';
    xlsx_download($fname, ['Kode CPL','Rumusan CPL','Kode MK','Nama MK','Kode CPMK','Skor Maks','Bobot Kontribusi (Total)'], $data, $title, $meta, [6,7]);
}

$rows = [];
$summary = ['mk' => 0, 'total' => 0.0, 'n' => 0];
if ($selectedCpl) {
    $st = $pdo->prepare("SELECT r.*, m.nama_mk, c.deskripsi AS rumusan_cpl
        FROM rumusan_akhir_cpl r
        LEFT JOIN mata_kuliah m ON m.id=r.mk_id
        LEFT JOIN cpl c ON c.id=r.cpl_id
        WHERE r.cpl_id = ?
        ORDER BY r.kode_mk_raw, r.kode_cpmk_raw, r.id");
    $st->execute([$cplId]);
    $rows = $st->fetchAll();
    $mkSet = [];
    foreach ($rows as $r) {
        $summary['n']++;
        if (!empty($r['mk_id'])) $mkSet[(int)$r['mk_id']] = true;
        elseif (!empty($r['kode_mk_raw'])) $mkSet['k:'.$r['kode_mk_raw']] = true;
        if ($r['total'] !== null && $r['total'] !== '' && is_numeric($r['total'])) $summary['total'] += (float)$r['total'];
    }
    $summary['mk'] = count($mkSet);
}

// CPL summary when none selected
$cplSummary = [];
if (!$selectedCpl) {
    $cplSummary = $pdo->query("SELECT c.id, c.kode_cpl, c.deskripsi,
            COUNT(r.id) AS jml_baris,
            COUNT(DISTINCT COALESCE(r.mk_id, r.kode_mk_raw)) AS jml_mk,
            COALESCE(SUM(CASE WHEN r.total REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN r.total+0 ELSE 0 END),0) AS total_bobot
        FROM cpl c
        LEFT JOIN rumusan_akhir_cpl r ON r.cpl_id = c.id
        GROUP BY c.id, c.kode_cpl, c.deskripsi
        ORDER BY c.kode_cpl")->fetchAll();
}

$page_title = 'Rumusan Akhir CPL';
$page_subtitle = 'Rekap kontribusi mata kuliah dan CPMK terhadap CPL';
$editJs = ($edit !== null) ? 'new bootstrap.Modal(document.getElementById("modalRc")).show();' : '';
$page_scripts = $editJs ? '<script>'.$editJs.'</script>' : '';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h2><i class="bi bi-file-earmark-check me-1 text-primary"></i> Rumusan Akhir CPL</h2>
    <div class="text-muted small">Pilih CPL untuk melihat mata kuliah dan CPMK yang berkontribusi.</div>
  </div>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <a href="?<?= http_build_query(array_filter(['cpl_id'=>$cplId?:null,'export'=>$cplId?'1':'all'])) ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Download Excel</a>
    <?php if ($can): ?>
      <a href="?<?= http_build_query(array_filter(['cpl_id'=>$cplId?:null,'edit'=>'0'])) ?>" class="btn btn-sm btn-blue"><i class="bi bi-plus-lg"></i> Tambah</a>
    <?php endif; ?>
  </div>
</div>

<div class="card mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-7 col-lg-6">
        <label class="form-label mb-1 fw-semibold">Pilih CPL</label>
        <select name="cpl_id" class="form-select" data-autosubmit>
          <option value="0">-- Pilih Kode CPL --</option>
          <?php foreach ($cpls as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $cplId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['kode_cpl']) ?> - <?= e(mb_strimwidth($c['deskripsi'], 0, 90, '...')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <noscript><button class="btn btn-primary">Tampilkan</button></noscript>
      </div>
    </form>
  </div>
</div>

<?php if ($selectedCpl): ?>
  <div class="card mb-3 border-primary border-opacity-25">
    <div class="card-body py-3">
      <div class="d-flex flex-wrap justify-content-between gap-2">
        <div>
          <div class="text-muted small">CPL Terpilih</div>
          <div class="fw-bold fs-5 text-primary"><?= e($selectedCpl['kode_cpl']) ?></div>
          <div class="mt-1"><?= e($selectedCpl['deskripsi']) ?></div>
        </div>
        <div class="d-flex gap-3 align-items-start">
          <div class="text-center px-3 py-2 bg-light rounded border">
            <div class="fs-4 fw-bold text-primary"><?= (int)$summary['mk'] ?></div>
            <div class="small text-muted">Mata Kuliah</div>
          </div>
          <div class="text-center px-3 py-2 bg-light rounded border">
            <div class="fs-4 fw-bold text-primary"><?= rtrim(rtrim(number_format($summary['total'], 2, '.', ''), '0'), '.') ?: '0' ?></div>
            <div class="small text-muted">Total Kontribusi</div>
          </div>
          <div class="text-center px-3 py-2 bg-light rounded border">
            <div class="fs-4 fw-bold text-primary"><?= (int)$summary['n'] ?></div>
            <div class="small text-muted">Baris Data</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <span class="fw-semibold"><i class="bi bi-table me-1"></i> Kontribusi MK & CPMK pada <?= e($selectedCpl['kode_cpl']) ?></span>
      <span class="text-muted small">Menampilkan <?= count($rows) ?> data</span>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0 align-middle">
          <thead class="table-light">
            <tr>
              <th style="width:90px">Kode CPL</th>
              <th>Rumusan CPL</th>
              <th style="width:110px">Kode MK</th>
              <th>Nama Mata Kuliah</th>
              <th style="width:110px">Kode CPMK</th>
              <th class="text-center" style="width:100px">Skor Maks</th>
              <th class="text-center" style="width:120px">Bobot Kontribusi</th>
              <th style="width:100px" class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="8"><div class="empty-state py-4"><i class="bi bi-inbox"></i> Belum ada data kontribusi untuk CPL ini.</div></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><span class="badge bg-primary"><?= e($r['kode_cpl_raw'] ?? $selectedCpl['kode_cpl']) ?></span></td>
                <td class="small text-muted"><?= e(mb_strimwidth((string)($r['rumusan_cpl'] ?? $selectedCpl['deskripsi']), 0, 90, '...')) ?></td>
                <td class="fw-semibold"><?= e($r['kode_mk_raw'] ?? '-') ?></td>
                <td><?= e($r['nama_mk'] ?? '-') ?></td>
                <td><span class="badge bg-light text-dark border"><?= e($r['kode_cpmk_raw'] ?? '-') ?></span></td>
                <td class="text-center"><?= e($r['skor_maks'] ?? '-') ?></td>
                <td class="text-center"><?= e($r['total'] ?? '-') ?></td>
                <td class="text-center">
                  <?php if ($can): ?>
                    <a class="btn btn-sm btn-outline-primary" href="?<?= http_build_query(['cpl_id'=>$cplId,'edit'=>(int)$r['id']]) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                    <form method="post" class="d-inline" onsubmit="return confirm('Hapus data ini?')">
                      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="cpl_id" value="<?= $cplId ?>">
                      <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="card">
    <div class="card-header bg-white">
      <span class="fw-semibold"><i class="bi bi-list-ul me-1"></i> Ringkasan per CPL</span>
      <span class="text-muted small ms-2">Pilih kode CPL pada dropdown untuk melihat rincian MK dan CPMK.</span>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0 align-middle">
          <thead class="table-light"><tr><th style="width:100px">Kode CPL</th><th>Rumusan CPL</th><th class="text-center" style="width:120px">Jumlah MK</th><th class="text-center" style="width:140px">Total Kontribusi</th><th class="text-center" style="width:100px">Baris</th><th style="width:90px" class="text-center">Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($cplSummary as $cs): ?>
              <tr>
                <td><span class="badge bg-primary"><?= e($cs['kode_cpl']) ?></span></td>
                <td class="small"><?= e(mb_strimwidth((string)$cs['deskripsi'], 0, 120, '...')) ?></td>
                <td class="text-center"><?= (int)$cs['jml_mk'] ?></td>
                <td class="text-center"><?= rtrim(rtrim(number_format((float)$cs['total_bobot'],2,'.',''),'0'),'.') ?: '0' ?></td>
                <td class="text-center"><?= (int)$cs['jml_baris'] ?></td>
                <td class="text-center"><a class="btn btn-sm btn-outline-primary" href="?cpl_id=<?= (int)$cs['id'] ?>">Lihat</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($can): ?>
<div class="modal fade" id="modalRc" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="modal-header"><h5 class="modal-title"><?= !empty($edit['id']) ? 'Edit' : 'Tambah' ?> Rumusan Akhir CPL</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Mata Kuliah <span class="text-danger">*</span></label>
          <select name="mk_id" class="form-select" required>
            <option value="">-- Pilih Mata Kuliah --</option>
            <?php foreach ($mks as $m): ?>
              <option value="<?= (int)$m['id'] ?>" <?= (int)($edit['mk_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['kode_mk']) ?> - <?= e($m['nama_mk']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">CPMK (terkait CPL) <span class="text-danger">*</span></label>
          <select name="cpmk_id" class="form-select" required>
            <option value="">-- Pilih CPMK --</option>
            <?php foreach ($cpmks as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= (int)($edit['cpmk_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['kode_cpmk']) ?> (<?= e($c['kode_cpl']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">CPL akan mengikuti CPMK yang dipilih.</div>
        </div>
        <div class="row g-3">
          <div class="col-6"><label class="form-label">Skor Maks</label><input type="number" step="0.01" min="0" max="1000" name="skor_maks" class="form-control" value="<?= e($edit['skor_maks'] ?? '') ?>"></div>
          <div class="col-6"><label class="form-label">Bobot Kontribusi (Total)</label><input type="number" step="0.01" min="0" max="1000" name="total" class="form-control" value="<?= e($edit['total'] ?? '') ?>"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button class="btn btn-navy"><i class="bi bi-save"></i> Simpan</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
