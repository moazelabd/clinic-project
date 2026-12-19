<?php
declare(strict_types=1);
/**
 * Runtime settings shared by every page and API (loaded right after config.php):
 *  - Cairo time for both PHP and MySQL, so invoice times, "today" and date filters agree
 *  - errors go to the log, never to the visitor
 *  - fallback if the server's PHP has no mbstring extension
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');

date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Africa/Cairo');
// Numeric offset (e.g. +02:00 / +03:00 in summer) works even when MySQL has no time-zone tables.
$pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s, ?string $enc = null): int { return (int)preg_match_all('/./us', $s); }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $length = null, ?string $enc = null): string
    {
        preg_match_all('/./us', $s, $m);
        return implode('', array_slice($m[0], $start, $length));
    }
}
