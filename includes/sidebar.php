<?php
declare(strict_types=1);

$role = (string) ($currentUser['role'] ?? '');
$instShort = setting('institution_short_name', 'FPOG Bonny');
$logoUrl = institution_logo_url();

$navGroups = [];
if ($role === ROLE_ADMIN) {
    $navGroups = [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'admin/dashboard.php', 'icon' => 'dashboard'],
            ['key' => 'reports', 'label' => 'Reports & Exports', 'href' => 'admin/reports/index.php', 'icon' => 'reports'],
        ],
        'Identity & Users' => [
            ['key' => 'id_formats', 'label' => 'Identifier Formats', 'href' => 'admin/identifier-formats/index.php', 'icon' => 'id_formats'],
            ['key' => 'lecturers', 'label' => 'Lecturers', 'href' => 'admin/lecturers/index.php', 'icon' => 'lecturers'],
            ['key' => 'students', 'label' => 'Students (ND1 / ND2)', 'href' => 'admin/students/index.php', 'icon' => 'students'],
            ['key' => 'users', 'label' => 'User Accounts', 'href' => 'admin/users/index.php', 'icon' => 'users'],
            ['key' => 'import_lecturers', 'label' => 'Import Lecturers CSV', 'href' => 'admin/bulk-import/lecturers.php', 'icon' => 'import'],
            ['key' => 'import_students', 'label' => 'Import Students CSV', 'href' => 'admin/bulk-import/students.php', 'icon' => 'import'],
        ],
        'Academics' => [
            ['key' => 'sessions', 'label' => 'Academic Sessions', 'href' => 'admin/academic-sessions/index.php', 'icon' => 'sessions'],
            ['key' => 'faculties', 'label' => 'Schools', 'href' => 'admin/faculties/index.php', 'icon' => 'faculties'],
            ['key' => 'departments', 'label' => 'Departments', 'href' => 'admin/departments/index.php', 'icon' => 'departments'],
            ['key' => 'programmes', 'label' => 'Programmes', 'href' => 'admin/programmes/index.php', 'icon' => 'programmes'],
            ['key' => 'courses', 'label' => 'Courses & Lecturers', 'href' => 'admin/courses/index.php', 'icon' => 'courses'],
            ['key' => 'enrolments', 'label' => 'Course Enrolments', 'href' => 'admin/enrolments/index.php', 'icon' => 'enrolments'],
        ],
        'Governance' => [
            ['key' => 'deadlines', 'label' => 'Deadline Amendments', 'href' => 'admin/deadline-amendments/index.php', 'icon' => 'deadlines'],
            ['key' => 'audit', 'label' => 'Audit Logs', 'href' => 'admin/audit-logs/index.php', 'icon' => 'audit'],
            ['key' => 'settings', 'label' => 'System Settings', 'href' => 'admin/settings/index.php', 'icon' => 'settings'],
        ],
    ];
} elseif ($role === ROLE_LECTURER) {
    $navGroups = [
        'Teaching' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'lecturer/dashboard.php', 'icon' => 'dashboard'],
            ['key' => 'courses', 'label' => 'My Courses', 'href' => 'lecturer/courses/index.php', 'icon' => 'courses'],
            ['key' => 'students', 'label' => 'My Students', 'href' => 'lecturer/students/index.php', 'icon' => 'students'],
            ['key' => 'ca', 'label' => 'CA Gradebook', 'href' => 'lecturer/ca/index.php', 'icon' => 'ca'],
            ['key' => 'assignments', 'label' => 'Assignments', 'href' => 'lecturer/assignments/index.php', 'icon' => 'assignments'],
            ['key' => 'submissions', 'label' => 'Submissions', 'href' => 'lecturer/submissions/index.php', 'icon' => 'submissions'],
            ['key' => 'grading', 'label' => 'Grading Queue', 'href' => 'lecturer/grading/index.php', 'icon' => 'grading'],
            ['key' => 'reports', 'label' => 'Course Reports', 'href' => 'lecturer/reports/index.php', 'icon' => 'reports'],
        ],
    ];
} elseif ($role === ROLE_STUDENT) {
    $navGroups = [
        'Learning' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'student/dashboard.php', 'icon' => 'dashboard'],
            ['key' => 'courses', 'label' => 'My Courses', 'href' => 'student/courses/index.php', 'icon' => 'courses'],
            ['key' => 'assignments', 'label' => 'My Assignments', 'href' => 'student/assignments/index.php', 'icon' => 'assignments'],
            ['key' => 'drafts', 'label' => 'Saved Drafts', 'href' => 'student/drafts/index.php', 'icon' => 'drafts'],
            ['key' => 'submissions', 'label' => 'Submission History', 'href' => 'student/submissions/index.php', 'icon' => 'submissions'],
            ['key' => 'results', 'label' => 'Results & Feedback', 'href' => 'student/results/index.php', 'icon' => 'results'],
        ],
    ];
}

