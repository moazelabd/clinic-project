<?php
declare(strict_types=1);

/** SQL expression for a user's display name (profile name, else login name). */
const USER_DISPLAY = "COALESCE(NULLIF(u.full_name, ''), u.username)";

/** Users that belong to a group (sellers an admin can record a sale for). */
function group_members(PDO $pdo, int $gid): array
{
    $stmt = $pdo->prepare("SELECT id, COALESCE(NULLIF(full_name, ''), username) AS username, role FROM users WHERE group_id = :g ORDER BY username");
    $stmt->execute([':g' => $gid]);
    return $stmt->fetchAll();
}

/** Arabic words for an amount in Egyptian pounds, e.g. 3456.55 -> "ثلاثة آلاف ... جنيهًا مصريًا وخمسة وخمسون قرشًا". */
function amount_to_arabic_words(float $amount): string
{
    $amount = round($amount, 2);
    $pounds = (int)floor($amount);
    $piasters = (int)round(($amount - $pounds) * 100);
    $text = $pounds > 0 ? int_to_arabic($pounds) . ' ' . ar_counted($pounds, 'جنيه مصري', 'جنيهات مصرية', 'جنيهًا مصريًا') : 'صفر جنيه';
    if ($piasters > 0) {
        $text .= ' و' . int_to_arabic($piasters) . ' ' . ar_counted($piasters, 'قرش', 'قروش', 'قرشًا');
    }
    return $text;
}

/** Arabic counted-noun form: 3–10 → plural, 11–99 → accusative singular, else singular. */
function ar_counted(int $n, string $one, string $plural, string $acc): string
{
    $r = $n % 100;
    if ($r >= 3 && $r <= 10) return $plural;
    if ($r >= 11) return $acc;
    return $one;
}

function int_to_arabic(int $n): string
{
    if ($n === 0) return 'صفر';
    $scales = [
        [1000000000, 'مليار', 'ملياران', 'مليارات'],
        [1000000, 'مليون', 'مليونان', 'ملايين'],
        [1000, 'ألف', 'ألفان', 'آلاف'],
    ];
    $parts = [];
    foreach ($scales as [$value, $one, $two, $plural]) {
        if ($n >= $value) {
            $c = intdiv($n, $value);
            $n %= $value;
            if ($c === 1) $parts[] = $one;
            elseif ($c === 2) $parts[] = $two;
            else {
                $r = $c % 100;
                $word = ($r >= 3 && $r <= 10) ? $plural : (($r >= 11) ? $one . 'ًا' : $one);
                $parts[] = below_thousand_ar($c) . ' ' . $word;
            }
        }
    }
    if ($n > 0) $parts[] = below_thousand_ar($n);
    return implode(' و', $parts);
}

function below_thousand_ar(int $n): string
{
    $ones = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة',
             'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
    $tens = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
    $hundreds = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];
    $parts = [];
    if ($n >= 100) { $parts[] = $hundreds[intdiv($n, 100)]; $n %= 100; }
    if ($n > 0) {
        if ($n < 20) $parts[] = $ones[$n];
        else {
            $o = $n % 10;
            $parts[] = $o ? $ones[$o] . ' و' . $tens[intdiv($n, 10)] : $tens[intdiv($n, 10)];
        }
    }
    return implode(' و', $parts);
}
