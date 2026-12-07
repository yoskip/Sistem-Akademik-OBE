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

        $m = $pdo->prepare('SELECT kode_mk FROM mata_kuliah WHERE id=?');
        $m->execute([$mkId]);
        $mkRaw = (string)$m->fetchColumn();
        if (!$mkRaw) { http_response_code(422); flash('danger', 'Mata kuliah yang dipilih tidak ditemukan.'); redirect('index.php'); }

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
        redirect('index.php' . ($mkId ? '?mk=' . $mkId : ''));
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $mkBack = (int)($_POST['mk_filter'] ?? 0);
        if (!validate_id($id)) { http_response_code(422); flash('danger', 'ID RPS tidak valid.'); redirect('index.php'); }
        $pdo->prepare('DELETE FROM rps WHERE id=?')->execute([$id]);
        log_activity('delete', 'rps', 'RPS dihapus');
        flash('success', 'RPS dihapus.');
        redirect('index.php' . ($mkBack ? '?mk=' . $mkBack : ''));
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
if ($semFilter !== '') { $where[] = 'r.semester = ?'; $params[] = $semFilter; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$semesters = $pdo->query("SELECT DISTINCT semester FROM rps WHERE semester IS NOT NULL AND semester <> '' ORDER BY CAST(semester AS UNSIGNED), semester")->fetchAll(PDO::FETCH_COLUMN);
$mks = $pdo->query('SELECT id, kode_mk, nama_mk, semester FROM mata_kuliah ORDER BY CAST(semester AS UNSIGNED), kode_mk')->fetchAll();
$selectedMk = null;
foreach ($mks as $m) { if ((int)$m['id'] === $mkFilter) { $selectedMk = $m; break; } }

if (isset($_GET['export'])) {
    $st = $pdo->prepare("SELECT r.kode_mk_raw, m.nama_mk, r.semester, r.dosen, r.cpl, r.cpmk, r.bobot, r.teknik, r.catatan, r.urutan
        FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id $whereSql ORDER BY r.kode_mk_raw, r.urutan, r.id");
    $st->execute($params);
    $data = [];
    foreach ($st as $r) {
        $data[] = [$r['kode_mk_raw'], $r['nama_mk'] ?? '-', $r['semester'] ?? '-', $r['dosen'] ?? '-', $r['cpl'] ?? '-', $r['cpmk'] ?? '-', $r['bobot'] ?? '-', $r['teknik'] ?? '-', $r['catatan'] ?? '-', $r['urutan']];
    }
    $meta = [];
    $meta[] = 'Filter MK: ' . ($selectedMk ? ($selectedMk['kode_mk'].' - '.$selectedMk['nama_mk']) : 'Semua');
    $meta[] = 'Filter semester: ' . ($semFilter !== '' ? $semFilter : 'Semua');
    $meta[] = 'Pencarian: ' . ($q !== '' ? $q : '-');
    $meta[] = 'Jumlah data: ' . count($data);
    xlsx_download('rps_dosen.xlsx', ['Kode MK','Nama MK','Semester','Dosen','CPL','CPMK','Bobot','Teknik Penilaian','Catatan','Urutan'], $data, 'REKAP RENCANA PEMBELAJARAN SEMESTER (RPS)', $meta, [10]);
}

$s = $pdo->prepare("SELECT COUNT(*) FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id $whereSql"); $s->execute($params); $total = (int)$s->fetchColumn();
[$limit, $offset, , $page, $pages] = paginate($total, 12);
$stmt = $pdo->prepare("SELECT r.*, m.nama_mk FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id $whereSql ORDER BY r.kode_mk_raw, r.urutan, r.id LIMIT $limit OFFSET $offset");
$stmt->execute($params); $rows = $stmt->fetchAll();

$edit = null;
if (isset($_GET['edit']) && $_GET['edit'] !== '') {
    $eid = (int)$_GET['edit'];
    if ($eid > 0) { $s = $pdo->prepare('SELECT * FROM rps WHERE id=?'); $s->execute([$eid]); $edit = $s->fetch() ?: null; }
    else { $edit = ['id'=>0,'mk_id'=>$mkFilter,'semester'=>'','dosen'=>'','cpl'=>'','cpmk'=>'','bobot'=>'','teknik'=>'','catatan'=>'','urutan'=>0]; }
}
$detail = null;
if (!empty($_GET['detail'])) {
    $s = $pdo->prepare('SELECT r.*, m.nama_mk FROM rps r LEFT JOIN mata_kuliah m ON m.id=r.mk_id WHERE r.id=?');
    $s->execute([(int)$_GET['detail']]); $detail = $s->fetch() ?: null;
}

$page_title = 'RPS Dosen';
$page_subtitle = 'Rekap Rencana Pembelajaran Semester per mata kuliah';
$page_scripts = '';
if ($edit !== null) $page_scripts .= '<script>new bootstrap.Modal(document.getElementById("modalRps")).show();</script>';
if ($detail) $page_scripts .= '<script>new bootstrap.Modal(document.getElementById("detailRps")).show();</script>';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h2><i class="bi bi-journal-richtext me-1 text-primary"></i> RPS Dosen</h2>
    <div class="text-muted small">Kelola rekap Rencana Pembelajaran Semester (RPS) berdasarkan mata kuliah.</div>
  </div>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <a href="?<?= http_build_query(array_filter(['mk'=>$mkFilter?:null,'semester'=>$semFilter?:null,'q'=>$q?:null,'export'=>'1'])) ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Download Excel</a>
    <?php if ($can): ?><a href="?<?= http_build_query(array_filter(['mk'=>$mkFilter?:null,'edit'=>'0'])) ?>" class="btn btn-sm btn-blue"><i class="bi bi-plus-lg"></i> Tambah RPS</a><?php endif; ?>
  </div>
</div>

<div class="card mb-3">
  <div class="card-body py-3">
    <form class="row g-2 align-items-end" method="get">
      <div class="col-md-4">
        <label class="form-label mb-1 small fw-semibold">Mata Kuliah</label>
        <select name="mk" class="form-select form-select-sm" data-autosubmit>
          <option value="0">Semua Mata Kuliah</option>
          <?php foreach ($mks as $m): ?>
            <option value="<?= (int)$m['id'] ?>" <?= $mkFilter === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['kode_mk']) ?> - <?= e(mb_strimwidth($m['nama_mk'], 0, 45, '...')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2 col-6">
        <label class="form-label mb-1 small fw-semibold">Semester</label>
        <select name="semester" class="form-select form-select-sm" data-autosubmit>
          <option value="">Semua</option>
          <?php foreach ($semesters as $smt): ?><option value="<?= e($smt) ?>" <?= $semFilter === (string)$smt ? 'selected' : '' ?>>Semester <?= e($smt) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4 col-6">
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

<div class="card">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <span class="fw-semibold"><i class="bi bi-table me-1"></i> Daftar RPS</span>
    <span class="text-muted small">Total <?= $total ?> data</span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th style="width:180px">Mata Kuliah</th>
            <th class="text-center" style="width:70px">Smt</th>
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
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><div class="fw-semibold"><?= e($r['kode_mk_raw']) ?></div><div class="small text-muted"><?= e($r['nama_mk'] ?? '-') ?></div></td>
              <td class="text-center"><?= e($r['semester'] ?? '-') ?></td>
              <td><?= e($r['dosen']) ?></td>
              <td class="small"><?= e($r['cpl'] ?? '-') ?></td>
              <td class="small"><span class="badge bg-light text-dark border"><?= e($r['cpmk'] ?? '-') ?></span></td>
              <td class="text-center"><?= e($r['bobot'] ?? '-') ?></td>
              <td class="small text-muted"><?= e(mb_strimwidth((string)($r['teknik'] ?? '-'), 0, 40, '...')) ?></td>
              <td class="text-center">
                <a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(array_filter(['mk'=>$mkFilter?:null,'semester'=>$semFilter?:null,'q'=>$q?:null,'page'=>$page>1?$page:null,'detail'=>(int)$r['id']])) ?>" title="Detail"><i class="bi bi-eye"></i></a>
                <?php if ($can): ?>
                  <a class="btn btn-sm btn-outline-primary" href="?<?= http_build_query(array_filter(['mk'=>$mkFilter?:null,'semester'=>$semFilter?:null,'q'=>$q?:null,'page'=>$page>1?$page:null,'edit'=>(int)$r['id']])) ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                  <form method="post" class="d-inline" onsubmit="return confirm('Hapus RPS ini?')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="mk_filter" value="<?= $mkFilter ?>">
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
          <div class="col-md-6"><label class="form-label">Mata Kuliah <span class="text-danger">*</span></label>
            <select name="mk_id" class="form-select" required>
              <option value="">-- Pilih Mata Kuliah --</option>
              <?php foreach ($mks as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)($edit['mk_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['kode_mk']) ?> - <?= e($m['nama_mk']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3"><label class="form-label">Semester</label><input type="text" name="semester" class="form-control" value="<?= e($edit['semester'] ?? '') ?>" placeholder="Contoh: 3"></div>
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
          <div class="col-md-6"><div class="small text-muted">Mata Kuliah</div><div class="fw-semibold"><?= e($detail['kode_mk_raw'] ?? '') ?> - <?= e($detail['nama_mk'] ?? '-') ?></div></div>
          <div class="col-md-3"><div class="small text-muted">Semester</div><div><?= e($detail['semester'] ?? '-') ?></div></div>
          <div class="col-md-3"><div class="small text-muted">Urutan</div><div><?= e((string)($detail['urutan'] ?? '-')) ?></div></div>
          <div class="col-12"><div class="small text-muted">Dosen</div><div><?= e($detail['dosen'] ?? '-') ?></div></div>
          <div class="col-md-4"><div class="small text-muted">CPL</div><div><?= e($detail['cpl'] ?? '-') ?></div></div>
          <div class="col-md-4"><div class="small text-muted">CPMK</div><div><?= e($detail['cpmk'] ?? '-') ?></div></div>
          <div class="col-md-4"><div class="small text-muted">Bobot</div><div><?= e($detail['bobot'] ?? '-') ?></div></div>
          <div class="col-12"><div class="small text-muted">Teknik Penilaian</div><div><?= e($detail['teknik'] ?? '-') ?></div></div>
          <div class="col-12"><div class="small text-muted">Catatan</div><div><?= e($detail['catatan'] ?? '-') ?></div></div>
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
