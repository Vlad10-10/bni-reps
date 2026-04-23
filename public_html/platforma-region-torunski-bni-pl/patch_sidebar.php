<?php
$content = file_get_contents('_sidebar.php');

$newLinks = <<<HTML
                        <li class="nav-item">
                            <a class="nav-link <?= (\$current_page == 'meetings_processes.php') ? 'active' : '' ?>" href="meetings_processes.php">
                                <i class="bi bi-camera-video"></i>
                                <span class="nav-link-text">Procesy spotkań</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= (\$current_page == 'groups_processes.php') ? 'active' : '' ?>" href="groups_processes.php">
                                <i class="bi bi-collection"></i>
                                <span class="nav-link-text">Procesy grup BNI</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= (\$current_page == 'organization_processes.php') ? 'active' : '' ?>" href="organization_processes.php">
                                <i class="bi bi-building"></i>
                                <span class="nav-link-text">Procesy organizacji</span>
                            </a>
                        </li>
HTML;

$search = '<li class="nav-item">
                            <a class="nav-link <?= ($current_page == \'calendar.php\') ? \'active\' : \'\' ?>" href="calendar.php">';

$content = str_replace($search, $newLinks . "\n                        " . $search, $content);
file_put_contents('_sidebar.php', $content);
echo "Patched _sidebar.php\n";

