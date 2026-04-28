<?php

declare(strict_types=1);

function superadminRenderNavLink(string $href, string $label, string $activeModule, string $moduleKey): void
{
    $activeClass = $activeModule === $moduleKey ? ' is-active' : '';
    echo '<a class="sa-link' . $activeClass . '" href="' . htmlspecialchars($href) . '">' . htmlspecialchars($label) . '</a>';
}

function superadminRenderNavSectionTitle(string $label): void
{
    echo '<p class="sa-menu-section-title">' . htmlspecialchars($label) . '</p>';
}

function superadminAssetUrl(string $relativePath): string
{
    $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
    $absolutePath = __DIR__ . '/../assets/' . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    $url = '../assets/' . $normalized;
    if (is_file($absolutePath)) {
        $url .= '?v=' . rawurlencode((string) filemtime($absolutePath));
    }
    return $url;
}

function superadminRenderShellStart(array $user, string $activeModule, string $title, string $subtitle = ''): void
{
    $role = (string) ($user['role'] ?? '');
    $profileName = trim((string) ($user['full_name'] ?? ''));
    if ($profileName === '') {
        $profileName = 'Profile';
    }
    $isSuperadmin = $role === 'superadmin';
    $isAdminLike = in_array($role, ['admin', 'superadmin'], true);
    $isRegistrar = $role === 'registrar';
    $isStudent = $role === 'student';
    $isProfessor = $role === 'professor';
    $isProgramHead = $role === 'program_head';
    $isDean = $role === 'dean';
    $isHr = $role === 'hr';
    ?>
    <main class="sa-shell">
        <aside id="saSidebar" class="sa-sidebar" aria-label="Sidebar navigation">
            <div class="sa-sidebar-mobile-bar">
                <button id="saSidebarClose" class="sa-sidebar-close" type="button" aria-label="Close navigation">x</button>
            </div>
            <div class="sa-brand">
                <img class="brand-logo" src="../assets/img/grclogo.png" alt="Global Reciprocal Colleges logo">
                <p class="sa-brand-text">GRC Evaluation</p>
            </div>

            <nav class="sa-menu" aria-label="Module navigation">
                <p class="sa-menu-title">Modules</p>
                <?php if ($isRegistrar): ?>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Overview'); ?>
                        <?php superadminRenderNavLink('../registrar/dashboard.php', 'Dashboard', $activeModule, 'dashboard'); ?>
                    </div>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Enrollment'); ?>
                        <?php superadminRenderNavLink('upload_students.php', 'Upload Enrollments', $activeModule, 'upload'); ?>
                        <?php superadminRenderNavLink('enrollment_management.php', 'Enrollment Management', $activeModule, 'enrollment'); ?>
                        <?php superadminRenderNavLink('download_template.php', 'Download Excel Template', $activeModule, 'template'); ?>
                    </div>
                <?php elseif ($isAdminLike): ?>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Overview'); ?>
                        <?php superadminRenderNavLink('index.php', 'Dashboard', $activeModule, 'dashboard'); ?>
                        <?php superadminRenderNavLink('reports.php', 'Reports', $activeModule, 'reports'); ?>
                        <?php superadminRenderNavLink('ai_insights.php', 'Analytics (AI Generated)', $activeModule, 'ai_insights'); ?>
                        <?php superadminRenderNavLink('audit_logs.php', 'Activity Log', $activeModule, 'audit_logs'); ?>
                    </div>

                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Administration'); ?>
                        <?php superadminRenderNavLink('manage_users.php', 'User Management', $activeModule, 'user_management'); ?>
                        <?php superadminRenderNavLink('system_settings.php', 'System Settings', $activeModule, 'system_settings'); ?>
                    </div>

                    <?php if ($isSuperadmin): ?>
                        <div class="sa-menu-group">
                            <?php superadminRenderNavSectionTitle('Academic Setup'); ?>
                            <?php superadminRenderNavLink('department_management.php', 'Department Management', $activeModule, 'department_management'); ?>
                            <?php superadminRenderNavLink('evaluation_form_management.php', 'Evaluation Form Management', $activeModule, 'evaluation_form'); ?>
                            <?php superadminRenderNavLink('enrollment_management.php', 'Enrollment Management', $activeModule, 'enrollment'); ?>
                            <?php superadminRenderNavLink('upload_students.php', 'Upload Enrollments', $activeModule, 'upload'); ?>
                        </div>
                    <?php endif; ?>

                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Reference'); ?>
                        <?php superadminRenderNavLink('about.php', 'About Framework', $activeModule, 'about'); ?>
                    </div>
                <?php elseif ($isStudent): ?>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Overview'); ?>
                        <?php superadminRenderNavLink('dashboard.php', 'Dashboard', $activeModule, 'dashboard'); ?>
                    </div>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Evaluation'); ?>
                        <?php superadminRenderNavLink('evaluate.php', 'Evaluation Form', $activeModule, 'evaluation'); ?>
                    </div>
                <?php elseif ($isProfessor): ?>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Overview'); ?>
                        <?php superadminRenderNavLink('dashboard.php', 'Dashboard', $activeModule, 'dashboard'); ?>
                    </div>
                <?php elseif ($isProgramHead): ?>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Overview'); ?>
                        <?php superadminRenderNavLink('dashboard.php', 'Dashboard', $activeModule, 'dashboard'); ?>
                    </div>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Evaluation'); ?>
                        <?php superadminRenderNavLink('evaluate.php', 'Professor Evaluation', $activeModule, 'evaluation'); ?>
                    </div>
                <?php elseif ($isDean): ?>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Overview'); ?>
                        <?php superadminRenderNavLink('dashboard.php', 'Dashboard', $activeModule, 'dashboard'); ?>
                    </div>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Evaluation'); ?>
                        <?php superadminRenderNavLink('evaluate.php', 'Program Head Evaluation', $activeModule, 'evaluation'); ?>
                    </div>
                <?php elseif ($isHr): ?>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Overview'); ?>
                        <?php superadminRenderNavLink('dashboard.php', 'Dashboard', $activeModule, 'dashboard'); ?>
                    </div>
                    <div class="sa-menu-group">
                        <?php superadminRenderNavSectionTitle('Final Review'); ?>
                        <?php superadminRenderNavLink('evaluate.php', 'HR Final Review', $activeModule, 'review'); ?>
                    </div>
                <?php endif; ?>
            </nav>
            <p class="sa-credit" aria-label="System credit">TECH TITANS 2026</p>
        </aside>
        <button id="saSidebarOverlay" class="sa-sidebar-overlay" type="button" aria-label="Close navigation panel" tabindex="-1"></button>

        <section class="sa-main">
            <header class="sa-topbar">
                <div class="sa-topbar-main">
                    <button
                        id="saSidebarToggle"
                        class="sa-mobile-toggle"
                        type="button"
                        aria-controls="saSidebar"
                        aria-expanded="false"
                    >
                        <span class="sa-mobile-toggle-icon" aria-hidden="true">
                            <span></span>
                            <span></span>
                            <span></span>
                        </span>
                        <span>Menu</span>
                    </button>
                    <div class="sa-topbar-copy">
                        <h1 class="page-title"><?php echo htmlspecialchars($title); ?></h1>
                        <?php if ($subtitle !== ''): ?>
                            <p class="page-subtitle"><?php echo htmlspecialchars($subtitle); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="sa-topbar-actions">
                    <a class="logout-link sa-profile-link" href="../profile.php" title="Open profile">
                        <svg class="sa-profile-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 21a8 8 0 0 0-16 0"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <span class="sa-profile-name"><?php echo htmlspecialchars($profileName); ?></span>
                    </a>
                    <a class="logout-link" href="../logout.php">Logout</a>
                </div>
            </header>
    <?php
}

function superadminRenderShellEnd(): void
{
    ?>
        </section>
    </main>
    <script src="<?php echo htmlspecialchars(superadminAssetUrl('js/superadmin-shell.js')); ?>"></script>
    <?php
}
