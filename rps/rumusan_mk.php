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

        if ($id < 0 || ($id > 0 && !validate_id($id))) { http_response_code(422); flash('danger', 'ID rumusan tidak valid.'); redirect('rumusan_mk.php'); }
        if (!validate_id($mkId)) { http_response_code(422); flash('danger', 'Mata kuliah wajib dipilih dengan ID valid.'); redirect('rumusan_mk.php'); }
        if ($cpmkId > 0 && !validate_id($cpmkId)) { http_response_code(422); flash('danger', 'CPMK tidak valid.'); redirect('rumusan_mk.php'); }
        if ($skor !== null && ($skor < 0 || $skor > 1000)) { http_response_code(422); flash('danger', 'Skor maksimal harus antara 0 dan 1000.'); redirect('rumusan_mk.php'); }
        if ($total !== null && ($total < 0 || $total > 1000)) { http_response_code(422); flash('danger', 'Total/bobot harus antara 0 dan 1000.'); redirect('rumusan_mk.php'); }

        $m = $pdo->prepare('SELECT kode_mk FROM mata_kuliah WHERE id=?'); $m->execute([$mkId]); $mkRaw = (string)$m->fetchColumn();
        $kc = null; $cplId = null; $kcp = null;
        if ($cpmkId) { $c = $pdo->prepare('SELECT kode_cpmk, cpl_id FROM cpmk WHERE id=?'); $c->execute([$cpmkId]); $cr = $c->fetch(); $kc = $cr['kode_cpmk'] ?? null; $cplId = $cr['cpl_id'] ?? null; if ($cplId) { $q = $pdo->prepare('SELECT kode_cpl FROM cpl WHERE id=?'); $q->execute([$cplId]); $kcp = $q->fetchColumn(); } }
        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE rumusan_akhir_mk SET mk_id=?, kode_mk_raw=?, cpmk_id=?, kode_cpmk_raw=?, cpl_id=?, kode_cpl_raw=?, skor_maks=?, total=? WHERE id=?')
                    ->execute([$mkId, $mkRaw, $cpmkId ?: null, $kc, $cplId, $kcp, $skor, $total, $id]);
                log_activity('update', 'rumusan_mk', "Rumusan akhir MK $mkRaw diperbarui");
                flash('success', 'Rumusan akhir MK diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO rumusan_akhir_mk (mk_id, kode_mk_raw, cpmk_id, kode_cpmk_raw, cpl_id, kode_cpl_raw, skor_maks, total) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$mkId, $mkRaw, $cpmkId ?: null, $kc, $cplId, $kcp, $skor, $total]);
                log_activity('create', 'rumusan_mk', "Rumusan akhir MK $mkRaw ditambahkan");
                flash('success', 'Rumusan akhir MK ditambahkan.');
            }
        } catch (PDOException $e) { obe_log_database_failure($e); flash('danger', 'Gagal menyimpan rumusan akhir MK.'); }
        redirect('rumusan_mk.php' . ($mkId ? '?mk_id=' . (int)$mkId : ''));
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $mkId = (int)($_POST['mk_id'] ?? 0);
        if (!validate_id($id)) { http_response_code(422); flash('danger', 'ID rumusan tidak valid.'); redirect('rumusan_mk.php'); }
        $pdo->prepare('DELETE FROM rumusan_akhir_mk WHERE id=?')->execute([$id]);
        log_activity('delete', 'rumusan_mk', 'Rumusan akhir MK dihapus');
        flash('success', 'Data dihapus.');
        redirect('rumusan_mk.php' . ($mkId ? '?mk_id=' . $mkId : ''));
    }
    redirect('rumusan_mk.php');
}

$mkId = (int)($_GET['mk_id'] ?? 0);
$mks = $pdo->query('SELECT id, kode_mk, nama_mk, semester, sks FROM mata_kuliah ORDER BY CAST(semester AS UNSIGNED), kode_mk')->fetchAll();
$selectedMk = null;
foreach ($mks as $m) { if ((int)$m['id'] === $mkId) { $selectedMk = $m; break; } }
if ($mkId && !$selectedMk) { $mkId = 0; }

