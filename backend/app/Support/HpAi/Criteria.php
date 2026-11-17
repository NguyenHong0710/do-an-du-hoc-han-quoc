<?php

namespace App\Support\HpAi;

use Illuminate\Support\Str;

final class Criteria
{
    public static function normalize(string $text): string
    {
        return strtolower(Str::ascii($text, 'vi'));
    }

    public function extract(string $message, array $previous, array $schools): array
    {
        $s = self::normalize($message);
        $reset = (bool) preg_match('/bat dau lai|xoa (het |cac )?dieu kien|tu van lai tu dau/', $s);
        $c = $reset ? [] : ($previous['criteria'] ?? []);
        $pending = $reset ? '' : ($previous['pending'] ?? '');
        $changed = false;
        $warnings = [];
        if (preg_match('/(?:gpa|diem trung binh|diem tb|hoc luc|diem hoc ba)\s*(?:(?:cua em|cua minh|cua toi|la|duoc|:)\s*)*(\d{1,2}(?:[.,]\d{1,2})?)/', $s, $m) || ($pending === 'gpa' && preg_match('/^(\d{1,2}(?:[.,]\d{1,2})?)(?:\s|\/|$)/', $s, $m))) {
            $gpa = (float) str_replace(',', '.', $m[1]);
            $c['gpa'] = $gpa;
            $changed = true;
            // Vietnamese admissions scores above 4 default to /10; explicit scales always win.
            if (preg_match('/(?:\/|thang(?: diem)?\s*)(4|10)\b/', $s, $scale)) $c['scale'] = (int) $scale[1];
            elseif (!isset($c['scale']) && (($gpa > 4 && $gpa <= 10) || preg_match('/thpt|hoc ba|cap 3|pho thong/', $s))) $c['scale'] = 10;
        }
        if (preg_match('/(?:thang(?: diem)?\s*|\/)(4|10)\b/', $s, $m)) { $c['scale'] = (int) $m[1]; $changed = true; }
        if ($pending === 'scale' && preg_match('/^(4|10)[.! ]*$/', $s, $m)) { $c['scale'] = (int)$m[1]; $changed = true; }
        // Also normalize conversations opened before the Vietnamese default was introduced.
        if (isset($c['gpa']) && !isset($c['scale']) && $c['gpa'] > 4 && $c['gpa'] <= 10) $c['scale'] = 10;
        if (isset($c['gpa']) && ($c['gpa'] < 0 || $c['gpa'] > ($c['scale'] ?? 10))) $warnings[] = 'GPA chưa phù hợp với thang điểm. Bạn hãy kiểm tra lại điểm giúp tôi.';

        foreach ($schools as $school) {
            if (str_contains($s, self::normalize($school['region'])) || ($school['region'] === 'Busan' && str_contains($s, 'pusan'))) { $c['region'] = $school['region']; $changed = true; }
        }
        if (preg_match('/(?:bat ky|khong gioi han|khong quan trong|bo loc|tat ca) khu vuc|khu vuc nao cung/', $s)) { unset($c['region']); $changed = true; }
        if (preg_match('/\bd\s*([24])\s*[- ]?\s*([1234])?\b/', $s, $m)) {
            $c['system'] = 'D'.$m[1].(!empty($m[2]) ? '-'.$m[2] : '');
            $changed = true;
        } elseif (str_contains($s, 'hoc tieng')) { $c['system'] = 'D4-1'; $changed = true; }
        elseif (str_contains($s, 'cao dang') && !str_contains($s, 'myongji') && !str_contains($s, 'kyungnam')) { $c['system'] = 'D2-1'; $changed = true; }
        if (preg_match('/topik\s*(?:cap|bac|level|la|:)?\s*([0-6])\b/', $s, $m)) { $c['topik'] = (int) $m[1]; $changed = true; }
        elseif (preg_match('/(?:chua co|khong co|chua thi)\s*(?:chung chi\s*)?topik/', $s)) { $c['topik'] = 0; $changed = true; }
        $budgetInput = $pending === 'budget' && preg_match('/^\d/', $s) ? 'ngan sach '.$s : $s;
        if (preg_match('/(?:ngan sach|hoc phi|toi da|duoi|khoang|tam)\s*(?:la|duoc|:)?\s*(\d+(?:[.,]\d+)?)\s*(trieu|tr|ty|nghin|ngan)?\s*(krw|won|vnd|dong|usd|do la)?/', $budgetInput, $m)) {
            $amount = (float) str_replace(',', '.', $m[1]);
            $unit = $m[2] ?? '';
            $amount *= match($unit) { 'trieu', 'tr' => 1000000, 'ty' => 1000000000, 'nghin', 'ngan' => 1000, default => 1 };
            $c['budget'] = $amount;
            unset($c['currency'], $c['period']);
            $changed = true;
        }
        if (isset($c['budget'])) {
            if (preg_match('/\b(krw|won|vnd|dong|usd|do la)\b/', $s, $m)) {
                $changed = true;
                $c['currency'] = match($m[1]) { 'krw','won' => 'KRW', 'vnd','dong' => 'VND', default => 'USD' };
            }
            if (preg_match('/(?:moi|mot|\/|theo)\s*(?:hoc )?ky|hoc ky/', $s)) { $c['period'] = 'HOC_KY'; $changed = true; }
            elseif (preg_match('/(?:moi|mot|\/|theo)\s*nam|ca nam/', $s)) { $c['period'] = 'NAM'; $changed = true; }

        }

        $named = [];
        foreach ($schools as $school) {
            $aliases = [$school['name'], $school['english'], $school['code']];
            foreach (['yeungnam','yonsei','kyungnam','nambu','daeshin','myongji','daegu catholic'] as $alias) {
                if (str_contains(self::normalize($school['name'].' '.$school['english']), $alias)) $aliases[] = $alias;
            }
            if (str_contains(self::normalize($school['name']), 'ngoai ngu busan')) array_push($aliases, 'ngoai ngu busan', 'bufs');
            foreach (array_filter($aliases) as $alias) {
                $alias = self::normalize($alias);
                if (strlen($alias) >= 3 && str_contains($s, $alias)) { $named[] = $school['id']; break; }
            }
        }
        $intent = match(true) {
            (bool) preg_match('/nhan vien|tu van vien|gap nguoi|goi lai|lien he tu van/', $s) => 'handoff',
            (bool) preg_match('/so sanh|khac nhau/', $s) => 'compare',
            str_contains($s, 'hoc bong') => 'scholarship',
            (bool) preg_match('/ky tuc|ktx|cho o/', $s) => 'dorm',
            (bool) preg_match('/hoc phi|chi phi|ngan sach|re nhat|gia thap/', $s) => 'tuition',
            (bool) preg_match('/nganh|dao tao|chuong trinh/', $s) => 'program',
            (bool) preg_match('/dieu kien|tuyen sinh|topik|gpa|phu hop|chon truong|goi y/', $s) || $changed => 'recommend',
            count($named) > 0 => 'school',
            (bool) preg_match('/truong nao|nhung truong|danh sach truong|co truong/', $s) => 'list',
            (bool) preg_match('/^(xin chao|chao|hello|hi|cam on|thank)/', $s) => 'greeting',
            default => 'unknown',
        };
        if (($previous['offer_handoff'] ?? false) && empty($previous['pending']) && preg_match('/^(?:em |minh |toi )?(dong y|vang|da|duoc|ok|co|muon)(?: nhe| a| ah)?[.! ]*$/', $s) && !$changed) $intent = 'handoff';
        if (!$named && preg_match('/truong (nay|do|vua)|hai truong|cac truong tren/', $s) && count($previous['schools'] ?? []) <= 2) $named = $previous['schools'] ?? [];
        if ($intent === 'compare' && !$named && count($previous['schools'] ?? []) === 2) $named = $previous['schools'];
        if (!$named && in_array($intent, ['scholarship','dorm','program']) && count($previous['schools'] ?? []) === 1) $named = $previous['schools'];
        return ['criteria' => $c, 'intent' => $intent, 'named' => array_values(array_unique($named)),
            'warnings' => $warnings, 'reset' => $reset,
            'cheap' => (bool) preg_match('/thap|re|tiet kiem/', $s),
        ];
    }
}
