<?php
declare(strict_types=1);

/**
 * Shared server-side validation helpers.
 */
function v_string(mixed $value, int $maxLength = 255): string
{
    $str = trim((string) ($value ?? ''));
    if ($maxLength > 0 && mb_strlen($str) > $maxLength) {
        $str = mb_substr($str, 0, $maxLength);
    }
    return $str;
}

function v_required(string $value): bool
{
    return trim($value) !== '';
}

function v_email(string $email): bool
{
    return $email !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function v_int(mixed $value, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    if (filter_var($value, FILTER_VALIDATE_INT) === false) {
        return null;
    }
    $num = (int) $value;
    if ($num < $min || $num > $max) {
        return null;
    }
    return $num;
}

function v_float(mixed $value, float $min = -INF, float $max = INF): ?float
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    $num = (float) $value;
    if ($num < $min || $num > $max || !is_finite($num)) {
        return null;
    }
    return round($num, 2);
}

function v_in(string $value, array $allowed): bool
{
    return in_array($value, $allowed, true);
}

function v_password_errors(string $password): array
{
    $errors = [];
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        $errors[] = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password)) {
        $errors[] = 'Password must include at least one letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must include at least one number.';
    }
    return $errors;
}

function v_phone(?string $phone): bool
{
    if ($phone === null || trim($phone) === '') {
        return true;
    }
    return (bool) preg_match('/^[0-9+\-\s()]{7,30}$/', trim($phone));
}
