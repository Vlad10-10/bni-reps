<?php
require_once 'WorkflowEngine.php';
$workflowEngine = new WorkflowEngine();

$searchTerm = $_GET['search'] ?? null;
$groupId = isset($_GET['group_id']) && $_GET['group_id'] !== '' ? (int)$_GET['group_id'] : null;
$activeProcessId = isset($_GET['active_process_id']) && $_GET['active_process_id'] !== '' ? (int)$_GET['active_process_id'] : null;

// Handle toggling of the active process filter
if (isset($_GET['active_process_id']) && $_GET['active_process_id'] == @$_SESSION['last_active_process_id']) {
    unset($_GET['active_process_id']);
    $activeProcessId = null;
    $redirectUrl = "index.php";
    $queryParams = [];
    if ($groupId) {
        $queryParams['group_id'] = $groupId;
    }
    if ($searchTerm) {
        $queryParams['search'] = $searchTerm;
    }
    if (!empty($queryParams)) {
        $redirectUrl .= "?" . http_build_query($queryParams);
    }
    header("Location: " . $redirectUrl);
    exit;
}
$_SESSION['last_active_process_id'] = $activeProcessId;

$meetingFilterGroupId = isset($_GET['meeting_filter_group_id']) && $_GET['meeting_filter_group_id'] !== '' ? (int)$_GET['meeting_filter_group_id'] : null;
$meetingFilterDatetime = $_GET['meeting_filter_datetime'] ?? null;
$event_type_id = $_GET['event_type_id'] ?? null;

// Support timestamp-based filter to avoid issues with space-encoded datetimes in URLs.
if (isset($_GET['meeting_filter_ts']) && is_numeric($_GET['meeting_filter_ts'])) {
    // Convert UNIX timestamp (seconds) to DB datetime format
    $ts = (int)$_GET['meeting_filter_ts'];
    $meetingFilterDatetime = date('Y-m-d H:i:s', $ts);
}

// Handle toggling of the active meeting filter
if (
    $meetingFilterGroupId && $meetingFilterDatetime &&
    $meetingFilterGroupId == ($_SESSION['last_meeting_filter_group_id'] ?? null) &&
    $meetingFilterDatetime == ($_SESSION['last_meeting_filter_datetime'] ?? null)
) {

    unset($_GET['meeting_filter_group_id']);
    unset($_GET['meeting_filter_datetime']);
    $redirectUrl = "index.php";
    // Re-build the query string without the meeting filter parameters
    $queryParams = $_GET;
    if (!empty($queryParams)) {
        $redirectUrl .= "?" . http_build_query($queryParams);
    }
    header("Location: " . $redirectUrl);
    exit;
}
$_SESSION['last_meeting_filter_group_id'] = $meetingFilterGroupId;
$_SESSION['last_meeting_filter_datetime'] = $meetingFilterDatetime;


$matrixData = $workflowEngine->getDashboardMatrix($searchTerm, $groupId, $activeProcessId, $meetingFilterGroupId, $meetingFilterDatetime);
$people = $matrixData['people'];
$processes = $matrixData['definitions'];
$instances = $matrixData['instances'];
$spotkania_cols = $matrixData['spotkania_cols'];
$bni_groups = $matrixData['bni_groups'];
$all_functions = $matrixData['all_functions'];


$status_colors = [
    'none' => 'secondary',
    'absent' => 'danger',
    'substitute' => 'warning',
    'present' => 'success',
    'wybierz'  => 'secondary',
    'waiting' => 'info',
    'active' => 'secondary',
];


?>
<?php include '_header.php'; ?>
<?php include '_navbar.php'; ?>

