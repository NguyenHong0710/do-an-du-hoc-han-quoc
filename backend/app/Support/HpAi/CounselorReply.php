<?php

namespace App\Support\HpAi;

/** Formats only programs that have already passed Catalog's eligibility filters. */
final class CounselorReply
{
    public static function profile(array $criteria): string
    {
        $parts = [];
        if (isset($criteria['gpa'])) {
            $gpa = number_format((float)$criteria['gpa'], 2, '.', '');
            $gpa = rtrim($gpa, '0');
            if (str_ends_with($gpa, '.')) $gpa .= '0';
            $parts[] = 'GPA '.$gpa.(isset($criteria['scale']) ? '/'.$criteria['scale'] : '');
        }
        if (isset($criteria['system'])) $parts[] = 'hệ '.$criteria['system'];
        if (isset($criteria['region'])) $parts[] = 'mong muốn học ở '.$criteria['region'];
        return $parts ? 'với '.implode(' và ', $parts).', ' : '';
    }

    public static function group(array $candidates, string $intent, array $criteria): array
    {
        $groups = [];
        foreach ($candidates as $candidate) $groups[$candidate['school']['id']][] = $candidate;
        // Fully checked options come first. Equal groups retain catalog/fee order, not an invented prestige ranking.
        uasort($groups, fn($a, $b) => self::verified($b) <=> self::verified($a));
        $cards = [];
        foreach ($groups as $entries) {
            $school = $entries[0]['school'];
            $programs = array_column($entries, 'program');
            $lines = [$school['region']];
            if ($intent === 'scholarship') {
                $scholarships = [];
                $missing = [];
                foreach ($programs as $program) {
                    if ($program['scholarship']) $scholarships[$program['scholarship']][] = $program['system'];
                    else $missing[] = $program['system'];
                }
                foreach ($scholarships as $text => $systems) $lines[] = implode(', ', array_unique($systems)).': '.$text;
                if ($missing) $lines[] = 'Chưa có chính sách học bổng cụ thể cho '.implode(', ', array_unique($missing)).'. HP có thể giúp bạn xác minh theo kỳ tuyển sinh.';
            } else {
                $gpas = [];
                foreach ($programs as $program) {
                    $label = $program['gpa'] !== null && $program['scale'] !== null
                        ? 'GPA từ '.Catalog::number($program['gpa']).'/'.Catalog::number($program['scale'])
                        : 'cần tìm hiểu thêm điều kiện GPA';
                    $gpas[$label][] = $program['system'];
                }
                foreach ($gpas as $label => $systems) $lines[] = implode(' & ', array_unique($systems)).': '.$label.'.';
                if ($intent === 'tuition' || isset($criteria['budget'])) {
                    $fees = [];
                    foreach ($programs as $program) $fees[Catalog::fee($program)][] = $program['system'];
                    foreach ($fees as $fee => $systems) $lines[] = implode(' & ', array_unique($systems)).' — '.$fee;
                }
                if (isset($criteria['topik']) || str_starts_with($criteria['system'] ?? '', 'D2')) {
                    $topiks = [];
                    foreach ($programs as $program) if ($program['topik'] !== null && $program['topik'] > 0) $topiks[$program['topik']][] = $program['system'];
                    foreach ($topiks as $topik => $systems) $lines[] = implode(' & ', array_unique($systems)).': TOPIK từ cấp '.$topik.'.';
                }
                if ($intent === 'program') {
                    foreach ($programs as $program) if ($program['majors']) $lines[] = $program['system'].': '.implode(', ', $program['majors']).'.';
                }
            }
            $cards[] = [
                'school_id'=>$school['id'], 'program_ids'=>array_column($programs, 'id'),
                'title'=>$school['name'], 'url'=>'/truong-hoc/'.$school['id'],
                'text'=>implode("\n", array_unique($lines)),
                'status'=>self::verified($entries) ? 'verified' : 'reference',
            ];
        }
        return $cards;
    }

    private static function verified(array $entries): bool
    {
        return !in_array('reference', array_column($entries, 'status'), true);
    }
}