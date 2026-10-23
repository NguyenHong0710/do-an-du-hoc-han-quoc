<?php
namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class TaiBoScanRequest extends TaiGiayToRequest
{
    public function rules(): array
    {
        $rules=['file'=>['required_without:files','prohibits:files','file','max:10240'],
            'files'=>['required_without:file','prohibits:file','array','min:1','max:20'],
            'files.*'=>['required','file','max:10240'],'phien_ban_cap_nhat'=>['required','integer','min:0']];
        foreach(array_diff(array_keys($this->all()),['file','files','phien_ban_cap_nhat']) as $key)$rules[$key]=['missing'];
        return $rules;
    }

    public function after(): array
    {
        return [function(Validator $validator) {
            if($validator->errors()->isNotEmpty())return;
            $files=$this->file('files')??[$this->file('file')];$total=0;
            foreach($files as $file){
                $total+=$file->getSize();
                // Reuse the same content, image dimensions and filename checks as legacy uploads.
                $single=new TaiGiayToRequest();$single->files->set('file',$file);
                foreach($single->after() as $check)$check($validator);
            }
            if($total>10485760)$validator->errors()->add('files','Tổng bộ scan không được vượt quá 10 MB.');
        }];
    }
}
