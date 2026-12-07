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
        $semester = trim($_POST['semester'] ?? '');
        $dosen = trim($_POST['dosen'] ?? '');
        $cpl = trim($_POST['cpl'] ?? '');
        $cpmk = trim($_POST['cpmk'] ?? '');
        $bobot = trim($_POST['bobot'] ?? '');
        $teknik = trim($_POST['teknik'] ?? '');
        $catatan = trim($_POST['catatan'] ?? '');
        $urutan = (int)($_POST['urutan'] ?? 0);

        if ($id < 0 || ($id > 0 && !validate_id($id))) { http_response_code(422); flash('danger', 'ID RPS tidak valid.'); redirect('index.php'); }
        if (!validate_id($mkId)) { http_response_code(422); flash('danger', 'Mata kuliah wajib dipilih dengan ID valid.'); redirect('index.php'); }
        if (!validate_name($dosen, 2, 200)) { http_response_code(422); flash('danger', 'Nama Dosen tidak valid (2-200 karakter).'); redirect('index.php'); }
        if ($catatan !== '' && !validate_description($catatan, 1, 1000)) { http_response_code(422); flash('danger', 'Catatan tidak valid (maksimal 1000 karakter).'); redirect('index.php'); }

        $m = $pdo->prepare('SELECT kode_mk, semester AS mk_semester FROM mata_kuliah WHERE id=?');
        $m->execute([$mkId]);
        $mk = $m->fetch();
        if (!$mk) { http_response_code(422); flash('danger', 'Mata kuliah yang dipilih tidak ditemukan.'); redirect('index.php'); }
        $mkRaw = (string)$mk['kode_mk'];
        if ($semester === '') $semester = (string)($mk['mk_semester'] ?? '');

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE rps SET mk_id=?, kode_mk_raw=?, semester=?, dosen=?, cpl=?, cpmk=?, bobot=?, teknik=?, catatan=?, urutan=? WHERE id=?')
                    ->execute([$mkId, $mkRaw, $semester ?: null, $dosen, $cpl ?: null, $cpmk ?: null, $bobot ?: null, $teknik ?: null, $catatan ?: null, $urutan, $id]);
                log_activity('update', 'rps', "RPS $mkRaw diperbarui");
                flash('success', 'RPS diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO rps (mk_id, kode_mk_raw, semester, dosen, cpl, cpmk, bobot, teknik, catatan, urutan) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$mkId, $mkRaw, $semester ?: null, $dosen, $cpl ?: null, $cpmk ?: null, $bobot ?: null, $teknik ?: null, $catatan ?: null, $urutan]);
                log_activity('create', 'rps', "RPS $mkRaw ditambahkan");
                flash('success', 'RPS ditambahkan.');
            }
        } catch (PDOException $e) { obe_log_database_failure($e); flash('danger', 'Gagal menyimpan RPS.'); }
        redirect('index.php?' . http_build_query(array_filter(['semester'=>$semester?:null,'mk'=>$mkId?:null])));
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $mkBack = (int)($_POST['mk_filter'] ?? 0);
        $semBack = trim($_POST['semester_filter'] ?? '');
        if (!validate_id($id)) { http_response_code(422); flash('danger', 'ID RPS tidak valid.'); redirect('index.php'); }
        $pdo->prepare('DELETE FROM rps WHERE id=?')->execute([$id]);
        log_activity('delete', 'rps', 'RPS dihapus');
        flash('success', 'RPS dihapus.');
        redirect('index.php?' . http_build_query(array_filter(['semester'=>$semBack?:null,'mk'=>$mkBack?:null])));
    }
    redirect('index.php');
}

