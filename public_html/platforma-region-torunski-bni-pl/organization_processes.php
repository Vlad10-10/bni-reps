<?php
require_once 'db/config.php';
require_once 'lib/i18n.php';

$pdo = db();

$today = date('Y-m-d 00:00:00');
$stmt_trainings = $pdo->prepare("
    SELECT id, name, description, meeting_datetime, display_order
    FROM training
    WHERE meeting_datetime IS NULL OR meeting_datetime >= :today
    ORDER BY COALESCE(meeting_datetime, '9999-12-31') ASC, display_order, name
");
$stmt_trainings->execute(['today' => $today]);
$trainings = $stmt_trainings->fetchAll(PDO::FETCH_ASSOC);

// Счётчики: сколько приписано + сколько zadeklarowanych
$counts = [];
if ($trainings) {
    $q = $pdo->query("
        SELECT training_id,
               COUNT(*) AS assigned_cnt,
               SUM(presence_declaration) AS declared_cnt
        FROM training_clients
        GROUP BY training_id
    ");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $counts[(int)$r['training_id']] = [
            'assigned' => (int)$r['assigned_cnt'],
            'declared' => (int)$r['declared_cnt'],
        ];
    }
}
?>
<?php include '_header.php'; ?>
<?php include '_navbar.php'; ?>