$cpmks = $pdo->query("SELECT k.id, k.kode_cpmk, k.deskripsi AS desk_cpmk, c.id AS cpl_id, c.kode_cpl, c.deskripsi AS desk_cpl
    FROM cpmk k JOIN cpl c ON c.id=k.cpl_id ORDER BY k.kode_cpmk")->fetchAll();
$cpmkById = [];
foreach ($cpmks as $c) { $cpmkById[(int)$c['id']] = $c; }

$edit = null;
if (isset($_GET['edit']) && $_GET['edit'] !== '') {
    $eid = (int)$_GET['edit'];
    if ($eid > 0) { $s = $pdo->prepare('SELECT * FROM rumusan_akhir_mk WHERE id=?'); $s->execute([$eid]); $edit = $s->fetch() ?: null; }
    else { $edit = ['id'=>0,'mk_id'=>$mkId,'cpmk_id'=>0,'skor_maks'=>'','total'=>'']; }
}

if (isset($_GET['export'])) {
    $exportAll = ($_GET['export'] === 'all' || !$mkId);
    $params = []; $where = '';
    if (!$exportAll) { $where = 'WHERE r.mk_id = ?'; $params[] = $mkId; }
    $st = $pdo->prepare("SELECT r.kode_mk_raw, m.nama_mk, r.kode_cpmk_raw, r.kode_cpl_raw, c.deskripsi AS rumusan_cpl, r.skor_maks, r.total
        FROM rumusan_akhir_mk r
        LEFT JOIN mata_kuliah m ON m.id = r.mk_id
        LEFT JOIN cpl c ON c.id = r.cpl_id
        $where
        ORDER BY r.kode_mk_raw, r.kode_cpmk_raw, r.kode_cpl_raw");
    $st->execute($params);
    $data = [];
    foreach ($st as $row) {
        $data[] = [$row['kode_mk_raw'] ?? '-', $row['nama_mk'] ?? '-', $row['kode_cpmk_raw'] ?? '-', $row['kode_cpl_raw'] ?? '-', $row['rumusan_cpl'] ?? '-', $row['skor_maks'] ?? '', $row['total'] ?? ''];
    }
    $title = 'RUMUSAN AKHIR MATA KULIAH (MK)';
    $meta = [];
    if (!$exportAll && $selectedMk) $meta[] = 'Filter MK: ' . $selectedMk['kode_mk'] . ' - ' . $selectedMk['nama_mk'];
    else $meta[] = 'Filter: Semua Mata Kuliah';
    $meta[] = 'Jumlah data: ' . count($data);
    $fname = 'rumusan_akhir_mk' . ((!$exportAll && $selectedMk) ? '_' . preg_replace('/[^A-Za-z0-9_-]/','', $selectedMk['kode_mk']) : '_semua') . '.xlsx';
    xlsx_download($fname, ['Kode MK','Nama MK','Kode CPMK','Kode CPL','Rumusan CPL','Skor Maks','Bobot Kontribusi (Total)'], $data, $title, $meta, [6,7]);
}

$rows = [];
$summary = ['cpmk' => 0, 'cpl' => 0, 'total' => 0.0, 'n' => 0];
if ($selectedMk) {
    $st = $pdo->prepare("SELECT r.*, m.nama_mk, c.deskripsi AS rumusan_cpl
        FROM rumusan_akhir_mk r
        LEFT JOIN mata_kuliah m ON m.id=r.mk_id
        LEFT JOIN cpl c ON c.id=r.cpl_id
        WHERE r.mk_id = ?
        ORDER BY r.kode_cpmk_raw, r.kode_cpl_raw, r.id");
    $st->execute([$mkId]);
    $rows = $st->fetchAll();
    $cpmkSet = []; $cplSet = [];
    foreach ($rows as $r) {
        $summary['n']++;
        if (!empty($r['cpmk_id'])) $cpmkSet[(int)$r['cpmk_id']] = true; elseif (!empty($r['kode_cpmk_raw'])) $cpmkSet['k:'.$r['kode_cpmk_raw']] = true;
        if (!empty($r['cpl_id'])) $cplSet[(int)$r['cpl_id']] = true; elseif (!empty($r['kode_cpl_raw'])) $cplSet['k:'.$r['kode_cpl_raw']] = true;
        if ($r['total'] !== null && $r['total'] !== '' && is_numeric($r['total'])) $summary['total'] += (float)$r['total'];
    }
    $summary['cpmk'] = count($cpmkSet); $summary['cpl'] = count($cplSet);
}

$mkSummary = [];
if (!$selectedMk) {
    $mkSummary = $pdo->query("SELECT m.id, m.kode_mk, m.nama_mk, m.semester,
            COUNT(r.id) AS jml_baris,
            COUNT(DISTINCT COALESCE(r.cpmk_id, r.kode_cpmk_raw)) AS jml_cpmk,
            COUNT(DISTINCT COALESCE(r.cpl_id, r.kode_cpl_raw)) AS jml_cpl,
            COALESCE(SUM(CASE WHEN r.total REGEXP '^-?[0-9]+(\\.[0-9]+)?$' THEN r.total+0 ELSE 0 END),0) AS total_bobot
        FROM mata_kuliah m
        LEFT JOIN rumusan_akhir_mk r ON r.mk_id = m.id
        GROUP BY m.id, m.kode_mk, m.nama_mk, m.semester
        ORDER BY CAST(m.semester AS UNSIGNED), m.kode_mk")->fetchAll();
}

$page_title = 'Rumusan Akhir MK';
$page_subtitle = 'Rekap hubungan CPMK dan CPL pada setiap mata kuliah';
$editJs = ($edit !== null) ? 'new bootstrap.Modal(document.getElementById("modalRm")).show();' : '';
$page_scripts = $editJs ? '<script>'.$editJs.'</script>' : '';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h2><i class="bi bi-file-earmark-text me-1 text-primary"></i> Rumusan Akhir MK</h2>
    <div class="text-muted small">Pilih mata kuliah untuk melihat CPMK dan CPL yang didukung.</div>
  </div>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <a href="?<?= http_build_query(array_filter(['mk_id'=>$mkId?:null,'export'=>$mkId?'1':'all'])) ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Download Excel</a>
    <?php if ($can): ?>
      <a href="?<?= http_build_query(array_filter(['mk_id'=>$mkId?:null,'edit'=>'0'])) ?>" class="btn btn-sm btn-blue"><i class="bi bi-plus-lg"></i> Tambah</a>
    <?php endif; ?>
  </div>
</div>

<div class="card mb-3">
  <div class="card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-8 col-lg-7">
        <label class="form-label mb-1 fw-semibold">Pilih Mata Kuliah</label>
        <select name="mk_id" class="form-select" data-autosubmit>
          <option value="0">-- Pilih Kode/Nama MK --</option>
          <?php foreach ($mks as $m): ?>
            <option value="<?= (int)$m['id'] ?>" <?= $mkId === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['kode_mk']) ?> - <?= e($m['nama_mk']) ?> (Smt <?= e($m['semester']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto"><noscript><button class="btn btn-primary">Tampilkan</button></noscript></div>
    </form>
  </div>
</div>

<?php if ($selectedMk): ?>
  <div class="card mb-3 border-primary border-opacity-25">
    <div class="card-body py-3">
      <div class="d-flex flex-wrap justify-content-between gap-2">
        <div>
          <div class="text-muted small">Mata Kuliah Terpilih</div>
          <div class="fw-bold fs-5 text-primary"><?= e($selectedMk['kode_mk']) ?> <span class="text-dark fw-semibold">- <?= e($selectedMk['nama_mk']) ?></span></div>
          <div class="small text-muted mt-1">Semester <?= e($selectedMk['semester']) ?><?= ($selectedMk['sks'] !== null && $selectedMk['sks'] !== '') ? ' &middot; SKS ' . e($selectedMk['sks']) : '' ?></div>
        </div>
        <div class="d-flex gap-3 align-items-start">
          <div class="text-center px-3 py-2 bg-light rounded border"><div class="fs-4 fw-bold text-primary"><?= (int)$summary['cpmk'] ?></div><div class="small text-muted">CPMK</div></div>
          <div class="text-center px-3 py-2 bg-light rounded border"><div class="fs-4 fw-bold text-primary"><?= (int)$summary['cpl'] ?></div><div class="small text-muted">CPL Didukung</div></div>
          <div class="text-center px-3 py-2 bg-light rounded border"><div class="fs-4 fw-bold text-primary"><?= rtrim(rtrim(number_format($summary['total'], 2, '.', ''), '0'), '.') ?: '0' ?></div><div class="small text-muted">Total Kontribusi</div></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <span class="fw-semibold"><i class="bi bi-table me-1"></i> CPMK & CPL pada <?= e($selectedMk['kode_mk']) ?></span>
      <span class="text-muted small">Menampilkan <?= count($rows) ?> data</span>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0 align-middle">
          <thead class="table-light">
            <tr>
              <th style="width:110px">Kode MK</th>
              <th>Nama MK</th>
              <th style="width:110px">Kode CPMK</th>
              <th style="width:90px">Kode CPL</th>
              <th>Rumusan CPL</th>
              <th class="text-center" style="width:100px">Skor Maks</th>
              <th class="text-center" style="width:120px">Bobot Kontribusi</th>
              <th style="width:100px" class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="8"><div class="empty-state py-4"><i class="bi bi-inbox"></i> Belum ada data rumusan untuk mata kuliah ini.</div></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td class="fw-semibold"><?= e($r['kode_mk_raw'] ?? $selectedMk['kode_mk']) ?></td>
                <td class="small"><?= e($r['nama_mk'] ?? $selectedMk['nama_mk']) ?></td>
                <td><span class="badge bg-primary"><?= e($r['kode_cpmk_raw'] ?? '-') ?></span></td>
                <td><span class="badge bg-light text-dark border"><?= e($r['kode_cpl_raw'] ?? '-') ?></span></td>
                <td class="small text-muted"><?= e(mb_strimwidth((string)($r['rumusan_cpl'] ?? '-'), 0, 90, '...')) ?></td>
                <td class="text-center"><?= e($r['skor_maks'] ?? '-') ?></td>
                <td class="text-center"><?= e($r['total'] ?? '-') ?></td>
                <td class="text-center">
                  <?php if ($can): ?>
                    <a class="btn btn-sm btn-outline-primary" href="?<?= http_build_query(['mk_id'=>$mkId,'edit'=>(int)$r['id']]) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                    <form method="post" class="d-inline" onsubmit="return confirm('Hapus data ini?')">
                      <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="mk_id" value="<?= $mkId ?>">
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
      <span class="fw-semibold"><i class="bi bi-list-ul me-1"></i> Ringkasan per Mata Kuliah</span>
      <span class="text-muted small ms-2">Pilih MK pada dropdown untuk melihat rincian CPMK dan CPL.</span>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0 align-middle">
          <thead class="table-light"><tr><th style="width:110px">Kode MK</th><th>Nama Mata Kuliah</th><th class="text-center" style="width:70px">Smt</th><th class="text-center" style="width:90px">CPMK</th><th class="text-center" style="width:90px">CPL</th><th class="text-center" style="width:130px">Total Kontribusi</th><th style="width:90px" class="text-center">Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($mkSummary as $ms): ?>
              <tr>
                <td class="fw-semibold"><?= e($ms['kode_mk']) ?></td>
                <td class="small"><?= e($ms['nama_mk']) ?></td>
                <td class="text-center"><?= e($ms['semester']) ?></td>
                <td class="text-center"><?= (int)$ms['jml_cpmk'] ?></td>
                <td class="text-center"><?= (int)$ms['jml_cpl'] ?></td>
                <td class="text-center"><?= rtrim(rtrim(number_format((float)$ms['total_bobot'],2,'.',''),'0'),'.') ?: '0' ?></td>
                <td class="text-center"><a class="btn btn-sm btn-outline-primary" href="?mk_id=<?= (int)$ms['id'] ?>">Lihat</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($can): ?>
<div class="modal fade" id="modalRm" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="modal-header"><h5 class="modal-title"><?= !empty($edit['id']) ? 'Edit' : 'Tambah' ?> Rumusan Akhir MK</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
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
          <label class="form-label">CPMK (menentukan CPL) <span class="text-danger">*</span></label>
          <select name="cpmk_id" class="form-select" required>
            <option value="">-- Pilih CPMK --</option>
            <?php foreach ($cpmks as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= (int)($edit['cpmk_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['kode_cpmk']) ?> (<?= e($c['kode_cpl']) ?>) - <?= e(mb_strimwidth($c['desk_cpl'],0,50,'...')) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">CPL yang didukung akan mengikuti CPMK yang dipilih.</div>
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
