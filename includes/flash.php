<?php
declare(strict_types=1);

/**
 * Store a flash message in the session.
 * Supported types: success, error, warning, info
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['_flashes'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear all queued flash messages.
 * @return array<int, array{type:string, message:string}>
 */
function flash_pull(): array
{
    $messages = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($messages) ? $messages : [];
}

/**
 * Render queued flash alerts using design tokens.
 */
function flash_render(): string
{
    $messages = flash_pull();
    if ($messages === []) {
        return '';
    }
    $out = '<div class="space-y-2.5 mb-5" role="status" aria-live="polite">';
    foreach ($messages as $item) {
        $type = $item['type'];
        $cls = match ($type) {
            'success' => 'alert-success',
            'error'   => 'alert-danger',
            'warning' => 'alert-warning',
            default   => 'alert-info',
        };
        $out .= '<div class="' . $cls . ' flex items-start justify-between gap-3">';
        $out .= '<div class="text-sm font-medium">' . e($item['message']) . '</div>';
        $out .= '<button type="button" onclick="this.parentElement.remove()" class="text-current opacity-60 hover:opacity-100 leading-none text-lg" aria-label="Dismiss">&times;</button>';
        $out .= '</div>';
    }
    $out .= '</div>';
    return $out;
}
