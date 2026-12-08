<?php

namespace App\Support\HpAi;

use App\Models\Truong;

class Catalog
{
    public function schools(): array
    {
        // Same publication boundary as PublicTruongController; no student relations.
        return Truong::where('trang_thai', 'CONG_KHAI')->with([
            'khuVuc',
            'chuongTrinhTruong' => fn ($q) => $q->where('trang_thai', 'CONG_KHAI')->with(['heDuHoc', 'nganhHoc']),
        ])->orderBy('id')->get()->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->ten_truong, 'english' => $s->ten_tieng_anh,
            'code' => $s->ma_truong, 'region' => $s->khuVuc?->ten_khu_vuc ?? '',
            'address' => self::plain($s->dia_chi), 'website' => $s->website,
            'intro' => self::plain($s->gioi_thieu), 'dorm' => self::plain($s->thong_tin_ky_tuc_xa),
            'programs' => $s->chuongTrinhTruong->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->ten_chuong_trinh, 'system' => $p->heDuHoc?->ma_he,
                'year' => $p->nam_tuyen_sinh, 'month' => $p->thang_nhap_hoc,
                'gpa' => $p->gpa_toi_thieu, 'scale' => $p->thang_diem_gpa, 'topik' => $p->topik_toi_thieu,
                'fee_min' => $p->hoc_phi_tu, 'fee_max' => $p->hoc_phi_den,
                'currency' => $p->don_vi_tien, 'period' => $p->chu_ky_hoc_phi,
                'scholarship' => self::plain($p->thong_tin_hoc_bong),
                'conditions' => self::plain($p->dieu_kien_khac),
                'majors' => $p->nganhHoc->pluck('ten_nganh')->all(),
                'verified' => $p->da_xac_minh_day_du && !$p->can_danh_gia_thu_cong && !empty($p->nguon_du_lieu) && $p->ngay_xac_minh !== null,
                'verified_date' => $p->ngay_xac_minh?->format('Y-m-d'),
                'open' => $p->ngay_mo_don?->format('Y-m-d'), 'deadline' => $p->han_nop_ho_so?->format('Y-m-d'),
                'gap' => $p->khoang_trong_toi_da, 'graduate_from' => $p->nam_tot_nghiep_tu,
                'graduate_to' => $p->nam_tot_nghiep_den,
            ])->all(),
        ])->all();
    }

    public static function plain(?string $text): string
    {
        return trim(html_entity_decode(strip_tags($text ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function number(mixed $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
    }

    public static function fee(array $p): string
    {
        if ($p['fee_min'] === null || !$p['currency'] || !$p['period']) return 'Học phí cần nhân viên xác minh.';
        $amount = self::number($p['fee_min']);
        if ($p['fee_max'] !== null && (float) $p['fee_max'] !== (float) $p['fee_min']) $amount .= '–'.self::number($p['fee_max']);
        return 'Học phí tham khảo: '.$amount.' '.$p['currency'].'/'.match($p['period']) {
            'NAM' => 'năm', 'HOC_KY' => 'học kỳ', 'KHOA' => 'khóa', default => $p['period'],
        }.'.';
    }

    public function build(array $query, array $schools, array $previous): array
    {
        $c = $query['criteria']; $intent = $query['intent'];
        $cards = []; $paragraphs = $query['warnings']; $unknown = [];
        $named = $query['named'];
        $lookup = count($named) > 0 && in_array($intent, ['school','scholarship','dorm','program','tuition','compare']);
        $shortlist = [];
        $today = now('Asia/Ho_Chi_Minh')->format('Y-m-d');
        $thisMonth = now('Asia/Ho_Chi_Minh')->format('Y-m');
        if ($intent === 'compare' && !$named) {
            $paragraphs[] = 'Hãy chọn các trường bạn muốn đối chiếu trong bảng so sánh HP.';
        } elseif (isset($c['gpa']) && ($c['gpa'] < 0 || $c['gpa'] > ($c['scale'] ?? 10))) {
            $paragraphs = ['Bạn kiểm tra lại GPA giúp HP nhé. Điểm này đang vượt thang điểm bạn đã chọn.'];
        } elseif (isset($c['gpa']) && !isset($c['scale'])) {
            // Do not suggest schools against an ambiguous grading scale.
            $paragraphs = [];
        } elseif (in_array($intent, ['unknown','handoff','greeting'])) {
            if ($intent === 'unknown') $paragraphs = [];
            else $paragraphs[] = match($intent) {
                'handoff' => 'Bạn có thể để lại thông tin để nhân viên HP hỗ trợ. Chỉ khi bạn xác nhận gửi, HP mới lưu yêu cầu tư vấn.',
                'greeting' => 'HP có thể giúp bạn chọn trường, tìm hiểu chương trình, học phí và học bổng.',
                default => '',
            };
        } else {
            foreach ($schools as $s) {
                if ($named && !in_array($s['id'], $named, true)) continue;
                if (!$lookup && isset($c['region']) && $s['region'] !== $c['region']) continue;
                if (in_array($intent, ['list','school','dorm']) && (!$c || $lookup || $intent === 'dorm') && !$query['cheap']) {
                    $text = match($intent) {
                        'dorm' => $s['dorm'] ?: 'Thông tin ký túc xá cần được nhân viên HP xác minh.',
                        'school' => implode("\n", array_filter([$s['region'], !empty($s['address']) ? 'Địa chỉ: '.$s['address'] : '', mb_substr($s['intro'], 0, 900)])),
                        default => $s['region'].' · '.count($s['programs']).' chương trình công khai.',
                    };
                    $cards[] = ['school_id'=>$s['id'], 'title'=>$s['name'], 'url'=>'/truong-hoc/'.$s['id'], 'text'=>$text, 'status'=>'reference'];
                    continue;
                }
                foreach ($s['programs'] as $p) {
                    // Never treat an old intake as a current recommendation.
                    $past = sprintf('%04d-%02d', $p['year'], $p['month']) < $thisMonth || ($p['deadline'] && $p['deadline'] < $today);
                    if ($past) continue;
                    $missing = [];
                    if (!$lookup) {
                        if (isset($c['system']) && $p['system'] !== $c['system'] && !( $c['system'] === 'D2' && str_starts_with($p['system'] ?? '', 'D2-'))) continue;
                        if (isset($c['gpa'])) {
                            $scale = $c['scale'] ?? ($c['gpa'] > 4 ? 10 : null);
                            if ($scale === null) $missing[] = 'cần xác nhận thang điểm';
                            elseif ($p['gpa'] === null || $p['scale'] === null) $missing[] = 'chưa rõ điều kiện GPA';
                            elseif ((float) $p['scale'] !== (float) $scale) { $unknown['scale'] = true; continue; }
                            elseif ($c['gpa'] < (float) $p['gpa']) continue;
                            if (!isset($c['scale'])) $missing[] = 'chưa xác nhận thang GPA';
                        }
                        if (isset($c['topik'])) {
                            if ($p['topik'] === null) $missing[] = 'chưa rõ yêu cầu TOPIK';
                            elseif ($c['topik'] < $p['topik']) continue;
                        }
                        if (isset($c['budget'], $c['currency'], $c['period'])) {
                            if ($p['currency'] !== $c['currency'] || $p['period'] !== $c['period']) { $unknown['currency'] = true; continue; }
                            if ($p['fee_min'] === null || $p['fee_max'] === null) $missing[] = 'học phí chưa đầy đủ';
                            elseif ((float) $p['fee_min'] > $c['budget']) continue;
                            elseif ((float) $p['fee_max'] > $c['budget']) $missing[] = 'mức học phí cao nhất vượt ngân sách';
                        }
                    }
                    if (!$p['verified'] || !$p['verified_date'] || $p['verified_date'] > $today) $missing[] = 'chưa xác minh đầy đủ';
                    if (!$p['deadline'] || !$p['open']) $missing[] = 'cần xác nhận thời gian nhận hồ sơ';
                    elseif ($p['open'] > $today) $missing[] = 'chưa tới ngày mở hồ sơ';
                    if (($p['gap'] !== null || $p['graduate_from'] !== null || $p['graduate_to'] !== null)) $missing[] = 'cần đối chiếu thời điểm tốt nghiệp';
                    if ($p['conditions']) $missing[] = 'cần đánh giá điều kiện bổ sung';
                    if (!isset($c['gpa']) || !isset($c['topik'])) $missing[] = 'cần bổ sung thông tin học tập';

                    // Keep eligibility checks above separate from conversational presentation.
                    $shortlist[] = [
                        'school'=>$s, 'program'=>$p, 'status'=>count($missing) ? 'reference' : 'verified',
                        '_fee'=>(float)($p['fee_min'] ?? PHP_INT_MAX), '_group'=>$p['system'].'|'.$p['currency'].'|'.$p['period'],
                    ];
                }
            }
            if ($query['cheap']) usort($shortlist, fn($a,$b) => strcmp($a['_group'],$b['_group']) ?: $a['_fee'] <=> $b['_fee']);
            $cards = array_slice(array_merge($cards, CounselorReply::group($shortlist, $intent, $c)), 0, 3);
            if (!$cards) $paragraphs[] = 'Với các tiêu chí hiện tại, HP chưa tìm được chương trình phù hợp để gợi ý. Mình có thể thử điều chỉnh khu vực hoặc ngân sách nhé.';
            if ($query['cheap'] && $cards) $paragraphs[] = 'Mình cùng xem các mức học phí bên dưới nhé; mức theo năm và theo học kỳ cần cân nhắc riêng.';
            if (!$cards && isset($unknown['currency'])) $paragraphs[] = 'HP chưa có cơ sở để tự quy đổi học phí sang ngân sách này.';
        }
        $ids = array_values(array_unique(array_column($cards, 'school_id')));
        $compareIds = array_slice($named, 0, 3);
        $compareIds = array_values(array_intersect($compareIds, array_column($schools, 'id')));
        $compare = $intent === 'compare' ? '/so-sanh-truong'.(count($compareIds) >= 2 ? '?schools='.implode(',', $compareIds) : '') : null;
        if ($intent === 'compare') $paragraphs[] = count($compareIds) >= 2 ? 'Bạn có thể mở bảng so sánh HP với các trường bên dưới đã được chọn sẵn.' : 'Bạn muốn so sánh những trường nào? Chọn tối đa 3 trường trong bảng so sánh của HP.';

        $pending = ''; $question = '';
        if (in_array($intent, ['recommend','tuition'])) {
            [$pending,$question] = match(true) {
                isset($c['gpa'], $c['scale']) && $c['gpa'] > $c['scale'] => ['gpa', 'GPA chính xác của bạn là bao nhiêu ạ?'],
                isset($c['gpa']) && !isset($c['scale']) => ['scale', 'GPA của bạn theo thang 10 hay thang 4 ạ?'],
                isset($c['budget']) && !isset($c['currency']) => ['currency', 'Ngân sách học phí của bạn tính bằng VND, KRW hay USD?'],
                isset($c['budget']) && !isset($c['period']) => ['period', 'Ngân sách đó dành cho một năm hay một học kỳ?'],
                !isset($c['system']) => ['system', 'Bạn đang muốn học hệ tiếng D4-1 hay hệ chuyên ngành D2 ạ?'],
                !isset($c['region']) => ['region', 'Bạn ưu tiên khu vực nào ở Hàn Quốc?'],
                !isset($c['gpa']) => ['gpa', 'Điểm trung bình học tập của bạn là bao nhiêu và theo thang điểm nào?'],
                !isset($c['topik']) && ($c['system'] ?? '') !== 'D4-1' => ['topik', 'Hiện bạn đã có TOPIK cấp mấy, hay chưa có TOPIK?'],
                !isset($c['budget']) => ['budget', 'Bạn dự kiến dành bao nhiêu cho học phí mỗi năm ạ?'],
                default => ['', 'Bạn muốn tìm hiểu kỹ hơn trường nào trong các gợi ý này ạ?'],
            };
        } elseif (in_array($intent,['scholarship','dorm']) && !$named) {
            $pending = 'school'; $question = 'Bạn muốn tìm hiểu thông tin này của trường nào?';
        } elseif ($intent === 'greeting') {
            $question = 'Bạn đang quan tâm trường nào hoặc muốn bắt đầu từ điều kiện học tập của mình?';
        }
        if (!$question && !in_array($intent, ['handoff','unknown'])) $question = match($intent) {
            'scholarship' => 'Bạn muốn HP hỗ trợ xác minh học bổng cho kỳ tuyển sinh nào ạ?',
            'compare' => 'Bạn muốn ưu tiên điều kiện đầu vào hay học phí khi cân nhắc các trường ạ?',
            default => 'Bạn muốn tìm hiểu thêm về học phí hay điều kiện đầu vào ạ?',
        };
        $needsCounselor = $intent === 'unknown' || (!$cards && !$pending && in_array($intent, ['recommend','tuition']));
        if ($needsCounselor) { $paragraphs = []; $question = ''; }
        $profile = CounselorReply::profile($c);
        return [
            'profile'=>$profile,
            'note'=>$cards && in_array('reference', array_column($cards, 'status'), true)
                ? 'Thông tin mang tính tham khảo, điều kiện cụ thể có thể thay đổi theo kỳ tuyển sinh.' : '',
            'intent'=>$intent, 'criteria'=>$c, 'paragraphs'=>array_values(array_unique($paragraphs)),
            'cards'=>$cards, 'question'=>$question, 'pending'=>$pending,
            'compare_url'=>$compare, 'offer_handoff'=>in_array($intent,['unknown','handoff']) || (!$cards && in_array($intent,['recommend','tuition'])),
            'show_handoff'=>$intent === 'handoff',
            'schools'=>$ids ?: $named,
            'openings'=>$needsCounselor ? [
                'Mình chưa có đủ thông tin để trả lời câu hỏi này. Bạn muốn kết nối với nhân viên tư vấn HP không?',
                'Mình chưa có đủ thông tin để trả lời câu hỏi này. Bạn muốn kết nối với nhân viên tư vấn HP không?',
            ] : match($intent) {
                'handoff'=>['Được nhé, HP có thể tiếp nhận yêu cầu tư vấn của bạn.', 'Tôi sẽ giúp bạn kết nối với nhân viên HP.'],
                'greeting'=>['Chào bạn, tôi là Trợ lý AI Du học HP.', 'Chào bạn! Mình cùng tìm hiểu lộ trình du học phù hợp nhé.'],
                'scholarship'=>['Dạ, mình cùng xem thông tin học bổng của trường nhé.', 'Dạ, HP gửi bạn thông tin học bổng để tham khảo nhé.'],
                'tuition'=>['Dạ, {profile}mình cùng cân nhắc các mức học phí sau nhé.', 'Dạ, đây là các mức học phí để bạn tham khảo nhé.'],
                default=>$cards
                    ? ['Dạ, {profile}bạn có thể cân nhắc '.count($cards).' trường sau nhé.', 'Dạ, {profile}HP gợi ý '.count($cards).' trường để bạn tham khảo nhé.']
                    : ['Dạ, HP sẽ giúp bạn làm rõ thông tin này nhé.', 'Dạ, mình cùng xem thêm thông tin để chọn trường nhé.'],
            },
        ];
    }
}
