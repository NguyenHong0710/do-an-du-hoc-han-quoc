<?php

namespace App\Http\Requests;

use App\Models\HocSinh;
use App\Support\QuyTacHoSoHocSinh;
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
            ...QuyTacHoSoHocSinh::rules(),
            'cho_phep_chinh_sua' => ['missing'],
            'hoan_tat_luc' => ['missing'],
            'phien_ban_ho_so' => ['missing'],
            'phien_ban_hien_tai' => ['missing'],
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
