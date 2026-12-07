<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/excel.php';
$pdo = db();
$can = can_manage_cpmk();
$indicators = ['ada_13' => '13', 'ada_15' => '15', 'ada_16' => '16', 'ada_17' => '17', 'ada_18' => '18', 'ada_18a' => '18a', 'ada_19' => '19', 'ada_20' => '20'];
$indicatorLabels = [
    'ada_13' => '13 Pemenuhan CPL-CPMK-MK',
    'ada_15' => '15 Sub-CPMK',
    'ada_16' => '16 Teknik Penilaian',
    'ada_17' => '17 Tahap & Mekanisme',
    'ada_18' => '18 Bobot Penilaian',
    'ada_18a' => '18a Bobot Alternatif',
    'ada_19' => '19 Rumusan Akhir MK',
    'ada_20' => '20 Rumusan Akhir CPL',
];

// Save / delete (keep existing management capability)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$can) { deny_access(); }
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $mkId = (int)($_POST['mk_id'] ?? 0);
        $semester = trim((string)($_POST['semester'] ?? ''));
        $ada = [];
        foreach (array_keys($indicators) as $f) { $ada[$f] = !empty($_POST[$f]) ? 'v' : null; }
        if ($id < 0 || ($id > 0 && !validate_id($id))) { http_response_code(422); flash('danger', 'ID data tidak valid.'); redirect('kelengkapan.php'); }
        if (!validate_id($mkId)) { http_response_code(422); flash('danger', 'Mata kuliah wajib dipilih.'); redirect('kelengkapan.php'); }
        $m = $pdo->prepare('SELECT kode_mk, nama_mk, semester FROM mata_kuliah WHERE id=?'); $m->execute([$mkId]); $mk = $m->fetch();
        if (!$mk) { flash('danger', 'Mata kuliah tidak ditemukan.'); redirect('kelengkapan.php'); }
        $jml = 0; foreach ($ada as $v) { if ($v) $jml++; }
        $status = status_kelengkapan($jml);
        $semesterVal = $semester !== '' ? $semester : ($mk['semester'] ?? null);
        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE inventaris_kelengkapan SET mk_id=?, kode_mk_raw=?, nama_mk=?, semester=?, ada_13=?,ada_15=?,ada_16=?,ada_17=?,ada_18=?,ada_18a=?,ada_19=?,ada_20=?, jml_ada=?, status=? WHERE id=?')
                    ->execute([$mkId,$mk['kode_mk'],$mk['nama_mk'],$semesterVal,$ada['ada_13'],$ada['ada_15'],$ada['ada_16'],$ada['ada_17'],$ada['ada_18'],$ada['ada_18a'],$ada['ada_19'],$ada['ada_20'],$jml,$status,$id]);
                log_activity('update', 'inventaris', 'Inventaris kelengkapan diperbarui: ' . $mk['kode_mk']);
                flash('success', 'Data kelengkapan diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO inventaris_kelengkapan (mk_id,kode_mk_raw,nama_mk,semester,ada_13,ada_15,ada_16,ada_17,ada_18,ada_18a,ada_19,ada_20,jml_ada,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$mkId,$mk['kode_mk'],$mk['nama_mk'],$semesterVal,$ada['ada_13'],$ada['ada_15'],$ada['ada_16'],$ada['ada_17'],$ada['ada_18'],$ada['ada_18a'],$ada['ada_19'],$ada['ada_20'],$jml,$status]);
                log_activity('create', 'inventaris', 'Inventaris kelengkapan ditambahkan: ' . $mk['kode_mk']);
                flash('success', 'Data kelengkapan ditambahkan.');
            }
        } catch (PDOException $e) { obe_log_database_failure($e); flash('danger', 'Gagal menyimpan data kelengkapan.'); }
        redirect('kelengkapan.php');
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if (!validate_id($id)) { http_response_code(422); flash('danger', 'ID data tidak valid.'); redirect('kelengkapan.php'); }
        $pdo->prepare('DELETE FROM inventaris_kelengkapan WHERE id=?')->execute([$id]);
        log_activity('delete', 'inventaris', 'Inventaris kelengkapan dihapus');
        flash('success', 'Data dihapus.');
        redirect('kelengkapan.php');
    }
    redirect('kelengkapan.php');
}

