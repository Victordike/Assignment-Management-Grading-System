<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

$instName = setting('institution_name', 'Federal Polytechnic of Oil and Gas, Bonny');
$instShort = setting('institution_short_name', 'FPOG Bonny');
$appName = setting('app_name', APP_NAME);
$contactEmail = setting('contact_email', 'amgs-support@fpogbonny.edu.ng');
$contactPhone = setting('contact_phone', '+234 (0) 800 000 0000');
$contactAddress = setting('contact_address', 'Bonny Island, Rivers State, Nigeria');
$footerText = setting('footer_text', 'Official Assignment Management and Grading System — Federal Polytechnic of Oil and Gas, Bonny.');
$logoUrl = institution_logo_url();
$user = current_user();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($appName) ?> — <?= e($instName) ?></title>
    <meta name="description" content="Online assignment creation, draft management, strict deadline submission, and hybrid grading platform for Federal Polytechnic of Oil and Gas, Bonny.">
    <script src="<?= e(url('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="min-h-screen flex flex-col bg-[#F5F7FB] dark:bg-[#0B1425] text-[#101D35] dark:text-white">
    <!-- Top Public Navigation -->
    <header class="sticky top-0 z-30 bg-[#101D35] text-white border-b border-[#34445D]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="#home" class="flex items-center gap-3 min-w-0">
                <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="<?= e($instShort) ?> logo" class="w-9 h-9 rounded-lg object-contain bg-white p-0.5 shrink-0">
                <?php else: ?>
                    <div class="w-9 h-9 rounded-lg bg-[#263B60] border border-[#D2DCEC]/30 flex items-center justify-center font-bold text-sm tracking-wider shrink-0">AG</div>
                <?php endif; ?>
                <div class="leading-tight min-w-0">
                    <div class="font-bold text-sm sm:text-base truncate">AMGS</div>
                    <div class="text-[11px] text-[#B8C7DC] truncate"><?= e($instShort) ?></div>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-6 text-sm font-medium text-[#D2DCEC]" aria-label="Primary navigation">
                <a href="#home" class="hover:text-white transition">Home</a>
                <a href="#about" class="hover:text-white transition">About</a>
                <a href="#features" class="hover:text-white transition">Features</a>
                <a href="#how-it-works" class="hover:text-white transition">How It Works</a>
                <a href="#contact" class="hover:text-white transition">Contact</a>
            </nav>

            <div class="flex items-center gap-2.5 shrink-0">
                <button type="button" onclick="window.toggleAmgsTheme()" class="p-2 rounded-lg border border-[#34445D] text-[#D2DCEC] hover:bg-[#263B60]" aria-label="Toggle theme" title="Toggle light/dark mode">
                    <svg data-theme-icon="moon" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/></svg>
                    <svg data-theme-icon="sun" class="w-4 h-4 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><path stroke-linecap="round" d="M12 1v2m0 18v2M4.22 4.22l1.42 1.42m12.72 12.72l1.42 1.42M1 12h2m18 0h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
                </button>
                <?php if ($user): ?>
                    <a href="<?= e(url(role_dashboard_path((string) $user['role']))) ?>" class="btn bg-[#D2DCEC] text-[#101D35] hover:bg-white py-2 px-4">Dashboard</a>
                <?php else: ?>
                    <a href="<?= e(url('login.php')) ?>" class="btn bg-[#D2DCEC] text-[#101D35] hover:bg-white py-2 px-4">Sign In</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main id="home" class="flex-1">
        <!-- Hero Section -->
        <section class="bg-[#101D35] text-white border-b border-[#34445D]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 sm:py-24 grid lg:grid-cols-12 gap-12 items-center">
                <div class="lg:col-span-7 space-y-6">
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#D2DCEC]"><?= e($instName) ?></p>
                    <h1 class="text-3xl sm:text-5xl font-bold leading-tight tracking-tight text-white">
                        <?= e($appName) ?>
                    </h1>
                    <p class="text-base sm:text-lg text-[#B8C7DC] max-w-2xl leading-relaxed">
                        A centralized academic platform where administrators manage ND1 and ND2 records and configurable identifier formats, lecturers author and grade coursework, and students draft and submit assignments against authoritative server deadlines.
                    </p>
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <a href="<?= e(url('login.php')) ?>" class="btn bg-[#D2DCEC] text-[#101D35] hover:bg-white px-6 py-3 font-semibold">Access Portal</a>
                        <a href="#features" class="btn border border-[#34445D] bg-[#172743] text-white hover:bg-[#263B60] px-6 py-3">Explore Capabilities</a>
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div class="bg-[#172743] border border-[#34445D] rounded-2xl p-6 sm:p-8 shadow-elevated space-y-5">
                        <div class="flex items-center justify-between border-b border-[#34445D] pb-4">
                            <span class="text-sm font-semibold text-white">System Integrity Highlights</span>
                            <span class="text-xs text-[#D2DCEC] font-medium">SRS v1.1</span>
                        </div>
                        <dl class="space-y-4 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-[#B8C7DC]">Supported Roles</dt>
                                <dd class="font-semibold text-white text-right">Admin · Lecturer · Student</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-[#B8C7DC]">Student Levels</dt>
                                <dd class="font-semibold text-white text-right">ND1 &amp; ND2</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-[#B8C7DC]">Deadline Authority</dt>
                                <dd class="font-semibold text-[#D2DCEC] text-right">Server-Side UTC Clock</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-[#B8C7DC]">Grading Workflow</dt>
                                <dd class="font-semibold text-white text-right">Hybrid Auto + Lecturer Review</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-[#B8C7DC]">Identifier Formats</dt>
                                <dd class="font-semibold text-white text-right">Configurable &amp; Audited</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>
        </section>

        <!-- About Section -->
        <section id="about" class="py-16 sm:py-20 bg-white dark:bg-[#101D35] border-b border-slate-200 dark:border-[#34445D]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid md:grid-cols-2 gap-10 items-start">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-[#263B60] dark:text-[#D2DCEC] mb-2">About the Platform</p>
                    <h2 class="text-2xl sm:text-3xl font-bold mb-4">Structured, transparent, and built for academic accountability</h2>
                    <p class="text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">
                        AMGS streamlines assignment administration across departments and programmes at <?= e($instName) ?>. Every submission receives a verifiable server-recorded timestamp and unique receipt reference, eliminating ambiguity around late or misplaced coursework.
                    </p>
                </div>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div class="card-muted p-5">
                        <h3 class="font-semibold text-sm mb-1.5">Zero Hard-Coded IDs</h3>
                        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">Staff IDs and matriculation patterns are managed by authorized administrators with full audit history.</p>
                    </div>
                    <div class="card-muted p-5">
                        <h3 class="font-semibold text-sm mb-1.5">Strict Deadline Policy</h3>
                        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">Submissions at or after the server deadline are rejected automatically with no discretionary overrides.</p>
                    </div>
                    <div class="card-muted p-5">
                        <h3 class="font-semibold text-sm mb-1.5">Preserved History</h3>
                        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">Format updates never rewrite existing IDs, and ND1-to-ND2 progression keeps prior enrolments and grades intact.</p>
                    </div>
                    <div class="card-muted p-5">
                        <h3 class="font-semibold text-sm mb-1.5">Protected Uploads</h3>
                        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">Attachments and student files are MIME-validated and served strictly through authorized download checks.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Features Section -->
        <section id="features" class="py-16 sm:py-20 bg-[#F5F7FB] dark:bg-[#0B1425]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="max-w-2xl mb-12">
                    <p class="text-xs font-semibold uppercase tracking-widest text-[#263B60] dark:text-[#D2DCEC] mb-2">Key Features</p>
                    <h2 class="text-2xl sm:text-3xl font-bold">Purpose-built tools for every academic role</h2>
                </div>
                <div class="grid md:grid-cols-3 gap-6">
                    <article class="card p-6 space-y-3">
                        <h3 class="font-bold text-lg">Administrator Control</h3>
                        <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">
                            Manage departments, programmes, courses, academic sessions, lecturer and ND1/ND2 records, bulk CSV imports with validation previews, configurable identifier formats, institutional deadline amendments, and immutable audit logs.
                        </p>
                    </article>
                    <article class="card p-6 space-y-3">
                        <h3 class="font-bold text-lg">Lecturer Assessment</h3>
                        <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">
                            Author assignments with MCQ, true/false, fill-in-the-blank, short answer, essay, and upload questions. Combine deterministic auto-marking with rubric-guided manual review, feedback, explicit result approval, and CSV reports.
                        </p>
                    </article>
                    <article class="card p-6 space-y-3">
                        <h3 class="font-bold text-lg">Student Workspace</h3>
                        <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">
                            Access enrolled course assignments, save drafts manually or automatically before the deadline, receive instant submission receipts with unique references, and view approved marks and lecturer feedback once published.
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <!-- How It Works -->
        <section id="how-it-works" class="py-16 sm:py-20 bg-white dark:bg-[#101D35] border-y border-slate-200 dark:border-[#34445D]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="max-w-2xl mb-12">
                    <p class="text-xs font-semibold uppercase tracking-widest text-[#263B60] dark:text-[#D2DCEC] mb-2">How It Works</p>
                    <h2 class="text-2xl sm:text-3xl font-bold">From setup to published results in four steps</h2>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <?php
                    $steps = [
                        ['01', 'Configure & Enrol', 'Administrators set academic sessions, identifier patterns, courses, lecturers, and student enrolments.'],
                        ['02', 'Create Assignments', 'Lecturers publish structured assignments with mark allocations, rubrics, opening times, and deadlines.'],
                        ['03', 'Draft & Submit', 'Students save work periodically as drafts and confirm final submission before the server deadline.'],
                        ['04', 'Grade & Publish', 'Objective questions auto-mark; lecturers review subjective answers, approve scores, and publish feedback.'],
                    ];
                    foreach ($steps as [$num, $title, $desc]):
                    ?>
                        <div class="card-muted p-6">
                            <span class="text-xs font-bold tracking-widest text-[#263B60] dark:text-[#D2DCEC]">STEP <?= $num ?></span>
                            <h3 class="font-bold text-base mt-2 mb-2"><?= e($title) ?></h3>
                            <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] leading-relaxed"><?= e($desc) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- Contact Section -->
        <section id="contact" class="py-16 bg-[#F5F7FB] dark:bg-[#0B1425]">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="card p-8 sm:p-10 grid md:grid-cols-2 gap-8 items-center">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-widest text-[#263B60] dark:text-[#D2DCEC] mb-2">Contact &amp; Support</p>
                        <h2 class="text-2xl font-bold mb-2">Need account access or assistance?</h2>
                        <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">
                            Public self-registration is disabled. Lecturer and student accounts are provisioned by the institution administrator. Contact the helpdesk for activation or technical support.
                        </p>
                    </div>
                    <dl class="space-y-3 text-sm">
                        <div class="flex flex-col sm:flex-row sm:justify-between gap-1 border-b border-slate-100 dark:border-[#34445D] pb-2.5">
                            <dt class="text-[#52627A] dark:text-[#B8C7DC]">Email</dt>
                            <dd class="font-medium"><?= e($contactEmail) ?></dd>
                        </div>
                        <div class="flex flex-col sm:flex-row sm:justify-between gap-1 border-b border-slate-100 dark:border-[#34445D] pb-2.5">
                            <dt class="text-[#52627A] dark:text-[#B8C7DC]">Phone</dt>
                            <dd class="font-medium"><?= e($contactPhone) ?></dd>
                        </div>
                        <div class="flex flex-col sm:flex-row sm:justify-between gap-1">
                            <dt class="text-[#52627A] dark:text-[#B8C7DC]">Campus</dt>
                            <dd class="font-medium sm:text-right"><?= e($contactAddress) ?></dd>
                        </div>
                    </dl>
                </div>
            </div>
        </section>
    </main>

    <footer class="bg-[#101D35] text-[#B8C7DC] border-t border-[#34445D] py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
            <span><?= e($footerText) ?></span>
            <a href="<?= e(url('login.php')) ?>" class="text-[#D2DCEC] hover:text-white font-medium">Portal Sign In</a>
        </div>
    </footer>
    <script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
