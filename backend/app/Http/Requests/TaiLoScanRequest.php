<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TaiLoScanRequest extends FormRequest
{
    public function authorize(): bool { return in_array($this->user()?->role, ['ADMIN', 'STAFF', 'STUDENT'], true); }

    public function rules(): array
    {
        return ['items' => ['required', 'array', 'min:1', 'max:20'], 'items.*' => ['array:id,phien_ban_cap_nhat,files'],
            'items.*.id' => ['required', 'integer', 'distinct'], 'items.*.phien_ban_cap_nhat' => ['required', 'integer', 'min:0'],
            'items.*.files' => ['required', 'array', 'min:1', 'max:20'], 'items.*.files.*' => ['required', 'file', 'max:10240']];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) return;
            $total = 0;
            foreach ($this->file('items', []) as $index => $item) {
                $bytes = 0;
                foreach ($item['files'] as $part => $file) {
                    $bytes += $file->getSize();
                    $single = new TaiGiayToRequest; $single->files->set('file', $file);
                    $fileValidator = \Illuminate\Support\Facades\Validator::make([], []);
                    foreach ($single->after() as $check) $check($fileValidator);
                    foreach ($fileValidator->errors()->all() as $error) $validator->errors()->add('items.'.$index.'.files.'.$part, $error);
                }
                if ($bytes > 10485760) $validator->errors()->add('items.'.$index.'.files', 'Mỗi loại giấy tờ tối đa 10 MB.');
                $total += $bytes;
            }
            if ($total > 20971520) $validator->errors()->add('items', 'Mỗi lượt gửi tối đa 20 MB. Có thể gửi phần còn lại trong lượt khác.');
        }];
    }
}