<div class="container-fluid">
    <div class="row">
        <?php include '_sidebar.php'; ?>
        <main id="main-content" class="col-md-9 col-lg-10 px-md-4">

            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
                    <?= $_SESSION['success_message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                    <?= $_SESSION['error_message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><?= t('dashboard.title', 'Pulpit nawigacyjny') ?></h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2" id="bulk-actions-group" style="display: none;">
                        <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= t('dashboard.bulk_actions', 'Akcje zbiorcze') ?>
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#bulkStatusModal"><?= t('dashboard.bulk_status_update', 'Zbiorcza aktualizacja statusu') ?></a></li>
                            <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#bulkEventModal"><?= t('dashboard.bulk_add_event', 'Zbiorcze dodawanie zdarzenia') ?></a></li>
                            <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#bulkInitModal"><?= t('dashboard.bulk_init_instances', 'Zbiorcza inicjalizacja instancji') ?></a></li>
                            <li>
                                <hr class="dropdown-divider">
                            </li>
                            <li><a class="dropdown-item" href="#" id="bulkPrintBadge"><?= t('dashboard.bulk_print_badge', 'Drukuj identyfikatory') ?></a></li>
                            <li><a class="dropdown-item" href="#" id="bulkPrintAttendance"><?= t('dashboard.bulk_print_attendance', 'Drukuj listę obecności') ?></a></li>
                        </ul>
                    </div>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#createPersonModal">
                        <?= t('dashboard.create_person', 'Dodaj osobę') ?>
                    </button>
                </div>
            </div>

            <?php
            // Define process groups
            // Show all processes from the DB directly.
            $inne_procesy_cols = array_filter($processes, function ($p) {
                return $p['code'] !== 'meeting_preparation';
            });


            ?>

            <div class="mb-3">
                <label class="form-label"><?= t('dashboard.filter_by_group', 'Filtruj wg grupy:') ?></label>
                <div class="btn-group" role="group" aria-label="Group Filter">
                    <a href="index.php?<?= http_build_query(array_merge($_GET, ['group_id' => ''])) ?>" class="btn btn-outline-primary <?= !$groupId ? 'active-filter' : '' ?>"><?= t('dashboard.all_groups', 'Wszystkie grupy') ?></a>
                    <?php foreach ($bni_groups as $group): ?>
                        <a href="index.php?<?= http_build_query(array_merge($_GET, ['group_id' => $group['id']])) ?>" class="btn btn-outline-primary <?= ($groupId == $group['id']) ? 'active-filter' : '' ?>">
                            <?= htmlspecialchars($group['name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm">
                    <thead class="table-light">
                        <tr class="text-center">
                            <th rowspan="2" class="align-middle"><input type="checkbox" id="selectAll"></th>
                            <th rowspan="2" class="align-middle"><?= t('dashboard.person', 'Osoba') ?></th>
                            <?php
                            $mp_def = null;
                            if (!empty($processed) && is_array($processed)) {
                                foreach ($processed as $def) {
                                    if ($def['code'] === 'meeting_preparation') {
                                        $mp_def = $def;
                                        break;
                                    }
                                }
                            }
                            ?>
                            <?php if (!empty($spotkania_cols)): ?>
                                <th colspan="<?= count($spotkania_cols) ?>"><?= t('dashboard.meetings', 'Spotkania') ?></th>
                            <?php endif; ?>
                            <?php if (!empty($inne_procesy_cols)): ?>
                                <th colspan="<?= count($inne_procesy_cols) ?>"><?= t('dashboard.other_processes', 'Inne procesy') ?></th>
                            <?php endif; ?>
                        </tr>
                        <tr class="text-center">
                            <?php foreach ($spotkania_cols as $col):
                                $isMeetingFilterActive = ($meetingFilterGroupId == $col['group_id'] && $meetingFilterDatetime == ($col['meetings'][0]['datetime'] ?? null));
                            ?>
                                <th data-group-id="<?= $col['group_id'] ?>" data-meetings='<?= json_encode($col['meetings'] ?? []) ?>' class="<?= $isMeetingFilterActive ? 'active-filter' : '' ?>">
                                    <a href="#" class="text-decoration-none text-dark meeting-filter-link">
                                        <div class="d-flex justify-content-center align-items-center">
                                            <button class="btn btn-sm btn-outline-secondary meeting-nav-btn meeting-prev-btn"><i class="bi bi-chevron-left"></i></button>
                                            <div class="mx-2 text-center">
                                                <?= htmlspecialchars($col['group_name']) ?><br>
                                                <small class="meeting-date"></small>
                                                <?php if ($mp_def): ?>
                                                    <div class="mt-1 meeting-process-container" style="display:none;">
                                                        <span class="badge rounded-circle bg-secondary process-dot meeting-process-dot"
                                                            style="width: 15px; height: 15px; display: inline-block; cursor: pointer;"
                                                            data-bs-toggle="modal" data-bs-target="#instanceModal"
                                                            data-process-id="<?= $mp_def['id'] ?>"
                                                            data-subject-type="meeting"
                                                            data-subject-id=""
                                                            title="Przygotowanie spotkania"></span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <button class="btn btn-sm btn-outline-secondary meeting-nav-btn meeting-next-btn"><i class="bi bi-chevron-right"></i></button>
                                        </div>
                                    </a>
                                </th>
                            <?php endforeach; ?>
                            <?php foreach ($inne_procesy_cols as $col): ?>
                                <?php
                                $filterParams = $_GET;
                                $filterParams['active_process_id'] = $col['id'];
                                $link = 'index.php?' . http_build_query($filterParams);
                                $isActive = $activeProcessId == $col['id'];
                                ?>
                                <th class="<?= $isActive ? 'active-filter' : '' ?>">
                                    <a href="<?= $link ?>" class="text-decoration-none text-dark"><?= htmlspecialchars($col['name']) ?></a>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($people as $person): ?>
                            <tr data-group-id="<?= $person['bni_group_id'] ?>">
                                <td class="text-center align-middle"><input type="checkbox" class="person-checkbox" name="person_ids[]" value="<?= $person['id'] ?>"></td>
                                <td class="person-cell">
                                    <div class="person-main">
                                        <div class="person-name"><?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?></div>
                                        <div class="person-details">
                                            <span class="d-block"><?= htmlspecialchars($person['company_name'] ?? '') ?></span>
                                            <span class="d-block"><?= htmlspecialchars($person['industry'] ?? '') ?></span>

                                            <?php
                                            $personRole = $person['role'];
                                            switch ($personRole) {
                                                case ("admin"):
                                                    echo "<span>Admin</span>";
                                                    break;
                                                case ("member"):
                                                    echo "<span>Członek</span>";
                                                    break;
                                                case ("guest"):
                                                    echo "<span>Gość</span>";
                                                    break;
                                                case ("team_member"):
                                                    echo "<span>Pracownik Biura</span>";
                                                    break;
                                            };
                                            ?>
                                            <?php if ($person['role'] === 'member' && !empty($person['bni_group_name'])): ?>
                                                <span class="person-group">, Grupa: <?= htmlspecialchars($person['bni_group_name']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="person-actions">
                                        <div class="status-dots">
                                            <?php if ($person['role'] === 'member'): ?>
                                                <span class="status-dot <?= !empty($person['gains_sheet_path']) ? 'bg-success' : 'bg-danger' ?>" title="GAINS Sheet"></span>
                                                <span class="status-dot <?= !empty($person['top_wanted_contacts_path']) ? 'bg-success' : 'bg-danger' ?>" title="Top Wanted Contacts"></span>
                                                <span class="status-dot <?= !empty($person['top_owned_contacts_path']) ? 'bg-success' : 'bg-danger' ?>" title="Top Owned Contacts"></span>
                                            <?php endif; ?>
                                        </div>
                                        <button class="btn btn-sm btn-secondary edit-btn" data-bs-toggle="modal" data-bs-target="#editPersonModal"
                                            data-person-id="<?= $person['id'] ?>"
                                            data-person-name="<?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?>">
                                            Edytuj
                                        </button>
                                    </div>
                                </td>

                                <?php // Spotkania Columns 
                                ?>

                                <?php foreach ($spotkania_cols as $col): ?>
                                    <td class="text-center align-middle meeting-cell" data-group-id="<?= $col['group_id'] ?>">
                                        <?php
                                        $meeting_datetime = $col['meetings'][0]['datetime'] ?? '';
                                        $details = $workflowEngine->getMeetingDetails($person['id'], $col['group_id'], $meeting_datetime);

                                        $isGuest = ($person['role'] === 'guest');

                                        if (isset($details['attendance_status']) && !empty($details['attendance_status'])) {
                                            $status = $details['attendance_status'];
                                            $presenceConfirmed = ($details['presence_confirm'] ?? '') === 'yes';

                                            // Dla nie-gości nie może być statusu 'waiting' – zamieniamy na 'wybierz'
                                            if ($status === 'waiting' && !$isGuest) {
                                                $status = 'wybierz';
                                            }
                                        } else {
                                            $isOwnColumn = ($person['bni_group_id'] == $col['group_id']);
                                            $hasNoGroup = empty($person['bni_group_id']);
                                            $presenceConfirmed = (($person['presence_confirm'] ?? '') === 'yes');

                                            $canAttend = $isGuest || $isOwnColumn || $hasNoGroup;

                                            if ($canAttend) {
                                                // Tylko gość może mieć 'waiting', pozostali dostają 'wybierz'
                                                $status = ($presenceConfirmed) ? 'waiting' : 'wybierz';
                                            } else {
                                                $status = 'none';
                                            }
                                        }

                                        // Kolor kropki
                                        if ($status === 'waiting' && $presenceConfirmed && $isGuest) {
                                            $color = 'success'; // zielony dla gościa z potwierdzeniem
                                        } else {
                                            $color = $status_colors[$status] ?? 'secondary';
                                        }
                                        ?>
                                        <span class="badge rounded-circle bg-<?= $color ?> meeting-dot"
                                            style="width: 20px; height: 20px; display: inline-block; cursor: pointer;"
                                            data-person-id="<?= $person['id'] ?>"
                                            data-person-name="<?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?>"
                                            data-bni-group-id="<?= $col['group_id'] ?>"
                                            data-person-bni-group-id="<?= $person['bni_group_id'] ?? '' ?>"
                                            data-person-role="<?= htmlspecialchars($person['role']) ?>"
                                            data-person-presence="<?= htmlspecialchars($presenceConfirmed ? 'yes' : '') ?>"
                                            data-meeting-datetime="<?= $meeting_datetime ?>"
                                            data-current-status="<?= $status ?>"
                                            title="Status: <?= ucfirst($status) ?>"></span>
                                    </td>
                                <?php endforeach; ?>


                                <?php // Inne Procesy Columns 
                                foreach ($inne_procesy_cols as $process):
                                    $instance = $instances[$person['id']][$process['id']] ?? null;
                                    $status = $instance ? $instance['computed_status'] : 'none';
                                    $color = $status_colors[$status] ?? 'secondary';
                                    $lastActivity = $instance && $instance['last_activity_at'] ? date('d/m/y', strtotime($instance['last_activity_at'])) : '';
                                    $spanTitle = ucfirst($status);

                                    // Sprawdź czy to proces "Obsługa gościa"
                                    $processName = trim($process['name'] ?? '');
                                    $isGuestProcess = ($processName === 'Obsługa gościa');
                                    $isGuest = ($person['role'] === 'guest');

                                    // NIEAKTYWNA kropka TYLKO gdy: proces = "Obsługa gościa" ORAZ osoba NIE jest gościem
                                    // WSZYSTKIE inne procesy są ZAWSZE aktywne dla wszystkich
                                    $isClickable = true; // domyślnie aktywne
                                    $inactiveStyle = '';

                                    if ($isGuestProcess && !$isGuest) {
                                        // TYLKO ten przypadek: "Obsługa gościa" + nie-gość = nieaktywne
                                        $color = 'white';
                                        $inactiveStyle = 'opacity: 0; pointer-events: none; cursor: default; border: none;';
                                        $isClickable = false;
                                    }
                                ?>
                                    <?php if ($isClickable): ?>
                                        <td class="text-center align-middle" data-bs-toggle="modal" data-bs-target="#instanceModal" data-subject-type="person" data-subject-id="<?= $person['id'] ?>" data-person-id="<?= $person['id'] ?>" data-process-id="<?= $process['id'] ?>">
                                            <span class="badge rounded-circle bg-<?= $color ?>" style="width: 20px; height: 20px; display: inline-block;" title="<?= $spanTitle ?>">&nbsp;</span>
                                            <small class="text-muted d-block"><?= $lastActivity ?></small>
                                        </td>
                                    <?php else: ?>
                                        <td class="text-center align-middle" style="pointer-events: none;">
                                            <span class="badge rounded-circle bg-<?= $color ?>" style="width: 20px; height: 20px; display: inline-block; <?= $inactiveStyle ?>"></span>
                                            <small class="text-muted d-block" style="<?= $inactiveStyle ?>"></small>
                                        </td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
</div>

<!-- Edit Person Modal -->
<div class="modal fade" id="editPersonModal" tabindex="-1" aria-labelledby="editPersonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form id="editPersonForm" action="_update_person.php" method="post" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="editPersonModalLabel"><?= t('modal.edit_person', 'Edytuj osobę') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="editPersonId">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="editFirstName" class="form-label"><?= t('form.first_name', 'Imię') ?></label>
                                <input type="text" class="form-control" id="editFirstName" name="first_name" required>
                            </div>
                            <div class="mb-3">
                                <label for="editLastName" class="form-label"><?= t('form.last_name', 'Nazwisko') ?></label>
                                <input type="text" class="form-control" id="editLastName" name="last_name" required>
                            </div>
                            <div class="mb-3">
                                <label for="editPhone" class="form-label"><?= t('form.phone', 'Numer telefonu') ?></label>
                                <input type="text" class="form-control" id="editPhone" name="phone">
                            </div>
                            <div class="mb-3">
                                <label for="editEmail" class="form-label"><?= t('form.email', 'Email (login)') ?></label>
                                <input type="email" class="form-control" id="editEmail" name="email">
                            </div>
                            <div class="mb-3">
                                <label for="editPassword" class="form-label"><?= t('form.new_password', 'Nowe hasło') ?></label>
                                <input type="password" class="form-control" id="editPassword" name="password">
                                <small class="form-text text-muted">Pozostaw puste, jeśli nie chcesz zmieniać hasła.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="editRole" class="form-label"><?= t('form.role', 'Rola') ?></label>
                                <select class="form-select" id="editRole" name="role" required>
                                    <option value="admin">Admin</option>
                                    <option value="member">Członek</option>
                                    <option value="guest">Gość</option>
                                    <option value="team_member">Pracownik Biura</option>
                                </select>
                            </div>
                            <div class="mb-3" id="edit-group-selection-div" style="display: none;">
                                <label for="editBniGroup" class="form-label"><?= t('form.group', 'Grupa') ?></label>
                                <select class="form-select" id="editBniGroup" name="bni_group_id">
                                    <option value="">Wybierz grupę...</option>
                                    <?php foreach ($bni_groups as $group): ?>
                                        <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="editRoles" class="form-label"><?= t('form.functions', 'Funkcje') ?></label>
                                <select class="form-select" id="editRoles" name="functions[]" multiple size="5">
                                    <!-- Opcje zostaną wstawione przez JavaScript -->
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="editCompanyName" class="form-label"><?= t('form.company_name', 'Nazwa firmy') ?></label>
                                <input type="text" class="form-control" id="editCompanyName" name="company_name">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="editNip" class="form-label"><?= t('form.nip', 'NIP') ?></label>
                                <input type="text" class="form-control" id="editNip" name="nip">
                            </div>
                            <div class="mb-3">
                                <label for="editIndustry" class="form-label"><?= t('form.industry', 'Branża') ?></label>
                                <input type="text" class="form-control" id="editIndustry" name="industry">
                            </div>
                            <div class="mb-3">
                                <label for="editCompanySize" class="form-label"><?= t('form.company_size', 'Wielkość firmy / Przychody') ?></label>
                                <input type="text" class="form-control" id="editCompanySize" name="company_size_revenue">
                            </div>
                            <div class="mb-3">
                                <label for="editBusinessDescription" class="form-label"><?= t('form.business_description', 'Opis działalności') ?></label>
                                <textarea class="form-control" id="editBusinessDescription" name="business_description" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="row member-only-fields" style="display: none;">
                        <hr class="mt-3">
                        <div class="col-md-12">
                            <h5>Pliki firmowe</h5>
                            <div class="mb-3" style="display: flex; flex-direction: column; align-items: flex-start; width: 100%; height: 100%;padding: 0px">
                                <label for="editCompanyLogo" class="form-label"><?= t('form.company_logo', 'Logo firmy') ?></label>
                                <div class="mt-2" style="display: flex; align-items: center; width: 100%; ;">
                                    <input class="form-control" type="file" id="editCompanyLogo" name="company_logo">
                                    <img id="editCompanyLogoPreview" alt="Logo firmy" style="max-width: 150px; max-height: 150px; display: none; border: 1px solid #ddd; border-radius: 4px; padding: 5px; justify-content: flex-end; margin-left: 26.66vw;">
                                </div>
                            </div>
                            <small id="editCompanyLogoPath" class="form-text text-muted"></small>
                        </div>
                        <div class="mb-10" style="display: flex; flex-direction: column; align-items: flex-start; width: 100%; height: 100%;">
                            <label for="editPersonPhoto" class="form-label"><?= t('form.person_photo', 'Zdjęcie osoby') ?></label>
                            <div class="mt-2" style="display: flex; align-items: center; width: 100%;">
                                <input class="form-control" type="file" id="editPersonPhoto" name="person_photo">
                                <img id="editPersonPhotoPreview" alt="Zdjęcie osoby" style="max-width: 150px; max-height: 150px; display: none; border: 1px solid #ddd; border-radius: 4px; padding: 5px; justify-content: flex-end; margin-left: 26.66vw;">
                            </div>
                            <small id="editPersonPhotoPath" class="form-text text-muted"></small>
                        </div>
                        <div class="col-md-6">
                            <h5>Dokumenty członkowskie</h5>
                            <div class="mb-3">
                                <label for="editGainsSheet" class="form-label"><?= t('form.gains_sheet', 'Arkusz GAINS') ?></label>
                                <input class="form-control" type="file" id="editGainsSheet" name="gains_sheet">
                                <small id="editGainsSheetPath" class="form-text text-muted"></small>
                            </div>
                            <div class="mb-3">
                                <label for="editTopWanted" class="form-label"><?= t('form.top_wanted', 'Lista TOP poszukiwanych kontaktów') ?></label>
                                <input class="form-control" type="file" id="editTopWanted" name="top_wanted_contacts">
                                <small id="editTopWantedPath" class="form-text text-muted"></small>
                            </div>
                            <div class="mb-3">
                                <label for="editTopOwned" class="form-label"><?= t('form.top_owned', 'Lista TOP posiadanych kontaktów') ?></label>
                                <input class="form-control" type="file" id="editTopOwned" name="top_owned_contacts">
                                <small id="editTopOwnedPath" class="form-text text-muted"></small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= t('modal.close', 'Zamknij') ?></button>
                    <button type="submit" class="btn btn-primary"><?= t('modal.save_changes', 'Zapisz zmiany') ?></button>
                    <button type="button" class="btn btn-danger ms-auto" id="deleteUserBtn" data-bs-toggle="modal" data-bs-target="#deletePersonModal">Usuń</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- <?= t('dashboard.create_person', 'Dodaj osobę') ?> Modal -->
<div class="modal fade" id="createPersonModal" tabindex="-1" aria-labelledby="createPersonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="createPersonModalLabel"><?= t('dashboard.create_person', 'Dodaj osobę') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="createPersonForm" action="_create_person.php" method="post" enctype="multipart/form-data">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="createFirstName" class="form-label"><?= t('form.first_name', 'Imię') ?> <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="createFirstName" name="first_name" required>
                            </div>
                            <div class="mb-3">
                                <label for="createLastName" class="form-label"><?= t('form.last_name', 'Nazwisko') ?> <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="createLastName" name="last_name" required>
                            </div>
                            <div class="mb-3">
                                <label for="createPhone" class="form-label"><?= t('form.phone', 'Numer telefonu') ?></label>
                                <input type="text" class="form-control" id="createPhone" name="phone">
                            </div>
                            <div class="mb-3">
                                <label for="createEmail" class="form-label"><?= t('form.email', 'Email (login)') ?> <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="createEmail" name="email" required>
                            </div>
                            <div class="mb-3">
                                <label for="createPassword" class="form-label"><?= t('form.password', 'Hasło') ?> <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" id="createPassword" name="password" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="createRole" class="form-label"><?= t('form.role', 'Rola') ?></label>
                                <select class="form-select" id="createRole" name="role" required>
                                    <option value="admin">Admin</option>
                                    <option value="member" selected>Członek</option>
                                    <option value="guest">Gość</option>
                                    <option value="team_member">Pracownik Biura</option>
                                </select>
                            </div>
                            <div class="mb-3" id="create-group-selection-div">
                                <label for="createBniGroup" class="form-label"><?= t('form.group', 'Grupa') ?></label>
                                <select class="form-select" id="createBniGroup" name="bni_group_id">
                                    <option value="">Wybierz grupę...</option>
                                    <?php foreach ($bni_groups as $group): ?>
                                        <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="createRoles" class="form-label"><?= t('form.functions', 'Funkcje') ?></label>
                                <select class="form-select" id="createRoles" name="functions[]" multiple size="5">
                                    <?php foreach ($all_functions as $function): ?>
                                        <option value="<?= $function['id'] ?>"><?= htmlspecialchars($function['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="createCompanyName" class="form-label"><?= t('form.company_name', 'Nazwa firmy') ?></label>
                                <input type="text" class="form-control" id="createCompanyName" name="company_name">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label for="createNip" class="form-label"><?= t('form.nip', 'NIP') ?></label>
                                <input type="text" class="form-control" id="createNip" name="nip">
                            </div>
                            <div class="mb-3">
                                <label for="createIndustry" class="form-label"><?= t('form.industry', 'Branża') ?></label>
                                <input type="text" class="form-control" id="createIndustry" name="industry">
                            </div>
                            <div class="mb-3">
                                <label for="createCompanySize" class="form-label"><?= t('form.company_size', 'Wielkość firmy / Przychody') ?></label>
                                <input type="text" class="form-control" id="createCompanySize" name="company_size_revenue">
                            </div>
                            <div class="mb-3">
                                <label for="createBusinessDescription" class="form-label"><?= t('form.business_description', 'Opis działalności') ?></label>
                                <textarea class="form-control" id="createBusinessDescription" name="business_description" rows="3"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="row member-only-fields" style="display: none;">
                        <hr class="mt-3">
                        <div class="col-md-6">
                            <h5>Pliki firmowe</h5>
                            <div class="mb-3">
                                <label for="createCompanyLogo" class="form-label"><?= t('form.company_logo', 'Logo firmy') ?></label>
                                <input class="form-control" type="file" id="createCompanyLogo" name="company_logo">
                            </div>
                            <div class="mb-3">
                                <label for="createPersonPhoto" class="form-label"><?= t('form.person_photo', 'Zdjęcie osoby') ?></label>
                                <input class="form-control" type="file" id="createPersonPhoto" name="person_photo">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <h5>Dokumenty członkowskie</h5>
                            <div class="mb-3">
                                <label for="createGainsSheet" class="form-label"><?= t('form.gains_sheet', 'Arkusz GAINS') ?></label>
                                <input class="form-control" type="file" id="createGainsSheet" name="gains_sheet">
                            </div>
                            <div class="mb-3">
                                <label for="createTopWanted" class="form-label"><?= t('form.top_wanted', 'Lista TOP poszukiwanych kontaktów') ?></label>
                                <input class="form-control" type="file" id="createTopWanted" name="top_wanted_contacts">
                            </div>
                            <div class="mb-3">
                                <label for="createTopOwned" class="form-label"><?= t('form.top_owned', 'Lista TOP posiadanych kontaktów') ?></label>
                                <input class="form-control" type="file" id="createTopOwned" name="top_owned_contacts">
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3"><?= t('dashboard.create_person', 'Dodaj osobę') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Delete Person Modal -->
<div class="modal fade" id="deletePersonModal" tabindex="-1" aria-labelledby="deletePersonModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deletePersonModalLabel"><?= t('modal.confirm_delete', 'Potwierdź usunięcie') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
            </div>
            <div class="modal-body">
                Czy na pewno chcesz usunąć użytkownika <strong id="personNameToDelete"></strong>? Tej operacji nie można cofnąć.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= t('modal.cancel', 'Anuluj') ?></button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Tak, usuń</button>
            </div>
        </div>
    </div>
</div>


<!-- Meeting Attendance Modal -->
<div class="modal fade" id="meetingAttendanceModal" tabindex="-1" aria-labelledby="meetingAttendanceModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="meetingAttendanceForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="meetingAttendanceModalLabel"><?= t('modal.update_attendance', 'Aktualizuj obecność') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="person_id" id="meetingPersonId">
                    <input type="hidden" name="bni_group_id" id="meetingGroupId">
                    <input type="hidden" name="meeting_datetime" id="meetingDate">
                    <p><strong>Person:</strong> <span id="meetingPersonName"></span></p>
                    <div class="mb-3" id="presenceRow">
                        <label for="presenceConfirm" class="form-label"><strong>Deklaracja obecności</strong></label>
                        <select name="presence_confirm" id="presenceConfirm" class="form-select">
                            <option value="">-- Wybierz --</option>
                            <option value="yes">Tak</option>
                            <option value="no">Nie</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="attendanceStatus" class="form-label"><?= t('form.status', 'Status') ?></label>
                        <select class="form-select" id="attendanceStatus" name="attendance_status">
                            <option value="wybierz">Wybierz</option>
                            <option value="waiting">Oczekuje</option>
                            <option value="present">Obecny</option>
                            <option value="absent">Nieobecny</option>
                            <option value="substitute">Zastępstwo</option>
                            <option value="none">Nie dotyczy</option>
                        </select>
                    </div>
                    <div class="mb-3" id="guestSurveySection" style="display: none;">
                        <label class="form-label"><?= t('form.guest_survey', 'Ankieta gościa') ?></label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="guest_survey" id="guestSurvey1" value="1">
                            <label class="form-check-label" for="guestSurvey1">1 (Chce dołączyć)</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="guest_survey" id="guestSurvey2" value="2">
                            <label class="form-check-label" for="guestSurvey2">2 (Zainteresowany, wymaga uzupełnienia)</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="guest_survey" id="guestSurvey3" value="3">
                            <label class="form-check-label" for="guestSurvey3">3 (Niezainteresowany)</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= t('modal.close', 'Zamknij') ?></button>
                    <button type="submit" class="btn btn-primary"><?= t('modal.save_changes', 'Zapisz zmiany') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>





<!-- Instance Modal -->
<div class="modal fade" id="instanceModal" tabindex="-1" aria-labelledby="instanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="instanceModalLabel"><?= t('modal.process_details', 'Szczegóły procesu') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- Content will be loaded here via AJAX -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= t('modal.close', 'Zamknij') ?></button>
            </div>
        </div>
    </div>
</div>



<!-- Bulk Modals -->
<!-- Bulk Status Update Modal -->
<div class="modal fade" id="bulkStatusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= t('dashboard.bulk_status_update', 'Zbiorcza aktualizacja statusu') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="_bulk_update_status.php" method="post">
                    <input type="hidden" name="person_ids" id="bulkStatusPersonIds">
                    <div class="mb-3">
                        <label class="form-label"><?= t('form.process', 'Proces') ?></label>
                        <select name="process_id" class="form-select" required>
                            <?php foreach ($processes as $process): ?>
                                <option value="<?= $process['id'] ?>"><?= htmlspecialchars($process['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= t('form.new_status', 'Nowy status') ?></label>
                        <select name="status" class="form-select" required>
                            <option value="none">None</option>
                            <option value="negative">Negative</option>
                            <option value="in_progress">In Progress</option>
                            <option value="positive">Positive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= t('dashboard.update_status', 'Zaktualizuj status') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Add Event Modal -->
<div class="modal fade" id="bulkEventModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= t('dashboard.bulk_add_event', 'Zbiorcze dodawanie zdarzenia') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="_bulk_add_event.php" method="post">
                    <input type="hidden" name="person_ids" id="bulkEventPersonIds">
                    <div class="mb-3">
                        <label class="form-label"><?= t('form.process', 'Proces') ?></label>
                        <select name="process_id" class="form-select" required>
                            <?php foreach ($processes as $process): ?>
                                <option value="<?= $process['id'] ?>"><?= htmlspecialchars($process['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= t('form.event_description', 'Opis zdarzenia') ?></label>
                        <textarea name="description" class="form-control" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= t('dashboard.add_event', 'Dodaj zdarzenie') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Initialize Instances Modal -->
<div class="modal fade" id="bulkInitModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= t('dashboard.bulk_init_instances', 'Zbiorcza inicjalizacja instancji') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="_bulk_init_instances.php" method="post">
                    <input type="hidden" name="person_ids" id="bulkInitPersonIds">
                    <div class="mb-3">
                        <label class="form-label"><?= t('form.process', 'Proces') ?></label> <select name="process_id" class="form-select" required>
                            <?php foreach ($processes as $process): ?>
                                <option value="<?= $process['id'] ?>"><?= htmlspecialchars($process['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <p>This will initialize this process for all selected people if it is not already initialized.</p>
                    <button type="submit" class="btn btn-primary"><?= t('dashboard.initialize', 'Inicjalizuj') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function() {

        const meetingProcesses = <?= json_encode($meeting_processes ?? []) ?>;
        if (!window.STATUS_COLORS) {
            window.STATUS_COLORS = <?= json_encode($status_colors ?? []) ?>;
        }


        const meetingModal = new bootstrap.Modal(document.getElementById('meetingAttendanceModal'));
        const meetingForm = document.getElementById('meetingAttendanceForm');
        const meetingPersonName = document.getElementById('meetingPersonName');
        const meetingPersonId = document.getElementById('meetingPersonId');
        const meetingGroupId = document.getElementById('meetingGroupId');
        const meetingDateInput = document.getElementById('meetingDate');
        const attendanceStatus = document.getElementById('attendanceStatus');
        const presenceConfirm = document.getElementById('presenceConfirm');
        const guestSurveySection = document.getElementById('guestSurveySection');
        if (!window.STATUS_COLORS) window.STATUS_COLORS = {};
        Object.assign(window.STATUS_COLORS, {
            'none': 'secondary',
            'absent': 'danger',
            'substitute': 'warning',
            'present': 'success',
            'wybierz': 'secondary',
            'waiting': 'info',
        });

        function updateDot(dot, status) {
            const role = (dot.dataset.personRole || '').toLowerCase();
            const isGuest = role === 'guest';
            let color;
            if (status === 'waiting') {
                color = isGuest ? 'success' : 'info';
            } else if (status === 'wybierz') {
                color = 'secondary';
            } else {
                color = window.STATUS_COLORS[status] || 'secondary';
            }
            dot.className = `badge rounded-circle bg-${color} meeting-dot`;
            dot.dataset.currentStatus = status;
            dot.title = `Status: ${status.charAt(0).toUpperCase() + status.slice(1)}`;
        }

        function fetchAndUpdateAllDotsForGroup(groupId, meetingDate) {
            fetch(`_get_meeting_attendance.php?group_id=${groupId}&meeting_datetime=${encodeURIComponent(meetingDate)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.querySelectorAll(`.meeting-dot[data-bni-group-id='${groupId}']`).forEach(dot => {
                            dot.dataset.meetingDatetime = meetingDate;
                            const personId = dot.dataset.personId;

                            const personBniGroupId = dot.dataset.personBniGroupId || '';
                            const personRole = dot.dataset.personRole || '';
                            const personPresence = dot.dataset.personPresence || '';
                            const isGuest = personRole.toLowerCase() === 'guest';
                            const isOwnColumn = personBniGroupId == groupId;
                            const hasNoGroup = !personBniGroupId || personBniGroupId === '' || personBniGroupId === 'null';
                            const presenceConfirmed = (personPresence === 'yes');

                            // Nowa logika statusów:
                            let defaultStatus;
                            if (isGuest || isOwnColumn || hasNoGroup) {
                                defaultStatus = presenceConfirmed ? 'waiting' : 'wybierz';
                            } else {
                                defaultStatus = 'none';
                            }

                            let status = defaultStatus;
                            if (data.attendance[personId]) {
                                status = data.attendance[personId].attendance_status;
                            }
                            updateDot(dot, status);
                        });
                    }
                });
        }

        // Event delegation for meeting dot clicks
        document.querySelector('tbody').addEventListener('click', function(event) {
            if (!event.target.classList.contains('meeting-dot')) {
                return;
            }

            const dot = event.target;
            const personId = dot.dataset.personId;
            const personName = dot.dataset.personName;
            const bniGroupId = dot.dataset.bniGroupId;
            const meetingDatetime = dot.dataset.meetingDatetime;
            const currentStatus = dot.dataset.currentStatus || 'wybierz';

            const personBniGroupId = dot.dataset.personBniGroupId || '';
            const isMember = personBniGroupId == bniGroupId;

            // Set form values
            meetingPersonId.value = personId;
            meetingPersonName.textContent = personName;
            meetingGroupId.value = bniGroupId;
            meetingDateInput.value = meetingDatetime;
            attendanceStatus.value = currentStatus;

            const presenceRow = document.getElementById('presenceRow');


            function applyPersonDetails(person, isMemberFlag) {
                const personRoleLoaded = (person.role || '').toLowerCase();
                const isGuest = personRoleLoaded === 'guest';
                const isMemberRole = personRoleLoaded === 'member';
                const hasBniGroupId = person.bni_group_id !== null &&
                    typeof person.bni_group_id !== 'undefined' &&
                    person.bni_group_id !== '';

                // === DEKLARACJA OBECNOŚCI - widoczna dla wszystkich w swojej kolumnie ===
                const presenceRow = document.getElementById('presenceRow');
                if (presenceRow) {
                    const showPresence = isGuest;
                    presenceRow.style.display = showPresence ? 'block' : 'none';
                }

                // Ustaw wartość presenceConfirm
                const presenceConfirm = document.getElementById('presenceConfirm');
                if (presenceConfirm) {
                    const pres = person.presence_confirm || '';
                    if (pres === 'yes' || pres === '1' || pres === 'tak') {
                        presenceConfirm.value = 'yes';
                    } else if (pres === 'no' || pres === '0' || pres === 'nie') {
                        presenceConfirm.value = 'no';
                    } else {
                        presenceConfirm.value = '';
                    }
                }

                // === GUEST SURVEY SECTION ===
                try {
                    guestSurveySection.style.display = isGuest ? 'block' : 'none';
                } catch (e) {
                    if (guestSurveySection) guestSurveySection.style.display = 'none';
                }

                // === ATTENDANCE STATUS OPTIONS ===
                try {
                    const attendanceStatus = document.getElementById('attendanceStatus');
                    Array.from(attendanceStatus.options).forEach(opt => {
                        if (opt.value === 'substitute') {
                            opt.hidden = isGuest;
                            opt.disabled = isGuest;
                        } else if (opt.value === 'none') {
                            // Nie dotyczy - ukryte dla gości i osób w swojej kolumnie
                            const hideNone = isGuest || isMemberFlag || !hasBniGroupId;
                            opt.hidden = hideNone;
                            opt.disabled = hideNone;
                        } else if (opt.value === 'wybierz' || opt.value === 'waiting') {
                            // Wybierz i Oczekuje - widoczne dla gości i osób w swojej kolumnie
                            const showOption = isGuest || isMemberFlag || !hasBniGroupId;
                            opt.hidden = !showOption;
                            opt.disabled = !showOption;
                        }
                    });
                } catch (e) {
                    console.warn(e);
                }
            }

            fetch(`_get_person_details.php?id=${encodeURIComponent(personId)}`)
                .then(r => r.json())
                .then(resp => {
                    if (resp && resp.person) {
                        applyPersonDetails(resp.person, isMember);
                    } else {
                        const personRole = (dot.dataset.personRole || '').toLowerCase();
                        applyPersonDetails({
                            role: personRole,
                            presence_confirm: dot.dataset.personPresence || '',
                            bni_group_id: personBniGroupId
                        }, isMember);
                    }
                })
                .catch(err => {
                    console.warn('Could not fetch person details, falling back to attributes', err);
                    const personRole = (dot.dataset.personRole || '').toLowerCase();
                    applyPersonDetails({
                        role: personRole,
                        presence_confirm: dot.dataset.personPresence || '',
                        bni_group_id: personBniGroupId
                    }, isMember);
                });

            // Clear previous survey selection
            document.querySelectorAll('input[name="guest_survey"]').forEach(radio => radio.checked = false);

            // Fetch full details to populate the modal correctly
            fetch(`_get_meeting_details.php?person_id=${personId}&bni_group_id=${bniGroupId}&meeting_datetime=${encodeURIComponent(meetingDatetime)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        if (data.details.attendance_status) {
                            attendanceStatus.value = data.details.attendance_status;
                        }
                        if (typeof data.details.presence_confirm !== 'undefined' && presenceConfirm) {
                            presenceConfirm.value = data.details.presence_confirm || '';
                        }
                        if (data.details.guest_survey) {
                            const surveyRadio = document.getElementById('guestSurvey' + data.details.guest_survey);
                            if (surveyRadio) surveyRadio.checked = true;
                        }
                    }
                    meetingModal.show();
                })
                .catch(err => {
                    console.error('Error fetching meeting details:', err);
                    meetingModal.show();
                });
        });

        // When Deklaracja obecności select changes - auto update status
        // Replace the presenceConfirm change listener with this version
        if (presenceConfirm) {
            presenceConfirm.addEventListener('change', function() {
                const val = presenceConfirm.value;
                const pid = meetingPersonId.value;
                const groupId = meetingGroupId.value;
                const meetingDatetime = meetingDateInput.value;
                const role = document.querySelector(`.meeting-dot[data-person-id='${pid}']`)?.dataset.personRole || '';
                const isGuest = role === 'guest';

                if (!pid || !groupId || !meetingDatetime) return;

                let newAttendanceStatus;
                if (val === 'yes') {
                    newAttendanceStatus = isGuest ? 'waiting' : 'wybierz';
                } else if (val === 'no') {
                    newAttendanceStatus = 'absent';
                } else {
                    newAttendanceStatus = 'wybierz';
                }
                attendanceStatus.value = newAttendanceStatus;
                // Prepare data for the same endpoint that handles full attendance update
                const formData = new FormData();
                formData.append('person_id', pid);
                formData.append('bni_group_id', groupId);
                formData.append('meeting_datetime', meetingDatetime);
                formData.append('presence_confirm', val);
                formData.append('attendance_status', attendanceStatus.value);

                // Also include guest_survey if present (preserve existing value)
                const selectedSurvey = document.querySelector('input[name="guest_survey"]:checked');
                if (selectedSurvey) {
                    formData.append('guest_survey', selectedSurvey.value);
                }

                // Send to the same endpoint used by modal submit
                fetch('_update_meeting_attendance.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Update the dot's appearance and data attributes immediately
                            const dot = document.querySelector(`.meeting-dot[data-person-id='${pid}'][data-bni-group-id='${groupId}']`);
                            if (dot) {
                                updateDot(dot, attendanceStatus.value);
                                dot.dataset.personPresence = val;
                            }
                            // Also update any presence select dropdowns if present
                            document.querySelectorAll(`select.presence-select[data-person-id='${pid}']`).forEach(s => s.value = val);
                        } else {
                            console.warn('Failed to update meeting attendance:', data.error);
                            // Revert presence select to previous value on error? Optional
                        }
                    })
                    .catch(err => console.error('Error updating meeting attendance:', err));
            });
        }


        meetingForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            const personId = formData.get('person_id');
            const bniGroupId = formData.get('bni_group_id');

            fetch('_update_meeting_attendance.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    return response.text().then(text => {
                        if (!response.ok) {
                            try {
                                const data = JSON.parse(text);
                                const errorMessage = data.error || 'Unknown server error.';
                                const correlationId = data.correlation_id || 'N/A';
                                throw new Error(`Server Error: ${errorMessage} (Correlation ID: ${correlationId})`);
                            } catch (e) {
                                throw new Error('Server error: ' + response.status + ' ' + response.statusText + '. Response: ' + text.substring(0, 200));
                            }
                        }
                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            throw new Error('Failed to parse successful response as JSON. Raw response: ' + text.substring(0, 200));
                        }
                    });
                })
                .then(data => {
                    if (data.success) {
                        meetingModal.hide();
                        const dot = document.querySelector(`.meeting-dot[data-person-id='${personId}'][data-bni-group-id='${bniGroupId}']`);
                        if (dot) {
                            updateDot(dot, formData.get('attendance_status'));
                            // Update presence data attribute
                            dot.dataset.personPresence = formData.get('presence_confirm') || '';
                        }
                    } else {
                        const errorMessage = data.error || 'An unknown error occurred.';
                        const correlationId = data.correlation_id || 'N/A';
                        alert(`Error: ${errorMessage}\nCorrelation ID: ${correlationId}`);
                    }
                })
                .catch(error => {
                    console.error('Fetch Error:', error);
                    alert('An error occurred while submitting the form. ' + error.message);
                });
        });

        // Initial load and navigation for meeting attendance
        document.querySelectorAll('th[data-group-id][data-meetings]').forEach(headerCell => {
            const groupId = headerCell.dataset.groupId;
            let meetings = JSON.parse(headerCell.dataset.meetings);
            let currentIndex = 0;
            try {
                const urlParamsInit = new URLSearchParams(window.location.search);
                const paramTsInit = urlParamsInit.get('meeting_filter_ts') ? parseInt(urlParamsInit.get('meeting_filter_ts'), 10) : null;
                if (paramTsInit) {
                    const idxParam = meetings.findIndex(m => Math.floor(new Date((m.datetime || m).replace(' ', 'T')).getTime() / 1000) === paramTsInit);
                    if (idxParam !== -1) {
                        currentIndex = idxParam;
                    }
                } else {
                    const nowTsInit = Math.floor(Date.now() / 1000);
                    const idxUpcoming = meetings.findIndex(m => Math.floor(new Date((m.datetime || m).replace(' ', 'T')).getTime() / 1000) >= nowTsInit);
                    if (idxUpcoming !== -1) {
                        currentIndex = idxUpcoming;
                    } else {
                        currentIndex = 0;
                    }
                }
            } catch (e) {
                currentIndex = 0;
            }

            function updateMeetingView() {
                if (meetings.length > 0) {
                    const currentMeetingObj = meetings[currentIndex];
                    const currentMeetingDate = typeof currentMeetingObj === 'object' ? currentMeetingObj.datetime : currentMeetingObj;
                    const currentMeetingId = typeof currentMeetingObj === 'object' ? currentMeetingObj.meeting_id : null;
                    const currentCycleKey = typeof currentMeetingObj === 'object' ? currentMeetingObj.cycle_key : null;
                    headerCell.querySelector('.meeting-date').textContent = new Date((currentMeetingDate || '').replace(' ', 'T')).toLocaleDateString('pl-PL', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric'
                    });

                    const processContainer = headerCell.querySelector('.meeting-process-container');
                    if (processContainer && currentMeetingId) {
                        processContainer.style.display = 'block';
                        const dot = processContainer.querySelector('.meeting-process-dot');
                        if (dot) {
                            dot.dataset.subjectId = currentMeetingId;
                            dot.dataset.cycleKey = currentCycleKey;
                            dot.dataset.processCode = 'meeting_preparation';
                            dot.dataset.subjectType = 'meeting';
                            const instance = meetingProcesses[currentMeetingId] && meetingProcesses[currentMeetingId]['meeting_preparation'];
                            const status = instance ? instance.computed_status : 'none';
                            const color = window.STATUS_COLORS[status] || 'secondary';
                            dot.className = `badge rounded-circle bg-${color} process-dot meeting-process-dot`;
                            dot.dataset.processId = instance ? instance.id : '';
                        }
                    } else if (processContainer) {
                        processContainer.style.display = 'none';
                    }
                    fetchAndUpdateAllDotsForGroup(groupId, currentMeetingDate);
                } else {
                    headerCell.querySelector('.meeting-date').textContent = 'Brak';
                }
                headerCell.querySelector('.meeting-prev-btn').disabled = currentIndex === 0;
                headerCell.querySelector('.meeting-next-btn').disabled = currentIndex >= meetings.length - 1;
            }

            if (meetings.length > 0) {
                updateMeetingView();
            }

            headerCell.querySelector('.meeting-prev-btn').addEventListener('click', function(e) {
                e.stopPropagation();
                const newIdx = Math.max(0, currentIndex - 1);
                if (newIdx !== currentIndex) {
                    currentIndex = newIdx;
                    updateMeetingView();
                }
            });

            headerCell.querySelector('.meeting-next-btn').addEventListener('click', function(e) {
                e.stopPropagation();
                const newIdx = Math.min(meetings.length - 1, currentIndex + 1);
                if (newIdx !== currentIndex) {
                    currentIndex = newIdx;
                    updateMeetingView();
                }
            });
        });

        // Handle meeting filter clicks
        document.querySelectorAll('.meeting-filter-link').forEach(link => {
            link.addEventListener('click', function(e) {
                if (e.target.closest('.meeting-nav-btn')) {
                    return;
                }
                e.preventDefault();
                const header = this.closest('th');
                const isActive = header.classList.contains('active-filter');

                if (isActive) {
                    header.classList.remove('active-filter');
                } else {
                    document.querySelectorAll('th[data-group-id]').forEach(h => h.classList.remove('active-filter'));
                    header.classList.add('active-filter');
                    let meetingsArr = [];
                    try {
                        meetingsArr = JSON.parse(header.dataset.meetings || '[]');
                    } catch (err) {
                        meetingsArr = [];
                    }
                    let idx = 0;
                    try {
                        const nowTs = Math.floor(Date.now() / 1000);
                        const foundIdx = meetingsArr.findIndex(m => Math.floor(new Date((m.datetime || m).replace(' ', 'T')).getTime() / 1000) >= nowTs);
                        if (foundIdx !== -1) idx = foundIdx;
                    } catch (err) {
                        idx = 0;
                    }
                    const meetingDatetime = (meetingsArr[idx] && (meetingsArr[idx].datetime || meetingsArr[idx])) ? (meetingsArr[idx].datetime || meetingsArr[idx]) : '';
                    if (header.dataset.groupId && meetingDatetime) {
                        fetchAndUpdateAllDotsForGroup(header.dataset.groupId, meetingDatetime);
                    }
                }
            });
        });




        var instanceModal = document.getElementById('instanceModal');
        instanceModal.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            if (!button) return;

            var subjectType = button.dataset.subjectType || 'person';
            var subjectId = button.dataset.subjectId || button.dataset.personId || '';
            var personId = button.dataset.personId || '';
            var processId = button.dataset.processId || '';
            var processCode = button.dataset.processCode || '';
            var cycleKey = button.dataset.cycleKey || '';

            instanceModal.dataset.lastSubjectType = subjectType;
            instanceModal.dataset.lastSubjectId = subjectId;
            instanceModal.dataset.lastPersonId = personId;
            instanceModal.dataset.lastProcessId = processId;
            instanceModal.dataset.lastProcessCode = processCode;
            instanceModal.dataset.lastCycleKey = cycleKey;

            var modalTitle = instanceModal.querySelector('.modal-title');
            var modalBody = instanceModal.querySelector('.modal-body');

            modalTitle.textContent = 'Ładowanie...';
            modalBody.innerHTML = '<div class="text-center mt-4"><div class="spinner-border text-primary" role="status"></div><p class="mt-2">Ladowanie...</p></div>';

            if (!subjectId) {
                modalTitle.textContent = 'Błąd parametru';
                modalBody.innerHTML = '<div class="alert alert-danger m-3">Brak wymaganego identyfikatora (subject_id). Nie można załadować procesu.</div>';
                return;
            }

            if (!processId && !processCode) {
                modalTitle.textContent = 'Błąd parametru';
                modalBody.innerHTML = '<div class="alert alert-danger m-3">Brak identyfikatora procesu (process_id lub process_code). Nie można załadować procesu.</div>';
                return;
            }

            var url = '_get_instance_details.php?subject_type=' + encodeURIComponent(subjectType) + '&subject_id=' + encodeURIComponent(subjectId);
            if (personId) url += '&person_id=' + encodeURIComponent(personId);
            if (processId) url += '&process_id=' + encodeURIComponent(processId);
            if (processCode) url += '&process_code=' + encodeURIComponent(processCode);
            if (cycleKey) url += '&cycle_key=' + encodeURIComponent(cycleKey);

            fetch(url)
                .then(function(response) {
                    if (!response.ok) {
                        return response.text().then(function(text) {
                            var errStr = 'HTTP ' + response.status + ': ';
                            var corrId = '';
                            try {
                                var data = JSON.parse(text);
                                errStr += (data.error && data.error.message) ? data.error.message : (data.error || text);
                                if (data.correlation_id) corrId = data.correlation_id;
                            } catch (e) {
                                errStr += text.substring(0, 100);
                            }
                            throw new Error(errStr + (corrId ? ' (ID: ' + corrId + ')' : ''));
                        });
                    }
                    return response.text();
                })
                .then(function(html) {
                    modalBody.innerHTML = html;
                    var returnedTitle = modalBody.querySelector('#instance-modal-title');
                    if (returnedTitle) {
                        modalTitle.innerHTML = returnedTitle.innerHTML;
                        returnedTitle.remove();
                    } else {
                        modalTitle.textContent = 'Szczegóły Procesu';
                    }
                })
                .catch(function(err) {
                    console.error('Fetch error:', err);
                    modalTitle.textContent = 'Błąd';
                    modalBody.innerHTML = '<div class="alert alert-danger m-3"><strong>Błąd ładowania:</strong><br>' + err.message + '</div>';
                });
        });

        // Bulk actions
        const selectAll = document.getElementById('selectAll');
        const checkboxes = document.querySelectorAll('.person-checkbox');
        const bulkActionsGroup = document.getElementById('bulk-actions-group');

        function toggleBulkActions() {
            const anyChecked = Array.from(checkboxes).some(c => c.checked);
            bulkActionsGroup.style.display = anyChecked ? 'block' : 'none';
        }

        selectAll.addEventListener('change', function() {
            checkboxes.forEach(c => c.checked = selectAll.checked);
            toggleBulkActions();
        });

        checkboxes.forEach(c => c.addEventListener('change', toggleBulkActions));

        function setupBulkModal(modalId, hiddenInputId) {
            const modal = document.getElementById(modalId);
            modal.addEventListener('show.bs.modal', function() {
                const selectedIds = Array.from(checkboxes).filter(c => c.checked).map(c => c.value);
                document.getElementById(hiddenInputId).value = JSON.stringify(selectedIds);
            });
        }

        setupBulkModal('bulkStatusModal', 'bulkStatusPersonIds');
        setupBulkModal('bulkEventModal', 'bulkEventPersonIds');
        setupBulkModal('bulkInitModal', 'bulkInitPersonIds');

        const printBadgeBtn = document.getElementById('bulkPrintBadge');
        if (printBadgeBtn) {
            printBadgeBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selectedIds = Array.from(checkboxes).filter(c => c.checked).map(c => c.value);
                if (selectedIds.length === 0) {
                    alert('Proszę zaznaczyć przynajmniej jedną osobę.');
                    return;
                }

                const form = document.createElement('form');
                form.method = 'post';
                form.action = '_bulk_print_badges.php';
                form.target = '_blank';

                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'person_ids';
                hiddenInput.value = JSON.stringify(selectedIds);
                form.appendChild(hiddenInput);

                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);
            });
        }

        const printAttendanceBtn = document.getElementById('bulkPrintAttendance');
        if (printAttendanceBtn) {
            printAttendanceBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selectedIds = Array.from(checkboxes).filter(c => c.checked).map(c => c.value);
                if (selectedIds.length === 0) {
                    alert('Proszę zaznaczyć przynajmniej jedną osobę.');
                    return;
                }

                const form = document.createElement('form');
                form.method = 'post';
                form.action = '_bulk_print_attendance_list.php';
                form.target = '_blank';

                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'person_ids';
                hiddenInput.value = JSON.stringify(selectedIds);
                form.appendChild(hiddenInput);

                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);
            });
        }


        // Populate edit person modal
        const editPersonModal = document.getElementById('editPersonModal');
        if (editPersonModal) {
            editPersonModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const personId = button.getAttribute('data-person-id');
                var personName = button.getAttribute('data-person-name');

                var deleteBtn = document.getElementById('deleteUserBtn');
                deleteBtn.dataset.personId = personId;
                deleteBtn.dataset.personName = personName;

                fetch('_get_person_details.php?id=' + personId)
                    .then(response => response.json())
                    .then(data => {
                        document.getElementById('editPersonId').value = data.person.id;
                        document.getElementById('editFirstName').value = data.person.first_name;
                        document.getElementById('editLastName').value = data.person.last_name;
                        document.getElementById('editEmail').value = data.person.email;
                        document.getElementById('editCompanyName').value = data.person.company_name;
                        document.getElementById('editPhone').value = data.person.phone;
                        document.getElementById('editRole').value = data.person.role;
                        document.getElementById('editBniGroup').value = data.person.bni_group_id || '';

                        document.getElementById('editNip').value = data.person.nip || '';
                        document.getElementById('editIndustry').value = data.person.industry || '';
                        document.getElementById('editCompanySize').value = data.person.company_size_revenue || '';
                        document.getElementById('editBusinessDescription').value = data.person.business_description || '';

                        let logo_path = data.person.company_logo_path || '';
                        let person_photo_path = data.person.person_photo_path || '';

                        document.getElementById('editCompanyLogoPath').textContent = logo_path;
                        document.getElementById('editPersonPhotoPath').textContent = person_photo_path;
                        document.getElementById('editGainsSheetPath').textContent = data.person.gains_sheet_path || '';
                        document.getElementById('editTopWantedPath').textContent = data.person.top_wanted_contacts_path || '';
                        document.getElementById('editTopOwnedPath').textContent = data.person.top_owned_contacts_path || '';

                        // Company Logo Image Preview
                        const logoPreview = document.getElementById('editCompanyLogoPreview');
                        if (logo_path) {
                            logoPreview.src = logo_path;
                            logoPreview.style.display = 'block';
                        } else {
                            logoPreview.src = '';
                            logoPreview.style.display = 'none';
                        }

                        // Person Photo Image Preview
                        const personPhotoPreview = document.getElementById('editPersonPhotoPreview');
                        if (person_photo_path) {
                            personPhotoPreview.src = person_photo_path;
                            personPhotoPreview.style.display = 'block';
                        } else {
                            personPhotoPreview.src = '';
                            personPhotoPreview.style.display = 'none';
                        }

                        const editRoleSelect = document.getElementById('editRole');
                        editRoleSelect.dispatchEvent(new Event('change'));

                        const functionsSelect = document.getElementById('editRoles');
                        functionsSelect.innerHTML = '';

                        const groupedFunctions = data.all_functions.reduce((acc, func) => {
                            const groupName = func.group_name || 'Other';
                            if (!acc[groupName]) {
                                acc[groupName] = [];
                            }
                            acc[groupName].push(func);
                            return acc;
                        }, {});

                        for (const groupName in groupedFunctions) {
                            const optgroup = document.createElement('optgroup');
                            optgroup.label = groupName;
                            groupedFunctions[groupName].forEach(func => {
                                const option = document.createElement('option');
                                option.value = func.id;
                                option.textContent = func.name;
                                if (data.person_functions.map(String).includes(String(func.id))) {
                                    option.selected = true;
                                }
                                optgroup.appendChild(option);
                            });
                            functionsSelect.appendChild(optgroup);
                        }
                    });
            });
        }
        document.getElementById('deleteUserBtn').addEventListener('click', function() {
            var personId = this.dataset.personId;
            var personName = this.dataset.personName;

            var deletePersonModal = document.getElementById('deletePersonModal');
            deletePersonModal.querySelector('#personNameToDelete').textContent = personName;
            deletePersonModal.dataset.personId = personId;
        });

        var deletePersonModal = document.getElementById('deletePersonModal');
        deletePersonModal.addEventListener('show.bs.modal', function(event) {
            var button = event.relatedTarget;
            if (button.id !== 'deleteUserBtn') {
                var personId = button.dataset.personId;
                var personName = button.dataset.personName;
                document.getElementById('personNameToDelete').textContent = personName;
                deletePersonModal.dataset.personId = personId;
            }
        });

        document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
            let personIdToDelete = deletePersonModal.dataset.personId;
            if (personIdToDelete) {
                const formData = new FormData();
                formData.append('person_id', personIdToDelete);

                fetch('_delete_person.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        const modal = bootstrap.Modal.getInstance(deletePersonModal);
                        modal.hide();

                        if (data.success) {
                            window.location.reload();
                        } else {
                            let errorAlert = document.querySelector('.alert-danger');
                            let errorContainer = errorAlert ? errorAlert.parentElement : document.querySelector('main');
                            if (!errorAlert) {
                                const alertHTML = `
                    <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                        ${data.error}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>`;
                                errorContainer.insertAdjacentHTML('afterbegin', alertHTML);
                            } else {
                                errorAlert.innerHTML = `${data.error} <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>`;
                                errorAlert.classList.remove('d-none');
                            }
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        const modal = bootstrap.Modal.getInstance(deletePersonModal);
                        modal.hide();
                    });
            }
        });

        // Handle role change for group visibility
        const createRoleSelect = document.getElementById('createRole');
        const createGroupDiv = document.getElementById('create-group-selection-div');
        const createMemberOnlyFields = document.querySelector('#createPersonModal .member-only-fields');

        createRoleSelect.addEventListener('change', function() {
            const isMember = this.value === 'member';
            createGroupDiv.style.display = isMember ? 'block' : 'none';
            createMemberOnlyFields.style.display = isMember ? 'block' : 'none';
        });
        const isMemberCreate = createRoleSelect.value === 'member';
        createGroupDiv.style.display = isMemberCreate ? 'block' : 'none';
        createMemberOnlyFields.style.display = isMemberCreate ? 'block' : 'none';


        const editRoleSelect = document.getElementById('editRole');
        const editGroupDiv = document.getElementById('edit-group-selection-div');
        const editMemberOnlyFields = document.querySelector('#editPersonModal .member-only-fields');

        editRoleSelect.addEventListener('change', function() {
            const isMember = this.value === 'member';
            editGroupDiv.style.display = isMember ? 'block' : 'none';
            editMemberOnlyFields.style.display = isMember ? 'block' : 'none';
        });

        // --- Start Process Button Delegation ---
        const instanceModalElement = document.getElementById('instanceModal');
        if (instanceModalElement) {
            instanceModalElement.addEventListener('click', function(event) {
                const btn = event.target.closest('#startProcessBtn');
                if (!btn) return;

                event.preventDefault();
                event.stopPropagation();

                const subjectType = btn.dataset.subjectType || 'person';
                const subjectId = btn.dataset.subjectId || btn.dataset.personId;
                const processId = btn.dataset.processId;
                const processCode = btn.dataset.processCode || null;
                const cycleKey = btn.dataset.cycleKey;

                if (!subjectId || (!processId && !processCode)) {
                    alert('Brak wymaganych parametrów do uruchomienia procesu.');
                    return;
                }

                const originalText = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Uruchamianie...';

                const formData = new FormData();
                formData.append('subject_type', subjectType);
                formData.append('subject_id', subjectId);
                if (processId) formData.append('process_id', processId);
                if (processCode) formData.append('process_code', processCode);
                if (cycleKey) formData.append('cycle_key', cycleKey);

                if (instanceModalElement) {
                    instanceModalElement.dataset.lastSubjectType = subjectType;
                    instanceModalElement.dataset.lastSubjectId = subjectId;
                    instanceModalElement.dataset.lastProcessId = processId;
                    instanceModalElement.dataset.lastProcessCode = processCode;
                    instanceModalElement.dataset.lastCycleKey = cycleKey;
                }

                fetch('_init_single_instance.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            const modalBody = instanceModalElement.querySelector('.modal-body');
                            modalBody.innerHTML = '<div class="text-center mt-4"><div class="spinner-border text-primary" role="status"></div><p class="mt-2">Ładowanie...</p></div>';

                            let url = `_get_instance_details.php?subject_type=${encodeURIComponent(subjectType)}&subject_id=${encodeURIComponent(subjectId)}`;
                            if (processId) url += `&process_id=${encodeURIComponent(processId)}`;
                            if (processCode) url += `&process_code=${encodeURIComponent(processCode)}`;
                            if (cycleKey) url += `&cycle_key=${encodeURIComponent(cycleKey)}`;

                            fetch(url)
                                .then(r => r.text())
                                .then(html => {
                                    modalBody.innerHTML = html;
                                });
                        } else {
                            alert('Błąd: ' + (data.error?.message || data.error || 'Nieznany błąd'));
                            btn.disabled = false;
                            btn.innerHTML = originalText;
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        alert('Błąd sieci');
                        btn.disabled = false;
                        btn.innerHTML = originalText;
                    });
            });
        }
        // --- Actions inside Instance Modal ---
        if (instanceModalElement) {
            instanceModalElement.addEventListener('click', function(event) {
                const restartBtn = event.target.closest('#restartProcessBtn');
                if (restartBtn) {
                    event.preventDefault();
                    event.stopPropagation();

                    const subjectType = restartBtn.dataset.subjectType || 'person';
                    const subjectId = restartBtn.dataset.subjectId || restartBtn.dataset.personId;
                    const processCode = restartBtn.dataset.processCode;
                    const processId = restartBtn.dataset.processId;
                    const cycleKey = restartBtn.dataset.cycleKey;
                    const mode = restartBtn.dataset.mode;

                    if (!subjectId || !processCode) {
                        alert('Brak wymaganych parametrów do zrestartowania procesu.');
                        return;
                    }

                    const originalText = restartBtn.innerHTML;
                    restartBtn.disabled = true;
                    restartBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>...';

                    const formData = new FormData();
                    formData.append('subject_type', subjectType);
                    formData.append('subject_id', subjectId);
                    formData.append('process_code', processCode);
                    if (processId) formData.append('process_id', processId);
                    if (cycleKey) formData.append('cycle_key', cycleKey);
                    formData.append('mode', mode || 'create_new_run');

                    fetch('_init_single_instance.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => {
                            if (!response.ok) {
                                return response.text().then(text => {
                                    throw new Error(`HTTP ${response.status}: ${text.substring(0, 100)}`);
                                });
                            }
                            return response.json();
                        })
                        .then(data => {
                            if (data.success) {
                                window.matrixNeedsRefresh = true;
                                const modalBody = instanceModalElement.querySelector('.modal-body');
                                modalBody.innerHTML = '<div class="text-center mt-4"><div class="spinner-border text-primary" role="status"></div><p class="mt-2">Ładowanie...</p></div>';

                                let fetchUrl = `_get_instance_details.php?subject_type=${encodeURIComponent(subjectType)}&subject_id=${encodeURIComponent(subjectId)}&process_code=${encodeURIComponent(processCode)}`;
                                if (cycleKey) fetchUrl += `&cycle_key=${encodeURIComponent(cycleKey)}`;

                                fetch(fetchUrl)
                                    .then(r => r.text())
                                    .then(html => {
                                        modalBody.innerHTML = html;
                                    });
                            } else {
                                let errMsg = data.error?.message || data.error || 'Nieoczekiwany błąd';
                                if (data.correlation_id) {
                                    errMsg += ' (ID: ' + data.correlation_id + ')';
                                }
                                alert('Błąd: ' + errMsg);
                                restartBtn.disabled = false;
                                restartBtn.innerHTML = originalText;
                            }
                        })
                        .catch(err => {
                            console.error(err);
                            alert('Błąd: ' + err.message);
                            restartBtn.disabled = false;
                            restartBtn.innerHTML = originalText;
                        });
                    return;
                }

                // Apply Transition Button
                if (event.target.classList.contains('apply-transition-btn')) {
                    event.preventDefault();
                    const btn = event.target;
                    const instanceId = btn.dataset.instanceId;
                    const transitionId = btn.dataset.transitionId;

                    const form = instanceModalElement.querySelector('#transition-form');
                    const formData = new FormData();
                    formData.append('instanceId', instanceId);
                    formData.append('transitionId', transitionId);

                    if (form) {
                        const formElements = new FormData(form);
                        for (let [key, value] of formElements.entries()) {
                            formData.append('payload[' + key + ']', value);
                        }
                    }

                    const originalText = btn.innerHTML;
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>...';

                    fetch('_apply_transition.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(r => r.json())
                        .then(data => {
                            if (data.success || !data.error) {
                                const subjectType = instanceModalElement.dataset.lastSubjectType || 'person';
                                const subjectId = instanceModalElement.dataset.lastSubjectId;
                                const processId = instanceModalElement.dataset.lastProcessId;
                                const processCode = instanceModalElement.dataset.lastProcessCode;
                                const cycleKey = instanceModalElement.dataset.lastCycleKey;

                                let url = `_get_instance_details.php?subject_type=${encodeURIComponent(subjectType)}&subject_id=${encodeURIComponent(subjectId)}`;
                                if (processId) url += `&process_id=${encodeURIComponent(processId)}`;
                                if (processCode) url += `&process_code=${encodeURIComponent(processCode)}`;
                                if (cycleKey) url += `&cycle_key=${encodeURIComponent(cycleKey)}`;

                                fetch(url)
                                    .then(r => r.text())
                                    .then(html => {
                                        instanceModalElement.querySelector('.modal-body').innerHTML = html;
                                    });
                            } else {
                                alert('Błąd: ' + (data.error?.message || 'Nieznany błąd'));
                                btn.disabled = false;
                                btn.innerHTML = originalText;
                            }
                        })
                        .catch(err => {
                            console.error(err);
                            alert('Błąd sieci');
                            btn.disabled = false;
                            btn.innerHTML = originalText;
                        });
                }

                // Add Note Button
                if (event.target.id === 'addNoteBtn') {
                    event.preventDefault();
                    const btn = event.target;
                    const instanceId = btn.dataset.instanceId;
                    const noteMessage = instanceModalElement.querySelector('#noteMessage').value.trim();

                    if (!noteMessage) {
                        alert('Treść notatki nie może być pusta.');
                        return;
                    }

                    const formData = new FormData();
                    formData.append('instanceId', instanceId);
                    formData.append('transitionId', 'note');
                    formData.append('payload[message]', noteMessage);

                    const originalText = btn.innerHTML;
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>...';

                    fetch('_apply_transition.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(r => r.json())
                        .then(data => {
                            if (data.success || !data.error) {
                                const subjectType = instanceModalElement.dataset.lastSubjectType || 'person';
                                const subjectId = instanceModalElement.dataset.lastSubjectId;
                                const processId = instanceModalElement.dataset.lastProcessId;
                                const processCode = instanceModalElement.dataset.lastProcessCode;
                                const cycleKey = instanceModalElement.dataset.lastCycleKey;

                                let url = `_get_instance_details.php?subject_type=${encodeURIComponent(subjectType)}&subject_id=${encodeURIComponent(subjectId)}`;
                                if (processId) url += `&process_id=${encodeURIComponent(processId)}`;
                                if (processCode) url += `&process_code=${encodeURIComponent(processCode)}`;
                                if (cycleKey) url += `&cycle_key=${encodeURIComponent(cycleKey)}`;

                                fetch(url)
                                    .then(r => r.text())
                                    .then(html => {
                                        instanceModalElement.querySelector('.modal-body').innerHTML = html;
                                    });
                            } else {
                                alert('Błąd: ' + (data.error?.message || 'Nieznany błąd'));
                                btn.disabled = false;
                                btn.innerHTML = originalText;
                            }
                        })
                        .catch(err => {
                            console.error(err);
                            alert('Błąd sieci');
                            btn.disabled = false;
                            btn.innerHTML = originalText;
                        });
                }
            });

            instanceModalElement.addEventListener('change', function(event) {
                if (event.target.classList.contains('task-checkbox-modal')) {
                    const checkbox = event.target;
                    const container = checkbox.closest('.checklist-modal-container');
                    const instanceId = container.dataset.instanceId;
                    const taskCode = checkbox.dataset.taskCode;
                    const isChecked = checkbox.checked;

                    fetch('_update_training_checklist_status.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                instance_id: instanceId,
                                task_code: taskCode,
                                is_checked: isChecked
                            })
                        })
                        .then(r => r.json())
                        .then(data => {
                            if (data.error) {
                                alert('Błąd: ' + (data.error?.message || 'Nieznany błąd'));
                                checkbox.checked = !isChecked;
                            }
                        })
                        .catch(err => {
                            console.error(err);
                            alert('Błąd sieci');
                            checkbox.checked = !isChecked;
                        });
                }
            });
        }

        instanceModalElement.addEventListener('hidden.bs.modal', function() {
            if (window.matrixNeedsRefresh) {
                window.location.reload();
            }
        });
    });
</script>

<?php include '_footer.php'; ?>