<div class="container-fluid">
    <div class="row">
        <?php include '_sidebar.php'; ?>

        <main id="main-content" class="col-md-9 col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Szkolenia</h1>
                <a href="training.php" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-gear"></i> Zarządzaj szkoleniami
                </a>
            </div>

            <div class="table-responsive mt-3">
                <table class="table table-striped table-hover table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="min-width:260px;">Szkolenie</th>
                            <th class="text-center" style="min-width:180px;">Najbliższy termin</th>
                            <th class="text-center" style="min-width:240px;">Klienci</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$trainings): ?>
                            <tr><td colspan="3" class="text-center text-muted py-4">Brak zaplanowanych szkoleń.</td></tr>
                        <?php else: foreach ($trainings as $tr):
                            $tid  = (int)$tr['id'];
                            $aCnt = $counts[$tid]['assigned'] ?? 0;
                            $dCnt = $counts[$tid]['declared'] ?? 0;
                        ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($tr['name']) ?></strong>
                                    <?php if (!empty($tr['description'])): ?>
                                        <br><small class="text-muted"><?= htmlspecialchars($tr['description']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if (!empty($tr['meeting_datetime'])): ?>
                                        <span class="badge bg-info">
                                            <i class="bi bi-calendar-event"></i>
                                            <?= date('Y-m-d H:i', strtotime($tr['meeting_datetime'])) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary w-100"
                                            onclick="openClientsPanel(<?= $tid ?>, <?= htmlspecialchars(json_encode($tr['name']), ENT_QUOTES) ?>)">
                                        <i class="bi bi-people"></i>
                                        <span id="assigned-cnt-<?= $tid ?>"><?= $aCnt ?></span> przypisanych /
                                        <span id="declared-cnt-<?= $tid ?>" class="text-success"><?= $dCnt ?></span> deklaracji
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</div>

<!-- Offcanvas: единый список клиентов -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="clientsPanel" style="width:680px;">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title">
            <i class="bi bi-people"></i>
            <span id="clientsPanelTitle">Klienci szkolenia</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
        <!-- Фильтры -->
        <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
            <input type="text" class="form-control form-control-sm flex-grow-1" id="search-input"
                   placeholder="Szukaj (imię, nazwisko, firma, email)..." autocomplete="off">
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
            <div class="btn-group btn-group-sm">
                <input type="radio" class="btn-check" name="role" id="r-all" value="" checked>
                <label class="btn btn-outline-secondary" for="r-all">Wszyscy</label>
                <input type="radio" class="btn-check" name="role" id="r-member" value="member">
                <label class="btn btn-outline-secondary" for="r-member">Członkowie</label>
                <input type="radio" class="btn-check" name="role" id="r-guest" value="guest">
                <label class="btn btn-outline-secondary" for="r-guest">Goście</label>
                <input type="radio" class="btn-check" name="role" id="r-team" value="team_member">
                <label class="btn btn-outline-secondary" for="r-team">Team</label>
            </div>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" id="only-active" checked>
                <label class="form-check-label" for="only-active">Tylko aktywni</label>
            </div>
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" id="only-assigned">
                <label class="form-check-label" for="only-assigned">Tylko przypisani</label>
            </div>
        </div>

        <!-- Таблица-список -->
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle" id="clients-table">
                <thead class="table-light sticky-top">
                    <tr>
                        <th style="width:44px;" class="text-center">Przyp.</th>
                        <th style="width:44px;" class="text-center" title="Deklaracja obecności">
                            <i class="bi bi-check2-square"></i>
                        </th>
                        <th>Klient</th>
                        <th style="width:90px;">Rola</th>
                    </tr>
                </thead>
                <tbody id="clients-tbody"></tbody>
            </table>
        </div>
    </div>
</div>

<div id="toast-area" class="toast-container position-fixed bottom-0 end-0 p-3"></div>

<style>
.avatar-xs {
    width:28px;height:28px;border-radius:50%;background:#e9ecef;
    display:inline-flex;align-items:center;justify-content:center;
    font-weight:600;color:#495057;font-size:.7rem;
}
.role-badge-admin       { background:#dc3545; color:#fff; }
.role-badge-team_member { background:#6610f2; color:#fff; }
.role-badge-member      { background:#198754; color:#fff; }
.role-badge-guest       { background:#6c757d; color:#fff; }
tr.is-assigned { background-color: #f0f9ff; }
</style>

<script>
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const initials = (fn,ln) => ((fn||'?')[0]+''+(ln||'')[0]).toUpperCase();

function showToast(msg, type='success'){
    const el = document.createElement('div');
    el.className = 'toast align-items-center text-bg-'+type+' border-0';
    el.innerHTML = '<div class="d-flex"><div class="toast-body">'+msg+'</div>'+
        '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
    document.getElementById('toast-area').appendChild(el);
    new bootstrap.Toast(el, {delay:1800}).show();
    el.addEventListener('hidden.bs.toast', ()=>el.remove());
}

let currentTrainingId = 0;
let allClients = [];

function openClientsPanel(trainingId, trainingName){
    currentTrainingId = trainingId;
    document.getElementById('clientsPanelTitle').textContent = 'Klienci: ' + trainingName;
    document.getElementById('search-input').value = '';
    bootstrap.Offcanvas.getOrCreateInstance('#clientsPanel').show();
    loadClients();
}

async function loadClients(){
    const res  = await fetch('_get_training_clients.php?training_id=' + currentTrainingId);
    const data = await res.json();
    if (!data.success) { showToast(data.message||'Błąd','danger'); return; }
    allClients = data.clients;
    renderList();
}

function renderList(){
    const q          = document.getElementById('search-input').value.trim().toLowerCase();
    const role       = document.querySelector('input[name=role]:checked').value;
    const onlyActive = document.getElementById('only-active').checked;
    const onlyAssign = document.getElementById('only-assigned').checked;

    const tbody = document.getElementById('clients-tbody');
    tbody.innerHTML = '';

    const filtered = allClients.filter(p => {
        if (onlyActive && Number(p.active) === 0) return false;
        if (role && p.role !== role)              return false;
        if (onlyAssign && !p.assigned)            return false;
        if (q) {
            const hay = ((p.first_name||'')+' '+(p.last_name||'')+' '+(p.company_name||'')+' '+(p.email||'')).toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    filtered.forEach(p => tbody.appendChild(renderRow(p)));

    // обновляем счётчики в карточке тренинга
    const aBadge = document.getElementById('assigned-cnt-' + currentTrainingId);
    const dBadge = document.getElementById('declared-cnt-' + currentTrainingId);
    if (aBadge) aBadge.textContent = allClients.filter(x => x.assigned).length;
    if (dBadge) dBadge.textContent = allClients.filter(x => x.assigned && x.presence_declaration).length;
}

function renderRow(p){
    const tr = document.createElement('tr');
    if (p.assigned) tr.classList.add('is-assigned');
    const fullName = ((p.first_name||'')+' '+(p.last_name||'')).trim();
    const avatar = p.person_photo_path
        ? '<img src="'+esc(p.person_photo_path)+'" class="avatar-xs" style="object-fit:cover">'
        : '<span class="avatar-xs">'+esc(initials(p.first_name, p.last_name))+'</span>';

    tr.innerHTML =
        '<td class="text-center">'+
            '<input type="checkbox" class="form-check-input chk-assign" '+(p.assigned?'checked':'')+'>'+
        '</td>'+
        '<td class="text-center">'+
            '<input type="checkbox" class="form-check-input chk-presence" '+
                (p.presence_declaration?'checked':'')+' '+(p.assigned?'':'disabled')+'>'+
        '</td>'+
        '<td>'+
            '<div class="d-flex align-items-center gap-2">'+avatar+
                '<div class="small">'+
                    '<div><strong>'+esc(fullName)+'</strong></div>'+
                    '<div class="text-muted" style="font-size:.7rem">'+esc(p.company_name||p.email||'')+'</div>'+
                '</div>'+
            '</div>'+
        '</td>'+
        '<td><span class="badge role-badge-'+esc(p.role)+'" style="font-size:.65rem">'+esc(p.role)+'</span></td>';

    // Чекбокс: Przypisany
    tr.querySelector('.chk-assign').addEventListener('change', async e => {
        const checked = e.target.checked;
        const endpoint = checked ? '_assign_training_client.php' : '_remove_training_client.php';
        const res = await fetch(endpoint, {
            method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body:'training_id='+currentTrainingId+'&person_id='+p.id
        });
        const d = await res.json();
        if (!d.success) { showToast(d.message||'Błąd','danger'); e.target.checked = !checked; return; }
        p.assigned = checked;
        if (!checked) p.presence_declaration = false;
        showToast(d.message || (checked?'Dodano':'Usunięto'));
        renderList();
    });

    // Чекбокс: Deklaracja obecności
    tr.querySelector('.chk-presence').addEventListener('change', async e => {
        const checked = e.target.checked;
        const res = await fetch('_update_training_presence.php', {
            method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body:'training_id='+currentTrainingId+'&person_id='+p.id+'&declared='+(checked?1:0)
        });
        const d = await res.json();
        if (!d.success) { showToast(d.message||'Błąd','danger'); e.target.checked = !checked; return; }
        p.presence_declaration = checked;
        showToast(d.message);
        renderList();
    });

    return tr;
}

// Фильтры / поиск
document.getElementById('search-input').addEventListener('input', renderList);
document.querySelectorAll('input[name=role]').forEach(r => r.addEventListener('change', renderList));
document.getElementById('only-active').addEventListener('change', renderList);
document.getElementById('only-assigned').addEventListener('change', renderList);
</script>

<?php include '_footer.php'; ?>