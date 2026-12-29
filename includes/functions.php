<?php
declare(strict_types=1);

/**
 * Escape HTML output safely.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application-relative URL accounting for XAMPP subdirectories.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    $base = rtrim(APP_BASE_URL, '/');
    if ($clean === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    return ($base !== '' ? $base : '') . '/' . $clean;
}

/**
 * Redirect to an app-relative path and exit.
 */
function redirect(string $path): never
{
    if (preg_match('#^https?://#i', $path)) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . url($path));
    }
    exit;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Send JSON response and exit.
 * @param array<string, mixed> $payload
 */
function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Fetch a system setting value with request-level caching.
 */
function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $stmt = db()->query('SELECT setting_key, setting_value FROM system_settings');
            foreach ($stmt->fetchAll() as $row) {
                $cache[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }
        } catch (Throwable) {
            // Allow graceful rendering if DB tables are not imported yet
            return $default;
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function clear_settings_cache(): void
{
    // Settings redirect after save so fresh request picks up new values.
}

function display_timezone(): DateTimeZone
{
    $tzName = setting('display_timezone', APP_DEFAULT_DISPLAY_TIMEZONE);
    try {
        return new DateTimeZone($tzName);
    } catch (Throwable) {
        return new DateTimeZone(APP_DEFAULT_DISPLAY_TIMEZONE);
    }
}

/**
 * Return current authoritative UTC timestamp formatted for MySQL DATETIME.
 */
function utc_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
}

function utc_now_obj(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('UTC'));
}

/**
 * Format a stored UTC datetime string into the institution's display timezone.
 */
function format_dt(?string $utcDateTime, string $format = 'd M Y, h:i A T'): string
{
    if ($utcDateTime === null || trim($utcDateTime) === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
        return $dt->setTimezone(display_timezone())->format($format);
    } catch (Throwable) {
        return e($utcDateTime);
    }
}

/**
 * Convert an HTML datetime-local input value (entered in institution timezone) to UTC SQL DATETIME.
 */
function local_input_to_utc(string $localInput): ?string
{
    $localInput = trim($localInput);
    if ($localInput === '') {
        return null;
    }
    try {
        $tz = display_timezone();
        $normalized = str_replace('T', ' ', $localInput);
        if (strlen($normalized) === 16) {
            $normalized .= ':00';
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized, $tz);
        if ($dt === false) {
            $dt = new DateTimeImmutable($localInput, $tz);
        }
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    } catch (Throwable) {
        return null;
    }
}

/**
 * Convert a stored UTC SQL DATETIME to HTML datetime-local input string in institution timezone.
 */
function utc_to_local_input(?string $utcDateTime): string
{
    if ($utcDateTime === null || trim($utcDateTime) === '') {
        return '';
    }
    try {
        $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
        return $dt->setTimezone(display_timezone())->format('Y-m-d\TH:i');
    } catch (Throwable) {
        return '';
    }
}

/**
 * Sanitize cell value to prevent CSV formula injection in spreadsheet apps.
 */