// Inline outline icons (Heroicons-style, 24x24, stroke-based).
$sidebarIcons = [
    'dashboard'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/>',
    'reports'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z"/>',
    'id_formats'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z"/>',
    'lecturers'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"/>',
    'students'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/>',
    'users'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z"/>',
    'import'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>',
    'sessions'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>',
    'faculties'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z"/>',
    'departments' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/>',
    'programmes'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"/>',
    'courses'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5l4-2.222"/>',
    'enrolments'  => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184"/>',
    'deadlines'   => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>',
    'audit'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>',
    'settings'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>',
    'ca'          => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 15.75V18m-7.5-6.75h.008v.008H8.25v-.008zm0 2.25h.008v.008H8.25V13.5zm0 2.25h.008v.008H8.25v-.008zm0 2.25h.008v.008H8.25V18zm2.498-6.75h.007v.008h-.007v-.008zm0 2.25h.007v.008h-.007V13.5zm0 2.25h.007v.008h-.007v-.008zm0 2.25h.007v.008h-.007V18zm2.504-6.75h.008v.008h-.008v-.008zm0 2.25h.008v.008h-.008V13.5zm0 2.25h.008v.008h-.008v-.008zm0 2.25h.008v.008h-.008V18zm2.498-6.75h.008v.008h-.008v-.008zm0 2.25h.008v.008h-.008V13.5zM8.25 6h7.5v2.25h-7.5V6zM12 2.25c-1.892 0-3.758.11-5.593.322C5.307 2.7 4.5 3.65 4.5 4.743v10.364c0 1.092.807 2.043 1.907 2.17a48.169 48.169 0 0011.186 0c1.1-.127 1.907-1.078 1.907-2.17V4.743c0-1.092-.807-2.043-1.907-2.17A48.149 48.149 0 0012 2.25z"/>',
    'assignments' => '<path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>',
    'submissions' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 3.75H6.912a2.25 2.25 0 00-2.15 1.588L2.35 13.177a2.25 2.25 0 00-.1.661V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 00-2.15-1.588H15M2.25 13.5h3.86a2.25 2.25 0 012.012 1.244l.256.512a2.25 2.25 0 002.013 1.244h3.218a2.25 2.25 0 002.013-1.244l.256-.512a2.25 2.25 0 012.013-1.244h3.859M12 3v8.25m0 0l-3-3m3 3l3-3"/>',
    'grading'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/>',
    'drafts'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>',
    'results'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 007.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 002.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 012.916.52 6.003 6.003 0 01-5.395 4.972m0 0a6.726 6.726 0 01-2.749 1.35m0 0a6.772 6.772 0 01-3.044 0"/>',
    'notifications' => '<path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>',
    'home'        => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418"/>',
    'signout'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"/>',
];

