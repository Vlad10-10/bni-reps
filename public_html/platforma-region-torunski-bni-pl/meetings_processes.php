<?php
require_once 'WorkflowEngine.php';
require_once 'lib/i18n.php';


$engine = new WorkflowEngine();
$pdo = db();

// Fetch future meetings
$today = date('Y-m-d H:i:s');
$stmt_meetings = $pdo->prepare("
    SELECT m.id as meeting_id, m.meeting_datetime, m.bni_group_id as group_id, bg.name as group_name
    FROM meetings m
    JOIN bni_groups bg ON m.bni_group_id = bg.id
    WHERE m.meeting_datetime >= :today
    ORDER BY m.meeting_datetime ASC
");
$stmt_meetings->execute(['today' => $today]);
$meetings = $stmt_meetings->fetchAll(\PDO::FETCH_ASSOC);

// Fetch meeting process definitions
$stmt_defs = $pdo->prepare("SELECT * FROM process_definitions WHERE is_active = 1 AND is_latest = 1 AND subject_scope = 'meeting' ORDER BY sort_order, name");
$stmt_defs->execute();
$definitions = $stmt_defs->fetchAll(\PDO::FETCH_ASSOC);

?>
<?php include '_header.php'; ?>
<?php include '_navbar.php'; ?>

<div class="container-fluid">
    <div class="row">
        <?php include '_sidebar.php'; ?>

        <main id="main-content" class="col-md-9 col-lg-10 px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">Procesy spotkań</h1>
            </div>

            <div class="table-responsive mt-3">
                <table class="table table-striped table-hover table-bordered align-middle matrix-table">
                    <thead class="table-light">
                        <tr>
                            <th>Spotkanie</th>
                            <?php foreach ($definitions as $def): ?>
                                <th class="text-center"><?= htmlspecialchars($def['name']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($meetings)): ?>
                            <tr><td colspan="<?= count($definitions) + 1 ?>" class="text-center">Brak przyszłych spotkań w bazie.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($meetings as $meeting): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($meeting['group_name']) ?></strong><br>
                                    <small class="text-muted"><?= date('d.m.Y H:i', strtotime($meeting['meeting_datetime'])) ?></small>
                                </td>
                                <?php foreach ($definitions as $def): ?>
                                    <?php
                                        // Let's get instance state
                                        $instance = $engine->getActiveInstanceForSubject($def['code'], 'meeting', $meeting['meeting_id']);
                                        $cellColor = '';
                                        $cellText = 'Rozwiń';
                                        $hasInstance = false;
                                        if ($instance) {
                                            $hasInstance = true;
                                            // For simplicity just map status or display button
                                            $cellText = $instance['current_status'];
                                            if (in_array($instance['current_status'], ['completed','positive'])) {
                                                $cellColor = 'background-color: #d1e7dd;';
                                            } else if ($instance['current_status'] == 'in_progress') {
                                                $cellColor = 'background-color: #fff3cd;';
                                            }
                                        }
                                        ?>
                                        <td class="text-center p-2" style="<?= $cellColor ?>">
                                            <?php if ($hasInstance): ?>
                                                <button type="button" class="btn btn-sm btn-outline-secondary w-100" 
                                                        onclick="openInstanceModal('meeting', <?= $meeting['meeting_id'] ?>, '<?= htmlspecialchars($def['code']) ?>')">
                                                    <?= htmlspecialchars($cellText) ?>
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-sm btn-outline-primary w-100" 
                                                        onclick="openAttendanceModal(<?= $meeting['meeting_id'] ?>, '<?= addslashes($meeting['meeting_datetime']) ?>', <?= (int)$meeting['group_id'] ?? 'null' ?>, '<?= htmlspecialchars(addslashes($meeting['group_name'])) ?>')">
                                                    <?= htmlspecialchars($cellText) ?>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        </main>
    </div>
</div>

<script>
function openInstanceModal(subjectType, subjectId, processCode) {
    const modal = new bootstrap.Modal(document.getElementById('instanceModal'));
    const modalBody = document.getElementById('instanceModalBody');
    const modalTitle = document.getElementById('instanceModalLabel');

    modalBody.innerHTML = '<div class="text-center"><div class="spinner-border" role="status"><span class="visually-hidden">Loading...</span></div></div>';
    modalTitle.textContent = 'Ładowanie...';
    modal.show();

    fetch(`_get_instance_details.php?subject_type=${subjectType}&subject_id=${subjectId}&process_code=${processCode}`)
        .then(response => {
            if (!response.ok) throw new Error('Network response was not ok');
            return response.text();
        })
        .then(html => {
            modalBody.innerHTML = html;
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = html;
            const titleEl = tempDiv.querySelector('#instance-modal-title');
            if (titleEl) {
                modalTitle.textContent = titleEl.textContent;
            } else {
                modalTitle.textContent = 'Szczegóły procesu';
            }
            bindModalEvents();
        })
        .catch(error => {
            console.error('Error fetching details:', error);
            modalBody.innerHTML = '<div class="alert alert-danger">Błąd podczas pobierania szczegółów.</div>';
        });
}
</script>

<?php include '_footer.php'; ?>

<!-- Attendance & PDF Modal -->
<div class="modal fade" id="attendanceModal" tabindex="-1" aria-labelledby="attendanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="attendanceModalLabel">Attendance</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="attendanceModalBody">
                <!-- Filled dynamically -->
            </div>
            <div class="modal-footer">
                <input type="file" id="attendancePdf" accept="application/pdf" class="form-control-file me-auto" />
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" id="saveAttendanceBtn" class="btn btn-primary">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
async function openAttendanceModal(meetingId, meetingDatetime, groupId, groupName) {
    const modalEl = document.getElementById('attendanceModal');
    const modal = new bootstrap.Modal(modalEl);
    const body = document.getElementById('attendanceModalBody');
    document.getElementById('attendanceModalLabel').textContent = `Attendance — ${groupName} — ${new Date(meetingDatetime.replace(' ', 'T')).toLocaleString()}`;
    body.innerHTML = '<div class="text-center py-4"><div class="spinner-border" role="status"></div></div>';
    modal.show();

    try {
        // Fetch group members
        const membersResp = await fetch(`_get_group_members.php?group_id=${encodeURIComponent(groupId)}`);
        const membersData = await membersResp.json();

        // Fetch existing attendance for this meeting (by datetime)
    const attendanceResp = await fetch(`_get_meeting_attendance.php?group_id=${encodeURIComponent(groupId)}&meeting_datetime=${encodeURIComponent(meetingDatetime)}`);
        const attendanceJson = await attendanceResp.json();
        const attendanceMap = (attendanceJson && attendanceJson.attendance) ? attendanceJson.attendance : {};

        // Build checklist: show guests first, then members.
        const container = document.createElement('div');
        container.className = 'list-group';

        // Split guests vs members. Include only guests who declared presence (presence_confirm == yes).
        const guests = [];
        const members = [];
        membersData.forEach(m => {
            const role = (m.role || '').toLowerCase();
            const presence = (m.presence_confirm || '').toString().toLowerCase();
            if (role === 'guest') {
                if (presence === 'yes' || presence === '1' || presence === 'tak') {
                    guests.push(m);
                }
            } else {
                members.push(m);
            }
        });

        const ordered = guests.concat(members);

        ordered.forEach(member => {
            const item = document.createElement('div');
            item.className = 'd-flex align-items-center justify-content-between list-group-item';
            const left = document.createElement('div');
            left.className = 'd-flex align-items-center gap-3';
            const name = document.createElement('div');
            name.textContent = member.first_name + ' ' + member.last_name;
            left.appendChild(name);

            // If guest, show presence declaration label (Deklaracja obecności) — only visible for guests
            // For guests we only include them here if they declared presence (handled above). No editable presence select is shown.

            const select = document.createElement('select');
            select.className = 'form-select form-select-sm w-auto';
            select.dataset.personId = member.id;

            // Build options — guests should not have 'Zastępca'
            const statusLabels = {
                'present': 'Obecny',
                'absent': 'Nieobecny'
            };
            if ((member.role || '').toLowerCase() !== 'guest') {
                statusLabels['substitute'] = 'Zastępca';
            }

            Object.keys(statusLabels).forEach(opt => {
                const o = document.createElement('option');
                o.value = opt;
                o.textContent = statusLabels[opt];
                select.appendChild(o);
            });

            const existing = attendanceMap[member.id];
            if (existing && existing.attendance_status) select.value = existing.attendance_status;
            else select.value = (member.bni_group_id == groupId) ? 'present' : 'present';

            item.appendChild(left);
            item.appendChild(select);
            container.appendChild(item);
        });

        body.innerHTML = '';
        body.appendChild(container);

        // Attach save handler
        const saveBtn = document.getElementById('saveAttendanceBtn');
        saveBtn.onclick = async function() {
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';

            // If a PDF is selected, upload it first
            const pdfInput = document.getElementById('attendancePdf');
            let pdfResult = null;
            if (pdfInput.files && pdfInput.files[0]) {
                const fd = new FormData();
                fd.append('meeting_id', meetingId);
                fd.append('meeting_pdf', pdfInput.files[0]);
                try {
                    const upResp = await fetch('_upload_meeting_pdf.php', { method: 'POST', body: fd });
                    const upJson = await upResp.json();
                    if (upJson.success) pdfResult = upJson.path;
                    else console.warn('PDF upload failed', upJson);
                } catch (e) { console.error('PDF upload error', e); }
            }

            // Gather attendance and POST per-person
            // Gather attendance and POST per-person
            const selects = container.querySelectorAll('select[data-person-id]');
            const promises = [];
            selects.forEach(s => {
                const personId = s.dataset.personId;
                const status = s.value;
                const form = new FormData();
                form.append('person_id', personId);
                form.append('bni_group_id', groupId);
                form.append('meeting_datetime', meetingDatetime);
                form.append('attendance_status', status);
                promises.push(fetch('_update_meeting_attendance.php', { method: 'POST', body: form }).then(r => r.json()));
            });

            try {
                await Promise.all(promises);
                // Optionally show link to uploaded PDF
                if (pdfResult) {
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-success mt-2';
                    alert.innerHTML = `PDF uploaded: <a href="${pdfResult}" target="_blank">Open PDF</a>`;
                    body.prepend(alert);
                }
                saveBtn.textContent = 'Saved';
                setTimeout(() => { saveBtn.disabled = false; saveBtn.textContent = 'Save';  }, 900);
            } catch (e) {
                console.error('Error saving attendance', e);
                alert('Error while saving attendance. See console.');
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save';
            }
        };

    } catch (err) {
        console.error('Error loading attendance modal data', err);
        body.innerHTML = '<div class="alert alert-danger">Błąd при загрузке списка участников.</div>';
    }
}
</script>
