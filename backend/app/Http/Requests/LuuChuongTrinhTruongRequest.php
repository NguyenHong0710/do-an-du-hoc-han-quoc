<?php

namespace App\Http\Requests;

use App\Models\ChuongTrinhTruong;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LuuChuongTrinhTruongRequest extends FormRequest
{
    protected ?ChuongTrinhTruong $chuongTrinh = null;

    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('don_vi_tien'))) {
            $this->merge(['don_vi_tien' => strtoupper(trim($this->input('don_vi_tien')))]);
        }
    }

    public function rules(): array
    {
        $this->chuongTrinh = $this->isMethod('PUT') ? ChuongTrinhTruong::findOrFail($this->route('id')) : null;
        $required = $this->chuongTrinh ? ['sometimes', 'required'] : ['required'];

        return [
            'ma_chuong_trinh' => [...$required, 'string', 'max:50', Rule::unique('chuong_trinh_truong', 'ma_chuong_trinh')->ignore($this->chuongTrinh?->id)],
            'ten_chuong_trinh' => [...$required, 'string', 'max:255'],
            'truong_id' => [...$required, 'integer', 'exists:truong,id'],
            'he_du_hoc_id' => [...$required, 'integer', 'exists:he_du_hoc,id'],
            'nganh_hoc_ids' => ['sometimes', 'array', 'list'],
            'nganh_hoc_ids.*' => ['required', 'integer', 'distinct', 'exists:nganh_hoc,id'],
            'nganh_hoc_id' => ['prohibited'],
            'hoc_phi' => ['prohibited'],
            'nam_tuyen_sinh' => [...$required, 'integer', 'between:1900,9999'],
            'thang_nhap_hoc' => [...$required, 'integer', 'between:1,12'],
            'gpa_toi_thieu' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'thang_diem_gpa' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            'topik_toi_thieu' => ['nullable', 'integer', 'between:0,6'],
            'nam_tot_nghiep_tu' => ['nullable', 'integer', 'between:1900,9999'],
            'nam_tot_nghiep_den' => ['nullable', 'integer', 'between:1900,9999'],
            'khoang_trong_toi_da' => ['nullable', 'integer', 'between:0,65535'],
            'hoc_phi_tu' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999999.99'],
            'hoc_phi_den' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999999.99'],
            'don_vi_tien' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'chu_ky_hoc_phi' => ['nullable', Rule::in(['KHOA_HOC', 'HOC_KY', 'NAM'])],
            'thong_tin_hoc_bong' => ['nullable', 'string', 'max:16000'],
            'ngay_mo_don' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'han_nop_ho_so' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'dieu_kien_khac' => ['nullable', 'string', 'max:16000'],
            'da_xac_minh_day_du' => ['sometimes', 'required', 'boolean'],
            'can_danh_gia_thu_cong' => ['sometimes', 'required', 'boolean'],
            'nguon_du_lieu' => ['nullable', 'url:http,https', 'max:2048'],
            'ngay_xac_minh' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $state = array_replace($this->chuongTrinh?->getAttributes() ?? [], $validator->validated());
            foreach (self::loiRangBuoc($state) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }

    /** Check the resulting row, including values preserved by a partial PUT. */
    public static function loiRangBuoc(array $state): array
    {
        $errors = [];
        $gpa = $state['gpa_toi_thieu'] ?? null;
        $thang = $state['thang_diem_gpa'] ?? null;
        if (($gpa === null) !== ($thang === null) || ($gpa !== null && ($thang <= 0 || $thang > 100 || $gpa < 0 || $gpa > $thang))) {
            $errors['gpa_toi_thieu'] = 'GPA và thang phải cùng có hoặc cùng null; 0 <= GPA <= thang <= 100, thang > 0.';
        }
        $hasFee = isset($state['hoc_phi_tu']) || isset($state['hoc_phi_den']);
        if ($hasFee !== isset($state['don_vi_tien']) || $hasFee !== isset($state['chu_ky_hoc_phi'])) {
            $errors['hoc_phi_tu'] = 'Có học phí thì cần tiền tệ và chu kỳ; không có học phí thì cả hai phải null.';
        }
        if (isset($state['hoc_phi_tu'], $state['hoc_phi_den']) && $state['hoc_phi_tu'] > $state['hoc_phi_den']) {
            $errors['hoc_phi_den'] = 'Học phí đến không được nhỏ hơn học phí từ.';
        }
        foreach ([['nam_tot_nghiep_tu', 'nam_tot_nghiep_den'], ['ngay_mo_don', 'han_nop_ho_so']] as [$from, $to]) {
            if (isset($state[$from], $state[$to]) && $state[$from] > $state[$to]) {
                $errors[$to] = 'Mốc kết thúc không được trước mốc bắt đầu.';
            }
        }
        if ($state['da_xac_minh_day_du'] ?? false) {
            foreach (['nguon_du_lieu', 'ngay_xac_minh'] as $field) {
                if (empty($state[$field])) {
                    $errors[$field] = 'Cần nguồn và ngày xác minh khi đã xác minh đầy đủ.';
                }
            }
        }
        if (($state['dieu_kien_khac'] ?? '') !== '' && ($state['dieu_kien_khac'] ?? null) !== null && ! ($state['can_danh_gia_thu_cong'] ?? true)) {
            $errors['can_danh_gia_thu_cong'] = 'Có điều kiện khác thì phải đánh giá thủ công.';
        }

        return $errors;
    }

    public function messages(): array
    {
        return [
            'array' => 'Danh sách ngành phải là mảng ID.',
            'list' => 'Danh sách ngành phải là một danh sách tuần tự.',
            'distinct' => 'Không chọn trùng ngành trong chương trình.',
            'prohibited' => 'Trường :attribute đã ngừng sử dụng; hãy dùng nganh_hoc_ids hoặc hoc_phi_tu/hoc_phi_den.',
            'required' => 'Trường :attribute là bắt buộc.',
            'string' => 'Trường :attribute phải là chuỗi.',
            'integer' => 'Trường :attribute phải là số nguyên.',
            'numeric' => 'Trường :attribute phải là số.',
            'decimal' => 'Trường :attribute có tối đa hai chữ số thập phân.',
            'between' => 'Trường :attribute phải từ :min đến :max.',
            'max' => 'Trường :attribute vượt giới hạn :max.',
            'gt' => 'Trường :attribute phải lớn hơn :value.',
            'exists' => 'Giá trị :attribute không tồn tại trong bảng tương ứng.',
            'unique' => 'Mã chương trình đã được sử dụng.',
            'in' => 'Giá trị :attribute không hợp lệ.',
            'boolean' => 'Trường :attribute phải là true/false hoặc 0/1.',
            'regex' => 'Tiền tệ phải có ba chữ cái, ví dụ KRW.',
            'date_format' => 'Trường :attribute phải là ngày hợp lệ YYYY-MM-DD.',
            'after_or_equal' => 'Trường :attribute không được trước :date.',
            'url' => 'Nguồn dữ liệu phải là URL HTTP hoặc HTTPS hợp lệ.',
        ];
    }
}