function csv_safe(mixed $value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Format marks neatly (strip unnecessary .00 trailing zeros).
 */
function format_marks(float|int|string|null $marks): string
{
    if ($marks === null || $marks === '') {
        return '—';
    }
    $val = (float) $marks;
    return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
}

/**
 * Compute pagination parameters.
 * @return array{page:int, per_page:int, total:int, total_pages:int, offset:int}
 */
function paginate_meta(int $total, int $page, int $perPage = DEFAULT_PAGE_SIZE): array
{
    $perPage = max(1, min(100, $perPage));
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    return [
        'page'        => $page,
        'per_page'    => $perPage,
        'total'       => $total,
        'total_pages' => $totalPages,
        'offset'      => ($page - 1) * $perPage,
    ];
}

/**
 * Render accessible pagination controls.
 * @param array{page:int, per_page:int, total:int, total_pages:int, offset:int} $meta
 * @param array<string, string|int> $extraQuery
 */
function render_pagination(array $meta, string $basePath, array $extraQuery = []): string
{
    if ($meta['total_pages'] <= 1) {
        return '';
    }
    $buildUrl = static function (int $p) use ($basePath, $extraQuery): string {
        $q = array_merge($extraQuery, ['page' => $p]);
        return url($basePath . '?' . http_build_query($q));
    };

    $html = '<nav class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-200 dark:border-[#34445D]" aria-label="Pagination">';
    $start = ($meta['page'] - 1) * $meta['per_page'] + 1;
    $end = min($meta['total'], $meta['page'] * $meta['per_page']);
    $html .= '<p class="text-sm text-[#52627A] dark:text-[#B8C7DC]">Showing <span class="font-semibold text-[#101D35] dark:text-white">' . $start . '–' . $end . '</span> of <span class="font-semibold text-[#101D35] dark:text-white">' . $meta['total'] . '</span></p>';
    $html .= '<div class="flex items-center gap-1.5">';
    if ($meta['page'] > 1) {
        $html .= '<a href="' . e($buildUrl($meta['page'] - 1)) . '" class="btn-secondary btn-sm">Previous</a>';
    }
    $from = max(1, $meta['page'] - 2);
    $to = min($meta['total_pages'], $meta['page'] + 2);
    for ($i = $from; $i <= $to; $i++) {
        $active = $i === $meta['page']
            ? 'bg-[#101D35] text-white dark:bg-[#D2DCEC] dark:text-[#101D35] border-[#101D35] dark:border-[#D2DCEC]'
            : 'bg-white dark:bg-[#172743] text-[#101D35] dark:text-white border-slate-300 dark:border-[#34445D] hover:bg-slate-50 dark:hover:bg-[#263B60]';
        $html .= '<a href="' . e($buildUrl($i)) . '" class="px-3 py-1.5 text-sm font-medium rounded-lg border ' . $active . '">' . $i . '</a>';
    }
    if ($meta['page'] < $meta['total_pages']) {
        $html .= '<a href="' . e($buildUrl($meta['page'] + 1)) . '" class="btn-secondary btn-sm">Next</a>';
    }
    $html .= '</div></nav>';
    return $html;
}

/**
 * Compute authoritative assignment availability status from status + UTC dates.
 * @param array<string, mixed> $assignment
 */
function assignment_effective_status(array $assignment): string
{
    $status = (string) ($assignment['status'] ?? ASSIGNMENT_DRAFT);
    if ($status === ASSIGNMENT_DRAFT || $status === ASSIGNMENT_CLOSED) {
        return $status;
    }
    $now = utc_now();
    $opens = (string) ($assignment['opens_at'] ?? '');
    $deadline = (string) ($assignment['deadline_at'] ?? '');
    if ($deadline !== '' && $now >= $deadline) {
        return ASSIGNMENT_CLOSED;
    }
    if ($opens !== '' && $now < $opens) {
        return ASSIGNMENT_SCHEDULED;
    }
    return ASSIGNMENT_OPEN;
}

/**
 * Return a human-readable Tailwind badge class for common statuses.
 */
function status_badge_class(string $status): string
{
    return match (strtolower($status)) {
        'active', 'open', 'results_published', 'approved', 'completed', 'success', 'enrolled' => 'badge-success',
        'draft', 'pending', 'pending_activation', 'planned', 'scheduled', 'awaiting_grading' => 'badge-info',
        'requires_review', 'grading_in_progress', 'awaiting_approval', 'on_leave', 'deferred', 'duplicate' => 'badge-warning',
        'suspended', 'closed', 'inactive', 'withdrawn', 'invalid', 'failed', 'dropped' => 'badge-danger',
        'graded' => 'badge-primary',
        default => 'badge-info',
    };
}

function status_label(string $status): string
{
    return SUBMISSION_STATUS_LABELS[$status]
        ?? GRADE_STATUS_LABELS[$status]
        ?? ucwords(str_replace('_', ' ', $status));
}

/**
 * Generate a safe random alphanumeric code for receipts etc.
 */
function generate_receipt_reference(): string
{
    $date = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd');
    $rand = strtoupper(bin2hex(random_bytes(4)));
    return "AMGS-REC-{$date}-{$rand}";
}

/**
 * Count unread notifications for a user (safe fallback if unavailable).
 */
function unread_notification_count(int $userId): int
{
    try {
        $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable) {
        return 0;
    }
}

/**
 * Build absolute URL (for one-time activation/reset links shown to admins).
 */
function absolute_url(string $path): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host . url($path);
}

/**
 * Fetch the full branding logo URL if configured and available.
 */
function institution_logo_url(): ?string
{
    $fileId = setting('institution_logo_file_id');
    if ($fileId === '' || !ctype_digit($fileId)) {
        return null;
    }
    return url('download.php?file_id=' . (int) $fileId . '&inline=1');
}

/**
 * Safe truncation for table previews.
 */
function str_preview(?string $text, int $length = 80): string
{
    $t = trim((string) ($text ?? ''));
    if (mb_strlen($t) <= $length) {
        return $t;
    }
    return rtrim(mb_substr($t, 0, $length - 1)) . '…';
}

/**
 * Group percentage scores into fixed grade bands for reports (SRS Section 14.2).
 *
 * @param array<int, float|int|string> $percentages Scores expressed as 0–100 percentages.
 * @return array<int, array{label:string, count:int, percent:float}> Bands with counts and share of total.
 */
function marks_distribution(array $percentages): array
{
    $bands = [
        'Below 40%'     => [0.0, 40.0],
        '40% – 49%'     => [40.0, 50.0],
        '50% – 59%'     => [50.0, 60.0],
        '60% – 69%'     => [60.0, 70.0],
        '70% and above' => [70.0, INF],
    ];
    $counts = array_fill_keys(array_keys($bands), 0);
    $total = 0;

    foreach ($percentages as $p) {
        if (!is_numeric($p)) {
            continue;
        }
        $value = (float) $p;
        foreach ($bands as $label => [$min, $max]) {
            if ($value >= $min && $value < $max) {
                $counts[$label]++;
                $total++;
                break;
            }
        }
    }

    $result = [];
    foreach ($counts as $label => $count) {
        $result[] = [
            'label'   => $label,
            'count'   => $count,
            'percent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
        ];
    }
    return $result;
}
