<?php
require_once 'db/config.php';
require_once 'lib/i18n.php';

$pdo = db();

// Все тренинги для селектора (с датой)
$stmtT = $pdo->query("
    SELECT id, name, description, meeting_datetime
    FROM training
    ORDER BY COALESCE(meeting_datetime, '9999-12-31') ASC, display_order, name
");
$trainings = $stmtT->fetchAll(PDO::FETCH_ASSOC);

$selectedTrainingId = isset($_GET['training_id']) ? (int)$_GET['training_id'] : 0;
$selectedTraining = null;
foreach ($trainings as $t) {
    if ((int)$t['id'] === $selectedTrainingId) { $selectedTraining = $t; break; }
}
?>
<?php include '_header.php'; ?>
<?php include '_navbar.php'; ?>

<div class="container-fluid">
    <div class="row">
        <?php include '_sidebar.php'; ?>

        <main id="main-content" class="col-md-9 col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><?= t('training.clients_title', 'Przypisz klientów do szkolenia') ?></h1>
            </div>

            <form method="get" class="row g-2 align-items-end mb-4">
                <div class="col-md-6">
                    <label for="training_id" class="form-label">
                        <?= t('training.select', 'Wybierz szkolenie') ?>
                    </label>
                    <select class="form-select" id="training_id" name="training_id" onchange="this.form.submit()">
                        <option value="">-- <?= t('training.choose', 'wybierz') ?> --</option>
                        <?php foreach ($trainings as $t): ?>
                            <?php
                                $label = $t['name'];
                                if (!empty($t['meeting_datetime'])) {
                                    $label .= ' — ' . date('Y-m-d H:i', strtotime($t['meeting_datetime']));
                                }
                            ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $selectedTrainingId === (int)$t['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($selectedTraining): ?>
                <div class="col-md-6">
                    <small class="text-muted d-block">
                        <?= htmlspecialchars($selectedTraining['description']) ?>
                    </small>
                    <?php if (!empty($selectedTraining['meeting_datetime'])): ?>
                        <span class="badge bg-info">
                            <i class="bi bi-calendar-event"></i>
                            <?= htmlspecialchars(date('Y-m-d H:i', strtotime($selectedTraining['meeting_datetime']))) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </form>

            <?php if ($selectedTraining): ?>
            <!-- Быстрый фильтр по роли -->
            <div class="mb-3">
                <div class="btn-group btn-group-sm" role="group" id="role-filter">
                    <input type="radio" class="btn-check" name="role" id="r-all" value="" checked>
                    <label class="btn btn-outline-secondary" for="r-all"><?= t('training.role.all', 'Wszyscy') ?></label>

                    <input type="radio" class="btn-check" name="role" id="r-member" value="member">
                    <label class="btn btn-outline-secondary" for="r-member">Członkowie</label>

                    <input type="radio" class="btn-check" name="role" id="r-guest" value="guest">
                    <label class="btn btn-outline-secondary" for="r-guest">Goście</label>

                    <input type="radio" class="btn-check" name="role" id="r-team" value="team_member">
                    <label class="btn btn-outline-secondary" for="r-team">Team</label>
                </div>
                <div class="form-check form-check-inline ms-3">
                    <input class="form-check-input" type="checkbox" id="only-active" checked>
                    <label class="form-check-label" for="only-active">Tylko aktywni</label>
                </div>
            </div>

            <div class="row" id="assignment-wrapper" data-training-id="<?= (int)$selectedTrainingId ?>">
                <!-- Левая колонка -->
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <strong><?= t('training.all_clients', 'Wszyscy klienci') ?></strong>
                            <span class="badge bg-secondary" id="count-available">0</span>
                        </div>
                        <div class="card-body">
                            <div class="position-relative mb-2">
                                <input type="text" class="form-control" id="search-input"
                                       placeholder="<?= t('training.search_placeholder', 'Szukaj klienta (imię, nazwisko, firma, email)...') ?>"
                                       autocomplete="off">
                                <div id="autocomplete-results" class="list-group position-absolute w-100 shadow-sm"
                                     style="z-index:1050; display:none; max-height:280px; overflow-y:auto;"></div>
                            </div>
                            <ul class="list-group connected-list" id="available-list" style="min-height: 340px;"></ul>
                        </div>
                    </div>
                </div>

                <!-- Правая колонка -->
                <div class="col-md-6">
                    <div class="card border-primary">
                        <div class="card-header d-flex justify-content-between align-items-center bg-primary text-white">
                            <strong><?= t('training.assigned_clients', 'Przypisani do szkolenia') ?></strong>
                            <span class="badge bg-light text-dark" id="count-assigned">0</span>
                        </div>
                        <div class="card-body">
                            <ul class="list-group connected-list" id="assigned-list" style="min-height: 340px;"></ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Модал с деталями клиента (использует _get_person_details.php) -->
            <div class="modal fade" id="personModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Szczegóły klienta</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="person-modal-body">
                            <div class="text-center"><div class="spinner-border"></div></div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="toast-area" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
            <?php else: ?>
                <div class="alert alert-info">
                    <?= t('training.pick_first', 'Wybierz szkolenie, aby zarządzać klientami.') ?>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<style>
.connected-list { min-height: 300px; padding: 4px; background: #fafafa; border: 1px dashed #dee2e6; border-radius: 4px; }
.client-item { cursor: grab; user-select: none; }
.client-item.dragging { opacity: 0.4; }
.connected-list.drag-over { background: #e7f1ff; border-color: #0d6efd; }
.client-item .avatar {
    width: 36px; height: 36px; border-radius: 50%; object-fit: cover;
    background: #e9ecef; display: inline-flex; align-items: center; justify-content: center;
    font-weight: 600; color: #495057;
}
.role-badge-admin       { background:#dc3545; color:#fff; }
.role-badge-team_member { background:#6610f2; color:#fff; }
.role-badge-member      { background:#198754; color:#fff; }
.role-badge-guest       { background:#6c757d; color:#fff; }
</style>

<?php if ($selectedTraining): ?>
<script>
(function(){
    const trainingId    = <?= (int)$selectedTrainingId ?>;
    const availableList = document.getElementById('available-list');
    const assignedList  = document.getElementById('assigned-list');
    const searchInput   = document.getElementById('search-input');
    const acBox         = document.getElementById('autocomplete-results');
    const toastArea     = document.getElementById('toast-area');
    const roleRadios    = document.querySelectorAll('#role-filter input[type=radio]');
    const onlyActiveCbx = document.getElementById('only-active');

    let fullAvailable = []; // кэш, для клиентской фильтрации по роли

    function showToast(msg, type='success'){
        const el = document.createElement('div');
        el.className = 'toast align-items-center text-bg-' + type + ' border-0';
        el.innerHTML = '<div class="d-flex"><div class="toast-body">'+msg+'</div>'+
            '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
        toastArea.appendChild(el);
        new bootstrap.Toast(el, {delay: 2000}).show();
        el.addEventListener('hidden.bs.toast', () => el.remove());
    }
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function initials(fn, ln){ return ((fn||'?')[0]+''+(ln||'')[0]).toUpperCase(); }

    function avatarHtml(p){
        if (p.person_photo_path) {
            return '<span class="avatar"><img src="'+esc(p.person_photo_path)+'" style="width:100%;height:100%;border-radius:50%;object-fit:cover"></span>';
        }
        return '<span class="avatar">'+esc(initials(p.first_name, p.last_name))+'</span>';
    }

    function renderItem(p, assigned){
        const li = document.createElement('li');
        li.className = 'list-group-item client-item';
        li.draggable = true;
        li.dataset.id = p.id;
        li.dataset.role = p.role || '';
        li.dataset.active = p.active;

        const fullName = ((p.first_name||'') + ' ' + (p.last_name||'')).trim();
        const company  = p.company_name ? ' · ' + esc(p.company_name) : '';
        const roleBadge = p.role
            ? '<span class="badge role-badge-'+esc(p.role)+' ms-2">'+esc(p.role)+'</span>'
            : '';
        const inactive = Number(p.active) === 0
            ? '<span class="badge bg-warning text-dark ms-1">nieaktywny</span>' : '';

        li.innerHTML =
            '<div class="d-flex justify-content-between align-items-center gap-2">'+
                '<div class="d-flex align-items-center gap-2 flex-grow-1 text-truncate">'+
                    '<i class="bi bi-grip-vertical text-muted"></i>'+
                    avatarHtml(p)+
                    '<div class="text-truncate">'+
                        '<div class="text-truncate"><strong>'+esc(fullName)+'</strong>'+roleBadge+inactive+'</div>'+
                        '<small class="text-muted text-truncate d-block">'+esc(p.email||'')+company+'</small>'+
                    '</div>'+
                '</div>'+
                '<div class="btn-group btn-group-sm">'+
                    '<button type="button" class="btn btn-outline-secondary" data-action="details" title="Szczegóły">'+
                        '<i class="bi bi-info-circle"></i></button>'+
                    '<button type="button" class="btn '+
                        (assigned ? 'btn-outline-danger" data-action="remove"' : 'btn-outline-primary" data-action="add"')+
                        '>'+ (assigned ? '<i class="bi bi-x-lg"></i>' : '<i class="bi bi-plus-lg"></i>')+'</button>'+
                '</div>'+
            '</div>';

        li.querySelector('[data-action="details"]').onclick = () => openPersonDetails(p.id);
        const mainBtn = li.querySelector('[data-action="add"], [data-action="remove"]');
        mainBtn.onclick = () => assigned ? removeClient(p.id) : assignClient(p);
        return li;
    }

    function updateCounters(){
        document.getElementById('count-assigned').textContent  = assignedList.children.length;
        document.getElementById('count-available').textContent = availableList.children.length;
    }

    function applyFilters(){
        const role = document.querySelector('#role-filter input:checked').value;
        const onlyActive = onlyActiveCbx.checked;
        availableList.innerHTML = '';
        fullAvailable
            .filter(p => !role || p.role === role)
            .filter(p => !onlyActive || Number(p.active) === 1)
            .forEach(p => availableList.appendChild(renderItem(p, false)));
        attachDnDTo(availableList);
        updateCounters();
    }

    async function loadData(){
        const res = await fetch('_get_training_clients.php?training_id=' + trainingId);
        const data = await res.json();
        if (!data.success) { showToast(data.message || 'Błąd', 'danger'); return; }

        assignedList.innerHTML = '';
        data.assigned.forEach(p => assignedList.appendChild(renderItem(p, true)));
        fullAvailable = data.available;
        applyFilters();
        attachDnDTo(assignedList);
    }

    async function assignClient(p){
        const res = await fetch('_assign_training_client.php', {
            method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body: 'training_id=' + trainingId + '&person_id=' + p.id
        });
        const data = await res.json();
        data.success ? (showToast(data.message || 'Dodano'), loadData()) : showToast(data.message || 'Błąd', 'danger');
    }
    async function removeClient(personId){
        const res = await fetch('_remove_training_client.php', {
            method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'},
            body: 'training_id=' + trainingId + '&person_id=' + personId
        });
        const data = await res.json();
        data.success ? (showToast(data.message || 'Usunięto'), loadData()) : showToast(data.message || 'Błąd', 'danger');
    }

    function attachDnDTo(list){
        list.querySelectorAll('.client-item').forEach(item => {
            item.addEventListener('dragstart', e => {
                item.classList.add('dragging');
                e.dataTransfer.setData('text/plain', item.dataset.id);
                e.dataTransfer.setData('source-list', item.parentElement.id);
            });
            item.addEventListener('dragend', () => item.classList.remove('dragging'));
        });
        list.addEventListener('dragover', e => { e.preventDefault(); list.classList.add('drag-over'); });
        list.addEventListener('dragleave', () => list.classList.remove('drag-over'));
        list.addEventListener('drop', e => {
            e.preventDefault(); list.classList.remove('drag-over');
            const id = e.dataTransfer.getData('text/plain');
            const src = e.dataTransfer.getData('source-list');
            if (src === list.id) return;
            if (list.id === 'assigned-list' && src === 'available-list') assignClient({id: id});
            else if (list.id === 'available-list' && src === 'assigned-list') removeClient(id);
        });
    }

    // --- Поиск с автокомплитом ---
    let searchTimer;
    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const q = searchInput.value.trim();
        if (q.length < 2) { acBox.style.display = 'none'; acBox.innerHTML = ''; return; }
        searchTimer = setTimeout(async () => {
            const res = await fetch('_search_people.php?q=' + encodeURIComponent(q) + '&training_id=' + trainingId);
            const data = await res.json();
            if (!data.success) return;
            acBox.innerHTML = '';
            if (!data.results.length){
                acBox.innerHTML = '<div class="list-group-item text-muted">Brak wyników</div>';
            } else {
                data.results.forEach(p => {
                    const full = ((p.first_name||'')+' '+(p.last_name||'')).trim();
                    const a = document.createElement('a');
                    a.href = '#';
                    a.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';
                    a.innerHTML =
                        '<span><strong>'+esc(full)+'</strong>'+
                            (p.company_name ? ' <small class="text-muted">'+esc(p.company_name)+'</small>' : '')+
                            (p.role ? ' <span class="badge role-badge-'+esc(p.role)+'">'+esc(p.role)+'</span>' : '')+
                        '</span>'+
                        (p.assigned
                            ? '<span class="badge bg-success">przypisany</span>'
                            : '<span class="badge bg-primary">dodaj</span>');
                    a.onclick = (ev) => {
                        ev.preventDefault();
                        if (!p.assigned) assignClient(p);
                        acBox.style.display = 'none';
                        searchInput.value = '';
                    };
                    acBox.appendChild(a);
                });
            }
            acBox.style.display = 'block';
        }, 250);
    });
    document.addEventListener('click', e => {
        if (!acBox.contains(e.target) && e.target !== searchInput) acBox.style.display = 'none';
    });

    // --- Фильтры ---
    roleRadios.forEach(r => r.addEventListener('change', applyFilters));
    onlyActiveCbx.addEventListener('change', applyFilters);

    // --- Модал деталей (вызов существующего _get_person_details.php) ---
    async function openPersonDetails(personId){
        const modal = new bootstrap.Modal(document.getElementById('personModal'));
        const body  = document.getElementById('person-modal-body');
        body.innerHTML = '<div class="text-center"><div class="spinner-border"></div></div>';
        modal.show();
        try {
            const res = await fetch('_get_person_details.php?id=' + personId);
            const d   = await res.json();
            if (d.error) { body.innerHTML = '<div class="alert alert-danger">'+esc(d.error)+'</div>'; return; }
            const p = d.person || {};
            const fn = ((p.first_name||'')+' '+(p.last_name||'')).trim();
            body.innerHTML =
                '<div class="row g-3">'+
                    '<div class="col-md-4 text-center">'+
                        (p.person_photo_path
                            ? '<img src="'+esc(p.person_photo_path)+'" class="img-fluid rounded">'
                            : '<div class="avatar" style="width:120px;height:120px;margin:auto;font-size:2rem;">'+esc(initials(p.first_name,p.last_name))+'</div>')+
                    '</div>'+
                    '<div class="col-md-8">'+
                        '<h4>'+esc(fn)+' <span class="badge role-badge-'+esc(p.role)+'">'+esc(p.role||'')+'</span></h4>'+
                        '<p class="mb-1"><i class="bi bi-envelope"></i> '+esc(p.email||'—')+'</p>'+
                        '<p class="mb-1"><i class="bi bi-telephone"></i> '+esc(p.phone||'—')+'</p>'+
                        '<p class="mb-1"><i class="bi bi-building"></i> '+esc(p.company_name||'—')+
                            (p.nip ? ' <small class="text-muted">NIP: '+esc(p.nip)+'</small>' : '')+'</p>'+
                        '<p class="mb-1"><i class="bi bi-briefcase"></i> '+esc(p.industry||'—')+'</p>'+
                        (p.business_description
                            ? '<hr><p class="text-muted">'+esc(p.business_description)+'</p>' : '')+
                    '</div>'+
                '</div>';
        } catch(e){
            body.innerHTML = '<div class="alert alert-danger">Błąd: '+esc(e.message)+'</div>';
        }
    }

    loadData();
})();
</script>
<?php endif; ?>

<?php include '_footer.php'; ?>