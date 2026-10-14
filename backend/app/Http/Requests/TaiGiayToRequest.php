<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TaiGiayToRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['ADMIN', 'STAFF', 'STUDENT'], true);
    }

    public function rules(): array
    {
        $rules = ['file' => ['required', 'file', 'max:10240'], 'phien_ban_cap_nhat' => ['required', 'integer', 'min:0']];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $key) {
            $rules[$key] = ['missing'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $file = $this->file('file');
            $path = $file->getRealPath();
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $extensions = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'application/pdf' => ['pdf']];
            $ext = strtolower($file->getClientOriginalExtension());
            if (! isset($extensions[$mime]) || ! in_array($ext, $extensions[$mime], true)
                || filesize($path) < 1 || filesize($path) > 10485760 || mb_strlen($file->getClientOriginalName()) > 255) {
                $validator->errors()->add('file', 'Chỉ nhận JPG/JPEG, PNG, PDF đúng nội dung và đuôi file, tối đa 10 MB.');

                return;
            }
            if ($mime !== 'application/pdf') {
                $dimensions = @getimagesize($path);
                if (! $dimensions || $dimensions[0] > 6000 || $dimensions[1] > 6000 || $dimensions[0] * $dimensions[1] > 24000000) {
                    $validator->errors()->add('file', 'Ảnh phải hợp lệ, tối đa 6000 px mỗi chiều và 24 triệu điểm ảnh.');
                }
            } elseif (! preg_match('/^%PDF-\d\.\d/', file_get_contents($path, false, null, 0, 8))) {
                $validator->errors()->add('file', 'Nội dung PDF không hợp lệ.');
            }
        }];
    }

    public function messages(): array
    {
        return ['file.max' => 'File không được vượt quá 10 MB.', 'file.uploaded' => 'Không tải được file. Kiểm tra dung lượng và thử lại.',
            'missing' => 'Không được gửi trường :attribute qua thao tác này.'];
    }
}