$q = trim($_GET['q'] ?? '');
$mkFilter = (int)($_GET['mk'] ?? 0);
$semFilter = trim($_GET['semester'] ?? '');
$where = [];
$params = [];
if ($q !== '') { $where[] = '(r.dosen LIKE ? OR r.kode_mk_raw LIKE ? OR r.cpl LIKE ? OR r.cpmk LIKE ? OR m.nama_mk LIKE ?)'; $params = array_merge($params, ["%$q%", "%$q%", "%$q%", "%$q%", "%$q%"]); }
if ($mkFilter) { $where[] = 'r.mk_id = ?'; $params[] = $mkFilter; }
if ($semFilter !== '') { $where[] = 'COALESCE(NULLIF(r.semester,""), m.semester) = ?'; $params[] = $semFilter; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$semesters = $pdo->query("SELECT DISTINCT s FROM (
    SELECT semester AS s FROM mata_kuliah WHERE semester IS NOT NULL AND semester <> ''
    UNION
    SELECT semester AS s FROM rps WHERE semester IS NOT NULL AND semester <> ''
) t ORDER BY CAST(s AS UNSIGNED), s")->fetchAll(PDO::FETCH_COLUMN);
$mks = $pdo->query('SELECT id, kode_mk, nama_mk, semester, sks FROM mata_kuliah ORDER BY CAST(semester AS UNSIGNED), kode_mk')->fetchAll();
$selectedMk = null;
foreach ($mks as $m) { if ((int)$m['id'] === $mkFilter) { $selectedMk = $m; break; } }

// MK list for selected semester (for info display)
$mkInSemester = [];
if ($semFilter !== '') {
    foreach ($mks as $m) { if ((string)$m['semester'] === (string)$semFilter) $mkInSemester[] = $m; }
}

if (isset($_GET['export'])) {
    $st = $pdo->prepare("SELECT r.kode_mk_raw, m.nama_mk, COALESCE(NULLIF(r.semester,''), m.semester) AS semester, r.dosen, r.cpl, r.cpmk, r.bobot, r.teknik, r.catatan, r.urutan
        FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id $whereSql ORDER BY CAST(COALESCE(NULLIF(r.semester,''), m.semester) AS UNSIGNED), r.kode_mk_raw, r.urutan, r.id");
    $st->execute($params);
    $data = [];
    foreach ($st as $r) {
        $data[] = [$r['kode_mk_raw'], $r['nama_mk'] ?? '-', $r['semester'] ?? '-', $r['dosen'] ?? '-', $r['cpl'] ?? '-', $r['cpmk'] ?? '-', $r['bobot'] ?? '-', $r['teknik'] ?? '-', $r['catatan'] ?? '-', $r['urutan']];
    }
    $meta = [];
    $meta[] = 'Filter semester: ' . ($semFilter !== '' ? $semFilter : 'Semua');
    $meta[] = 'Filter MK: ' . ($selectedMk ? ($selectedMk['kode_mk'].' - '.$selectedMk['nama_mk']) : 'Semua');
    $meta[] = 'Pencarian: ' . ($q !== '' ? $q : '-');
    $meta[] = 'Jumlah data: ' . count($data);
    xlsx_download('rps_dosen.xlsx', ['Kode MK','Nama MK','Semester','Dosen','CPL','CPMK','Bobot','Teknik Penilaian','Catatan','Urutan'], $data, 'REKAP RENCANA PEMBELAJARAN SEMESTER (RPS)', $meta, [10]);
}

$s = $pdo->prepare("SELECT COUNT(*) FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id $whereSql"); $s->execute($params); $total = (int)$s->fetchColumn();
[$limit, $offset, , $page, $pages] = paginate($total, 15);
$stmt = $pdo->prepare("SELECT r.*, m.nama_mk, m.semester AS mk_semester, COALESCE(NULLIF(r.semester,''), m.semester) AS semester_tampil
    FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id $whereSql
    ORDER BY CAST(COALESCE(NULLIF(r.semester,''), m.semester) AS UNSIGNED), r.kode_mk_raw, r.urutan, r.id LIMIT $limit OFFSET $offset");
$stmt->execute($params); $rows = $stmt->fetchAll();

$edit = null;
if (isset($_GET['edit']) && $_GET['edit'] !== '') {
    $eid = (int)$_GET['edit'];
    if ($eid > 0) { $s = $pdo->prepare('SELECT r.*, m.semester AS mk_semester FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id WHERE r.id=?'); $s->execute([$eid]); $edit = $s->fetch() ?: null; }
    else { $edit = ['id'=>0,'mk_id'=>$mkFilter,'semester'=>$semFilter,'dosen'=>'','cpl'=>'','cpmk'=>'','bobot'=>'','teknik'=>'','catatan'=>'','urutan'=>0]; }
}
$detail = null;
if (!empty($_GET['detail'])) {
    $s = $pdo->prepare('SELECT r.*, m.nama_mk, m.semester AS mk_semester, COALESCE(NULLIF(r.semester,""), m.semester) AS semester_tampil FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id WHERE r.id=?');
    $s->execute([(int)$_GET['detail']]); $detail = $s->fetch() ?: null;
}

$page_title = 'RPS Dosen';
$page_subtitle = 'Rekap Rencana Pembelajaran Semester per mata kuliah';
$page_scripts = '';
if ($edit !== null) $page_scripts .= '<script>new bootstrap.Modal(document.getElementById("modalRps")).show();</script>';
if ($detail) $page_scripts .= '<script>new bootstrap.Modal(document.getElementById("detailRps")).show();</script>';
$page_scripts .= '<script>
(function(){
  function filterMkBySemester(semSelect, mkSelect){
    if(!semSelect || !mkSelect) return;
    var sem = semSelect.value;
    var current = mkSelect.value;
    var hasCurrent = false;
    Array.from(mkSelect.options).forEach(function(opt){
      if(!opt.value) { opt.hidden=false; opt.disabled=false; return; }
      var ok = (!sem || opt.getAttribute("data-semester") === String(sem));
      opt.hidden = !ok;
      opt.disabled = !ok;
      if(ok && opt.value === current) hasCurrent = true;
    });
    if(current && !hasCurrent){ mkSelect.value = ""; }
  }
  var fSem = document.getElementById("filterSemester");
  var fMk = document.getElementById("filterMk");
  if(fSem && fMk){
    filterMkBySemester(fSem, fMk);
    fSem.addEventListener("change", function(){ filterMkBySemester(fSem, fMk); });
  }
  var mSem = document.getElementById("modalSemester");
  var mMk = document.getElementById("modalMk");
  if(mSem && mMk){
    filterMkBySemester(mSem, mMk);
    mSem.addEventListener("change", function(){ filterMkBySemester(mSem, mMk); });
  }
})();
</script>';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h2><i class="bi bi-journal-richtext me-1 text-primary"></i> RPS Dosen</h2>
    <div class="text-muted small">Kelola rekap RPS per semester dan mata kuliah.</div>
  </div>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <a href="?<?= http_build_query(array_filter(['semester'=>$semFilter?:null,'mk'=>$mkFilter?:null,'q'=>$q?:null,'export'=>'1'])) ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Download Excel</a>
    <?php if ($can): ?><a href="?<?= http_build_query(array_filter(['semester'=>$semFilter?:null,'mk'=>$mkFilter?:null,'edit'=>'0'])) ?>" class="btn btn-sm btn-blue"><i class="bi bi-plus-lg"></i> Tambah RPS</a><?php endif; ?>
  </div>
</div>

<div class="card mb-3">
  <div class="card-body py-3">
    <form class="row g-2 align-items-end" method="get" id="filterForm">
      <div class="col-md-2 col-6">
        <label class="form-label mb-1 small fw-semibold">Semester</label>
        <select name="semester" id="filterSemester" class="form-select form-select-sm" data-autosubmit>
          <option value="">Semua Semester</option>
          <?php foreach ($semesters as $smt): ?>
            <option value="<?= e($smt) ?>" <?= $semFilter === (string)$smt ? 'selected' : '' ?>>Semester <?= e($smt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4 col-6">
        <label class="form-label mb-1 small fw-semibold">Mata Kuliah</label>
        <select name="mk" id="filterMk" class="form-select form-select-sm" data-autosubmit>
          <option value="0" data-semester="">Semua Mata Kuliah</option>
          <?php foreach ($mks as $m): ?>
            <option value="<?= (int)$m['id'] ?>" data-semester="<?= e($m['semester']) ?>" <?= $mkFilter === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['kode_mk']) ?> - <?= e(mb_strimwidth($m['nama_mk'], 0, 40, '...')) ?> (Smt <?= e($m['semester']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label mb-1 small fw-semibold">Pencarian</label>
        <input type="text" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="Cari dosen / MK / CPL / CPMK...">
      </div>
      <div class="col-auto d-flex gap-2">
        <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i> Filter</button>
        <a class="btn btn-sm btn-light border" href="index.php">Reset</a>
      </div>
    </form>
  </div>
</div>

<?php if ($semFilter !== ''): ?>
<div class="alert alert-light border py-2 mb-3 small">
  <span class="fw-semibold text-dark"><i class="bi bi-collection me-1"></i>Mata kuliah Semester <?= e($semFilter) ?>:</span>
  <?php if ($mkInSemester): ?>
    <?php foreach ($mkInSemester as $i => $m): ?>
      <span class="badge bg-white text-dark border ms-1 mb-1"><?= e($m['kode_mk']) ?> - <?= e(mb_strimwidth($m['nama_mk'],0,35,'...')) ?></span>
    <?php endforeach; ?>
  <?php else: ?>
    <span class="text-muted ms-1">Tidak ada mata kuliah pada semester ini.</span>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="bi bi-table me-1"></i> Daftar RPS<?= $semFilter !== '' ? ' - Semester '.e($semFilter) : '' ?></span>
    <span class="text-muted small">Total <?= $total ?> data</span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th class="text-center" style="width:70px">Smt</th>
            <th style="width:180px">Mata Kuliah</th>
            <th>Dosen</th>
            <th style="width:120px">CPL</th>
            <th style="width:120px">CPMK</th>
            <th class="text-center" style="width:80px">Bobot</th>
            <th>Teknik</th>
            <th style="width:120px" class="text-center">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?><tr><td colspan="8"><div class="empty-state py-4"><i class="bi bi-inbox"></i> Data RPS tidak ditemukan.</div></td></tr><?php endif; ?>
          <?php $lastSem = null; foreach ($rows as $r): $smt = (string)($r['semester_tampil'] ?? '-'); ?>
            <tr>
              <td class="text-center">
                <?php if ($smt !== $lastSem): $lastSem = $smt; ?>
                  <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2"><?= e($smt) ?></span>
                <?php else: ?>
                  <span class="text-muted small"><?= e($smt) ?></span>
                <?php endif; ?>
              </td>
              <td><div class="fw-semibold"><?= e($r['kode_mk_raw']) ?></div><div class="small text-muted"><?= e($r['nama_mk'] ?? '-') ?></div></td>
              <td><?= e($r['dosen']) ?></td>
              <td class="small"><?= e($r['cpl'] ?? '-') ?></td>
              <td class="small"><span class="badge bg-light text-dark border"><?= e($r['cpmk'] ?? '-') ?></span></td>
              <td class="text-center"><?= e($r['bobot'] ?? '-') ?></td>
              <td class="small text-muted"><?= e(mb_strimwidth((string)($r['teknik'] ?? '-'), 0, 40, '...')) ?></td>
              <td class="text-center">
                <a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(array_filter(['semester'=>$semFilter?:null,'mk'=>$mkFilter?:null,'q'=>$q?:null,'page'=>$page>1?$page:null,'detail'=>(int)$r['id']])) ?>" title="Detail"><i class="bi bi-eye"></i></a>
                <?php if ($can): ?>
                  <a class="btn btn-sm btn-outline-primary" href="?<?= http_build_query(array_filter(['semester'=>$semFilter?:null,'mk'=>$mkFilter?:null,'q'=>$q?:null,'page'=>$page>1?$page:null,'edit'=>(int)$r['id']])) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus RPS ini?')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="mk_filter" value="<?= $mkFilter ?>"><input type="hidden" name="semester_filter" value="<?= e($semFilter) ?>">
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
  <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span class="text-muted small">Menampilkan <?= count($rows) ?> dari <?= $total ?> data</span>
    <?= render_pagination($page, $pages) ?>
  </div>
</div>

<?php if ($can): ?>
<div class="modal fade" id="modalRps" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="modal-header"><h5 class="modal-title"><?= !empty($edit['id']) ? 'Edit' : 'Tambah' ?> RPS</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label">Semester <span class="text-danger">*</span></label>
            <select name="semester" id="modalSemester" class="form-select">
              <option value="">-- Pilih Semester --</option>
              <?php $allSems = $semesters; foreach ([1,2,3,4,5,6,7,8] as $sn) { if (!in_array((string)$sn, array_map('strval',$allSems), true)) $allSems[] = (string)$sn; } sort($allSems, SORT_NATURAL); ?>
              <?php foreach ($allSems as $smt): ?>
                <option value="<?= e($smt) ?>" <?= (string)($edit['semester'] ?? '') === (string)$smt ? 'selected' : '' ?>>Semester <?= e($smt) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Pilih semester untuk memfilter mata kuliah.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Mata Kuliah <span class="text-danger">*</span></label>
            <select name="mk_id" id="modalMk" class="form-select" required>
              <option value="">-- Pilih Mata Kuliah --</option>
              <?php foreach ($mks as $m): ?>
                <option value="<?= (int)$m['id'] ?>" data-semester="<?= e($m['semester']) ?>" <?= (int)($edit['mk_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['kode_mk']) ?> - <?= e($m['nama_mk']) ?> (Smt <?= e($m['semester']) ?>)</option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Daftar MK mengikuti semester yang dipilih.</div>
          </div>
          <div class="col-md-3"><label class="form-label">Urutan</label><input type="number" name="urutan" class="form-control" value="<?= e($edit['urutan'] ?? 0) ?>"></div>
          <div class="col-12"><label class="form-label">Dosen <span class="text-danger">*</span></label><input type="text" name="dosen" class="form-control" value="<?= e($edit['dosen'] ?? '') ?>" required></div>
          <div class="col-md-6"><label class="form-label">CPL</label><input type="text" name="cpl" class="form-control" value="<?= e($edit['cpl'] ?? '') ?>" placeholder="Contoh: CPL02, CPL03"></div>
          <div class="col-md-6"><label class="form-label">CPMK</label><input type="text" name="cpmk" class="form-control" value="<?= e($edit['cpmk'] ?? '') ?>" placeholder="Contoh: CPMK021"></div>
          <div class="col-md-4"><label class="form-label">Bobot</label><input type="text" name="bobot" class="form-control" value="<?= e($edit['bobot'] ?? '') ?>" placeholder="Contoh: 20%"></div>
          <div class="col-md-8"><label class="form-label">Teknik Penilaian</label><input type="text" name="teknik" class="form-control" value="<?= e($edit['teknik'] ?? '') ?>"></div>
          <div class="col-12"><label class="form-label">Catatan</label><textarea name="catatan" class="form-control" rows="2"><?= e($edit['catatan'] ?? '') ?></textarea></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-navy"><i class="bi bi-save"></i> Simpan</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="modal fade" id="detailRps" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Detail RPS</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <?php if ($detail): ?>
        <div class="row g-3">
          <div class="col-md-3"><div class="small text-muted">Semester</div><div class="fw-semibold"><?= e($detail['semester_tampil'] ?? '-') ?></div></div>
          <div class="col-md-6"><div class="small text-muted">Mata Kuliah</div><div class="fw-semibold"><?= e($detail['kode_mk_raw'] ?? '') ?> - <?= e($detail['nama_mk'] ?? '-') ?></div></div>
          <div class="col-md-3"><div class="small text-muted">Urutan</div><div><?= e((string)($detail['urutan'] ?? '-')) ?></div></div>
          <div class="col-12"><div class="small text-muted">Dosen</div><div><?= e($detail['dosen'] ?? '-') ?></div></div>
          <div class="col-md-4"><div class="small text-muted">CPL</div><div><?= e($detail['cpl'] ?? '-') ?></div></div>
          <div class="col-md-4"><div class="small text-muted">CPMK</div><div><?= e($detail['cpmk'] ?? '-') ?></div></div>
          <div class="col-md-4"><div class="small text-muted">Bobot</div><div><?= e($detail['bobot'] ?? '-') ?></div></div>
          <div class="col-12"><div class="small text-muted">Teknik Penilaian</div><div><?= e($detail['teknik'] ?? '-') ?></div></div>
          <div class="col-12"><div class="small text-muted">Catatan</div><div class="border rounded p-2 bg-light"><?= nl2br(e($detail['catatan'] ?? '-')) ?></div></div>
        </div>
        <?php else: ?>
          <div class="text-muted">Data tidak ditemukan.</div>
        <?php endif; ?>
      </div>
      <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Tutup</button></div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
