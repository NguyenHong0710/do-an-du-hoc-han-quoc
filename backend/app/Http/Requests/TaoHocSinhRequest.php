<?php

namespace App\Http\Requests;

use App\Models\HocSinh;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class TaoHocSinhRequest extends FormRequest
{
    protected ?HocSinh $hocSinh = null;

    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'email:rfc', 'max:254', Rule::unique('nguoi_dung', 'email')],
            'password' => ['bail', 'required', ...$this->passwordRules(), 'confirmed'],
            'password_confirmation' => ['required', 'string'],
            'ho_ten' => ['required', 'string', 'max:255'],
            'so_dien_thoai' => ['nullable', 'string', 'max:20'],
            'ngay_sinh' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:today'],
            'gioi_tinh' => ['nullable', Rule::in(['NAM', 'NU', 'KHAC', 'KHONG_CUNG_CAP'])],
            'dia_chi' => ['nullable', 'string', 'max:255'],
            'cccd' => ['nullable', 'string', 'max:20', Rule::unique('hoc_sinh', 'cccd')],
            'nguoi_lien_he' => ['nullable', 'string', 'max:255'],
            'so_dien_thoai_nguoi_lien_he' => ['nullable', 'string', 'max:20'],
            'truong_da_tot_nghiep' => ['nullable', 'string', 'max:255'],
            'nam_tot_nghiep' => ['nullable', 'integer', 'between:1,65535'],
            'diem_trung_binh' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'thang_diem_gpa' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            'trinh_do_tieng_han' => ['nullable', 'string', 'max:255'],
            'trinh_do_topik' => ['nullable', 'integer', 'between:0,6'],
            'khoang_trong_hoc_tap' => ['nullable', 'integer', 'between:0,65535'],
            'thoi_diem_khai_bao' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'he_du_hoc_mong_muon_id' => ['nullable', 'integer', Rule::exists('he_du_hoc', 'id')],
            'nganh_mong_muon_id' => ['nullable', 'integer', Rule::exists('nganh_hoc', 'id')],
            'khu_vuc_mong_muon_id' => ['nullable', 'integer', Rule::exists('khu_vuc', 'id')],
            'ghi_chu_nguyen_vong' => ['nullable', 'string', 'max:16000'],
            'role' => ['missing'],
            'nguoi_dung_id' => ['missing'],
            'nguoi_dung' => ['missing'],
            'trang_thai' => ['missing'],
            'id' => ['missing'],
        ];
    }

    protected function passwordRules(): array
    {
        return ['string', Password::min(8)->letters()->numbers(),
            function (string $attribute, mixed $value, Closure $fail) {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Mật khẩu tối đa 72 byte và không chứa ký tự NUL.');
                }
            },
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $state = array_replace($this->hocSinh?->getAttributes() ?? [], $validator->validated());
            foreach (self::loiHocTap($state) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }

    /** Validate the resulting row, including unchanged values on a partial update. */
    public static function loiHocTap(array $state): array
    {
        $errors = [];
        $diem = $state['diem_trung_binh'] ?? null;
        $thang = $state['thang_diem_gpa'] ?? null;
        if (($diem === null) !== ($thang === null)) {
            $errors['diem_trung_binh'] = 'Điểm trung bình và thang GPA phải cùng có giá trị hoặc cùng null.';
        } elseif ($diem !== null && ($thang <= 0 || $thang > 100 || $diem < 0 || $diem > $thang)) {
            $errors['diem_trung_binh'] = 'Điểm trung bình phải từ 0 đến thang GPA; thang GPA lớn hơn 0 và tối đa 100.';
        }
        $moc = $state['thoi_diem_khai_bao'] ?? null;
        foreach (['truong_da_tot_nghiep', 'nam_tot_nghiep', 'diem_trung_binh', 'thang_diem_gpa', 'trinh_do_tieng_han', 'trinh_do_topik', 'khoang_trong_hoc_tap'] as $field) {
            if (($state[$field] ?? null) !== null && $moc === null) {
                $errors['thoi_diem_khai_bao'] = 'Cần mốc khai báo khi có thông tin học tập.';
                break;
            }
        }
        if ($moc !== null && ($state['nam_tot_nghiep'] ?? null) !== null && $state['nam_tot_nghiep'] > (int) substr($moc, 0, 4)) {
            $errors['nam_tot_nghiep'] = 'Năm tốt nghiệp không được vượt năm khai báo.';
        }

        return $errors;
    }

    public function messages(): array
    {
        return [
            'required' => 'Trường :attribute là bắt buộc.',
            'string' => 'Trường :attribute phải là chuỗi.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email đã được sử dụng. Vui lòng tìm học sinh hiện có trong danh sách trước khi tạo tài khoản mới.',
            'unique' => 'Giá trị :attribute đã được sử dụng.',
            'exists' => 'Giá trị :attribute không tồn tại trong danh mục tương ứng.',
            'integer' => 'Trường :attribute phải là số nguyên.',
            'numeric' => 'Trường :attribute phải là số.',
            'decimal' => 'Trường :attribute có tối đa hai chữ số thập phân.',
            'between' => 'Trường :attribute phải từ :min đến :max.',
            'max' => 'Trường :attribute vượt giới hạn :max.',
            'gt' => 'Trường :attribute phải lớn hơn :value.',
            'in' => 'Giá trị :attribute không hợp lệ.',
            'missing' => 'Không được gửi trường :attribute qua API này.',
            'date_format' => 'Trường :attribute phải là ngày hợp lệ YYYY-MM-DD.',
            'after_or_equal' => 'Trường :attribute không được trước :date.',
            'before_or_equal' => 'Ngày sinh không được ở tương lai.',
            'password.min' => 'Mật khẩu phải có ít nhất :min ký tự.',
            'password.letters' => 'Mật khẩu phải có chữ cái.',
            'password.numbers' => 'Mật khẩu phải có chữ số.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ];
    }
}