$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$semFilter = trim($_GET['semester'] ?? '');
$where = [];
$params = [];
if ($q !== '') { $where[] = '(i.kode_mk_raw LIKE ? OR i.nama_mk LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($statusFilter !== '') { $where[] = 'i.status = ?'; $params[] = $statusFilter; }
if ($semFilter !== '') { $where[] = 'i.semester = ?'; $params[] = $semFilter; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$semesters = $pdo->query("SELECT DISTINCT semester FROM inventaris_kelengkapan WHERE semester IS NOT NULL AND semester <> '' ORDER BY CAST(semester AS UNSIGNED), semester")->fetchAll(PDO::FETCH_COLUMN);
$mks = $pdo->query('SELECT id, kode_mk, nama_mk, semester, sks FROM mata_kuliah ORDER BY CAST(semester AS UNSIGNED), kode_mk')->fetchAll();

if (isset($_GET['export'])) {
    $stmt = $pdo->prepare("SELECT i.kode_mk_raw, i.nama_mk, m.sks, i.semester, i.ada_13, i.ada_15, i.ada_16, i.ada_17, i.ada_18, i.ada_18a, i.ada_19, i.ada_20, i.jml_ada, i.status
        FROM inventaris_kelengkapan i
        LEFT JOIN mata_kuliah m ON m.id = i.mk_id
        $whereSql ORDER BY CAST(i.semester AS UNSIGNED), i.kode_mk_raw");
    $stmt->execute($params);
    $data = [];
    foreach ($stmt as $r) {
        $row = [$r['kode_mk_raw'], $r['nama_mk'], $r['semester'], $r['sks'] ?? ''];
        foreach (array_keys($indicators) as $f) $row[] = $r[$f] ? 'Ada' : 'Belum';
        $row[] = (int)$r['jml_ada'];
        $row[] = $r['status'];
        $data[] = $row;
    }
    $meta = [];
    $meta[] = 'Filter semester: ' . ($semFilter !== '' ? $semFilter : 'Semua');
    $meta[] = 'Filter status: ' . ($statusFilter !== '' ? $statusFilter : 'Semua');
    $meta[] = 'Pencarian: ' . ($q !== '' ? $q : '-');
    $meta[] = 'Jumlah data: ' . count($data);
    $headers = array_merge(['Kode MK','Nama MK','Semester','SKS'], array_values($indicatorLabels), ['Jumlah Lengkap','Status Kelengkapan']);
    xlsx_download('inventaris_kelengkapan_mk.xlsx', $headers, $data, 'INVENTARIS KELENGKAPAN MATA KULIAH', $meta, [4,13]);
}

$s = $pdo->prepare("SELECT COUNT(*) FROM inventaris_kelengkapan i $whereSql"); $s->execute($params); $total = (int)$s->fetchColumn();
[$limit, $offset, , $page, $pages] = paginate($total, 15);
$stmt = $pdo->prepare("SELECT i.*, m.sks FROM inventaris_kelengkapan i LEFT JOIN mata_kuliah m ON m.id=i.mk_id $whereSql ORDER BY CAST(i.semester AS UNSIGNED), i.kode_mk_raw LIMIT $limit OFFSET $offset");
$stmt->execute($params); $rows = $stmt->fetchAll();

$summary = ['Lengkap' => 0, 'Sebagian' => 0, 'Belum' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) c FROM inventaris_kelengkapan GROUP BY status') as $r) $summary[$r['status']] = (int)$r['c'];
$sumTotal = array_sum($summary);
$persen = $sumTotal ? round($summary['Lengkap'] / $sumTotal * 100) : 0;

$edit = null;
if (isset($_GET['edit']) && $_GET['edit'] !== '') {
    $eid = (int)$_GET['edit'];
    if ($eid > 0) { $s = $pdo->prepare('SELECT * FROM inventaris_kelengkapan WHERE id=?'); $s->execute([$eid]); $edit = $s->fetch() ?: null; }
    else { $edit = ['id'=>0,'mk_id'=>0,'semester'=>'','ada_13'=>'','ada_15'=>'','ada_16'=>'','ada_17'=>'','ada_18'=>'','ada_18a'=>'','ada_19'=>'','ada_20'=>'']; }
}

$page_title = 'Inventaris Kelengkapan MK';
$page_subtitle = 'Monitoring kelengkapan dokumen kurikulum tiap mata kuliah';
$editJs = ($edit !== null) ? 'new bootstrap.Modal(document.getElementById("modalInv")).show();' : '';
$page_scripts = $editJs ? '<script>'.$editJs.'</script>' : '';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h2><i class="bi bi-clipboard-data me-1 text-primary"></i> Inventaris Kelengkapan MK</h2>
    <div class="text-muted small">Pantau status kelengkapan dokumen kurikulum per mata kuliah.</div>
  </div>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <a href="?<?= http_build_query(array_filter(['q'=>$q?:null,'status'=>$statusFilter?:null,'semester'=>$semFilter?:null,'export'=>'1'])) ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Download Excel</a>
    <?php if ($can): ?><a href="?edit=0" class="btn btn-sm btn-blue"><i class="bi bi-plus-lg"></i> Tambah</a><?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="stat-card"><div class="icon bg-soft-green"><i class="bi bi-check2-circle"></i></div><div class="value"><?= $summary['Lengkap'] ?></div><div class="label">Lengkap</div><div class="accent bg-success"></div></div></div>
  <div class="col-6 col-lg-3"><div class="stat-card"><div class="icon bg-soft-orange"><i class="bi bi-hourglass-split"></i></div><div class="value"><?= $summary['Sebagian'] ?></div><div class="label">Sebagian</div><div class="accent bg-warning"></div></div></div>
  <div class="col-6 col-lg-3"><div class="stat-card"><div class="icon bg-soft-blue"><i class="bi bi-x-circle"></i></div><div class="value"><?= $summary['Belum'] ?></div><div class="label">Belum</div><div class="accent bg-danger"></div></div></div>
  <div class="col-6 col-lg-3"><div class="stat-card"><div class="icon bg-soft-navy"><i class="bi bi-percent"></i></div><div class="value"><?= $persen ?>%</div><div class="label">Persentase Lengkap</div><div class="accent bg-primary"></div></div></div>
</div>

<div class="card mb-3">
  <div class="card-body py-3">
    <form class="row g-2 align-items-end" method="get">
      <div class="col-md-4">
        <label class="form-label mb-1 small fw-semibold">Cari Mata Kuliah</label>
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="Kode atau nama MK...">
      </div>
      <div class="col-md-3 col-6">
        <label class="form-label mb-1 small fw-semibold">Semester</label>
        <select name="semester" class="form-select form-select-sm" data-autosubmit>
          <option value="">Semua Semester</option>
          <?php foreach ($semesters as $smt): ?><option value="<?= e($smt) ?>" <?= $semFilter === (string)$smt ? 'selected' : '' ?>>Semester <?= e($smt) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3 col-6">
        <label class="form-label mb-1 small fw-semibold">Status Kelengkapan</label>
        <select name="status" class="form-select form-select-sm" data-autosubmit>
          <option value="">Semua Status</option>
          <?php foreach (['Lengkap','Sebagian','Belum'] as $st): ?><option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto d-flex gap-2">
        <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i> Filter</button>
        <a class="btn btn-sm btn-light border" href="kelengkapan.php">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="bi bi-table me-1"></i> Daftar Kelengkapan MK</span>
    <span class="text-muted small">Total <?= $total ?> mata kuliah</span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th style="width:110px">Kode MK</th>
            <th>Nama Mata Kuliah</th>
            <th class="text-center" style="width:70px">Smt</th>
            <th class="text-center" style="width:60px">SKS</th>
            <th style="min-width:320px">Kelengkapan Dokumen</th>
            <th class="text-center" style="width:90px">Progress</th>
            <th class="text-center" style="width:100px">Status</th>
            <?php if ($can): ?><th style="width:90px" class="text-center">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?><tr><td colspan="<?= $can ? 8 : 7 ?>"><div class="empty-state py-4"><i class="bi bi-inbox"></i> Data tidak ditemukan.</div></td></tr><?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <?php $jml = (int)$r['jml_ada']; $pct = (int)round(($jml / 8) * 100); $st = $r['status']; $chip = strtolower($st) === 'lengkap' ? 'success' : (strtolower($st) === 'sebagian' ? 'warning text-dark' : 'danger'); ?>
            <tr>
              <td class="fw-semibold"><?= e($r['kode_mk_raw']) ?></td>
              <td><?= e($r['nama_mk']) ?></td>
              <td class="text-center"><?= e($r['semester']) ?></td>
              <td class="text-center"><?= e($r['sks'] ?? '-') ?></td>
              <td>
                <div class="d-flex flex-wrap gap-1">
                  <?php foreach ($indicators as $field => $label): $ok = !empty($r[$field]); ?>
                    <span class="badge <?= $ok ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-muted border' ?>" title="<?= e($indicatorLabels[$field]) ?>"><?= e($label) ?> <?= $ok ? '✓' : '–' ?></span>
                  <?php endforeach; ?>
                </div>
              </td>
              <td class="text-center">
                <div class="small fw-semibold mb-1"><?= $jml ?>/8</div>
                <div class="progress" style="height:6px;"><div class="progress-bar bg-<?= $jml>=8?'success':($jml>0?'warning':'danger') ?>" style="width:<?= $pct ?>%"></div></div>
              </td>
              <td class="text-center"><span class="badge bg-<?= $chip ?>"><?= e($st) ?></span></td>
              <?php if ($can): ?>
              <td class="text-center">
                <a class="btn btn-sm btn-outline-primary" href="?<?= http_build_query(array_filter(['q'=>$q?:null,'status'=>$statusFilter?:null,'semester'=>$semFilter?:null,'page'=>$page>1?$page:null,'edit'=>(int)$r['id']])) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                <form method="post" class="d-inline" onsubmit="return confirm('Hapus data kelengkapan ini?')">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                </form>
              </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span class="text-muted small">Menampilkan <?= count($rows) ?> dari <?= $total ?> data</span>
    <?= render_pagination($page, $pages) ?>
  </div>
</div>

<div class="card mt-3">
  <div class="card-body py-2 small text-muted">
    <span class="fw-semibold text-dark">Keterangan indikator:</span>
    <?php $i=0; foreach ($indicatorLabels as $lab): $i++; ?><?= e($lab) ?><?= $i < count($indicatorLabels) ? ' · ' : '' ?><?php endforeach; ?>
  </div>
</div>

<?php if ($can): ?>
<div class="modal fade" id="modalInv" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="modal-header"><h5 class="modal-title"><?= !empty($edit['id']) ? 'Edit' : 'Tambah' ?> Kelengkapan MK</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label">Mata Kuliah <span class="text-danger">*</span></label>
            <select name="mk_id" class="form-select" required>
              <option value="">-- Pilih Mata Kuliah --</option>
              <?php foreach ($mks as $m): ?>
                <option value="<?= (int)$m['id'] ?>" <?= (int)($edit['mk_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['kode_mk']) ?> - <?= e($m['nama_mk']) ?> (Smt <?= e($m['semester']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Semester</label>
            <input type="text" name="semester" class="form-control" value="<?= e($edit['semester'] ?? '') ?>" placeholder="Otomatis dari MK jika kosong">
          </div>
          <div class="col-12">
            <label class="form-label">Kelengkapan Dokumen</label>
            <div class="row g-2">
              <?php foreach ($indicatorLabels as $field => $label): ?>
                <div class="col-md-6">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="<?= e($field) ?>" id="f_<?= e($field) ?>" value="1" <?= !empty($edit[$field]) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="f_<?= e($field) ?>"><?= e($label) ?></label>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="form-text">Centang dokumen yang sudah tersedia. Status akan dihitung otomatis.</div>
          </div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-navy"><i class="bi bi-save"></i> Simpan</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