if (!function_exists('sidebar_icon')) {
    function sidebar_icon(array $icons, string $key): string
    {
        $inner = $icons[$key] ?? $icons['home'];
        return '<svg class="amgs-nav-icon w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">' . $inner . '</svg>';
    }
}
?>
<div id="amgs-sidebar-overlay" class="no-print fixed inset-0 bg-black/50 z-30 hidden lg:hidden"></div>
<aside id="amgs-sidebar" class="amgs-sidebar no-print fixed inset-y-0 left-0 z-40 w-64 bg-[#101D35] text-white border-r border-[#34445D] flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200">
    <!-- Brand -->
    <div class="amgs-brand h-16 px-5 flex items-center justify-between gap-2 border-b border-[#34445D]">
        <a href="<?= e(url(role_dashboard_path($role))) ?>" class="amgs-brand-link flex items-center gap-2.5 min-w-0">
            <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-8 h-8 rounded object-contain bg-white p-0.5 shrink-0">
            <?php else: ?>
                <div class="w-8 h-8 rounded-lg bg-[#263B60] border border-[#D2DCEC]/30 flex items-center justify-center font-bold text-xs tracking-wider text-white shrink-0">AG</div>
            <?php endif; ?>
            <div class="amgs-brand-text min-w-0 leading-tight">
                <div class="text-sm font-bold tracking-wide text-white truncate">AMGS</div>
                <div class="text-[11px] text-[#B8C7DC] truncate"><?= e($instShort) ?></div>
            </div>
        </a>
        <button id="amgs-sidebar-close" type="button" class="lg:hidden p-1.5 rounded text-[#B8C7DC] hover:text-white" aria-label="Close navigation">&times;</button>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto overflow-x-hidden px-3 py-4 space-y-5" aria-label="Sidebar navigation">
        <?php foreach ($navGroups as $groupTitle => $navItems): ?>
            <div>
                <div class="amgs-nav-title px-3 mb-2 text-[10px] font-semibold uppercase tracking-widest text-[#B8C7DC]/70">
                    <?= e($groupTitle) ?>
                </div>

                <div class="space-y-0.5">
                    <?php foreach ($navItems as $item): ?>
                        <?php $isActive = ($activeNav === $item['key']); ?>

                        <a href="<?= e(url($item['href'])) ?>" class="<?= $isActive ? 'nav-link-active' : 'nav-link' ?>" data-tooltip="<?= e($item['label']) ?>" aria-label="<?= e($item['label']) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                            <?= sidebar_icon($sidebarIcons, (string) ($item['icon'] ?? 'home')) ?>
                            <span class="amgs-nav-label truncate"><?= e($item['label']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div>
            <div class="amgs-nav-title px-3 mb-2 text-[10px] font-semibold uppercase tracking-widest text-[#B8C7DC]/70">General</div>
            <div class="space-y-0.5">
                <a href="<?= e(url('notifications.php')) ?>" class="<?= $activeNav === 'notifications' ? 'nav-link-active' : 'nav-link' ?>" data-tooltip="Notifications" aria-label="Notifications">
                    <?= sidebar_icon($sidebarIcons, 'notifications') ?>
                    <span class="amgs-nav-label truncate">Notifications</span>
                </a>
                <a href="<?= e(url('index.php')) ?>" class="nav-link" data-tooltip="Public Home" aria-label="Public Home">
                    <?= sidebar_icon($sidebarIcons, 'home') ?>
                    <span class="amgs-nav-label truncate">Public Home</span>
                </a>
            </div>
        </div>
    </nav>

    <!-- Logout Footer -->
    <div class="p-3 border-t border-[#34445D]">
        <form action="<?= e(url('logout.php')) ?>" method="post" class="amgs-logout-form">
            <?= csrf_field() ?>
            <button type="submit" class="w-full nav-link justify-center bg-[#172743] hover:bg-[#DC2626]/90 text-white border border-[#34445D]" data-tooltip="Sign Out" aria-label="Sign Out">
                <?= sidebar_icon($sidebarIcons, 'signout') ?>
                <span class="amgs-nav-label">Sign Out</span>
            </button>
        </form>
    </div>
</aside>
