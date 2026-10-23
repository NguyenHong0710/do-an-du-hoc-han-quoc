<?php
namespace App\Support;

use App\Models\PhienBanGiayTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Immutable ordered scan set. Its manifest is checksummed by the existing version row. */
class BoScan
{
    public const MIME = 'application/vnd.hp.scan+json';

    public static function store(array $uploads, string $prefix, callable $commit): mixed
    {
        if (count($uploads) === 1) return FileGiayTo::store($uploads[0], $prefix, $commit);
        $disk = Storage::disk(FileGiayTo::DISK);$path = $prefix.'/'.Str::uuid().'.json';$paths = [$path];$files = [];
        try {
            foreach ($uploads as $upload) {
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath());
                $ext = ['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'][$mime];
                $filePath = $prefix.'/'.Str::uuid().'.'.$ext;$paths[] = $filePath;
                if (!$disk->putFileAs($prefix, $upload, basename($filePath))) throw new \RuntimeException('Không lưu được bộ scan.');
                $files[] = ['duong_dan_file'=>$filePath,'ten_file_goc'=>preg_replace('/[\x00-\x1F\x7F]/u','',basename(str_replace('\\','/',$upload->getClientOriginalName()))),
                    'mime_type'=>$mime,'kich_thuoc'=>$upload->getSize(),'sha256'=>hash_file('sha256',$upload->getRealPath())];
            }
            $json = json_encode(['format'=>1,'files'=>$files], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (!$disk->put($path,$json)) throw new \RuntimeException('Không lưu được bộ scan.');
            return $commit(['disk'=>FileGiayTo::DISK,'duong_dan_file'=>$path,'ten_file_goc'=>'Bộ scan · '.count($files).' file',
                'mime_type'=>self::MIME,'kich_thuoc'=>array_sum(array_column($files,'kich_thuoc')),'sha256'=>hash('sha256',$json),'trang_thai_duyet'=>'CHO_DUYET']);
        } catch (Throwable $e) {
            try { if (!PhienBanGiayTo::where('disk',FileGiayTo::DISK)->where('duong_dan_file',$path)->exists()) $disk->delete($paths); }
            catch (Throwable $cleanup) { report($cleanup); }
            throw $e;
        }
    }

    public static function files(PhienBanGiayTo $version, string $prefix, bool $verifyBytes = false): array
    {
        if ($version->disk !== FileGiayTo::DISK || $version->mime_type !== self::MIME
            || !preg_match('#^'.preg_quote($prefix,'#').'/[a-f0-9-]{36}\.json$#D',$version->duong_dan_file)) return [];
        try {
            $disk = Storage::disk(FileGiayTo::DISK);
            if ($disk->size($version->duong_dan_file)>65536) return [];
            $json=$disk->get($version->duong_dan_file);
            if (!hash_equals($version->sha256,hash('sha256',$json))) return [];
            $set=json_decode($json,true,flags:JSON_THROW_ON_ERROR);$files=$set['files']??[];
            if (($set['format']??null)!==1 || count($files)<2 || count($files)>20 || !array_is_list($files)) return [];
            $paths=[];
            foreach ($files as $file) {
                if (array_diff(['duong_dan_file','ten_file_goc','mime_type','kich_thuoc','sha256'],array_keys($file))) return [];
                $part=new PhienBanGiayTo(['disk'=>FileGiayTo::DISK,...$file]);
                if ($part->mime_type===self::MIME || !FileGiayTo::validPath($part,$prefix) || $part->kich_thuoc<1 || $part->kich_thuoc>10485760) return [];
                if ($verifyBytes && !RaSoatNopTruong::validFile($part,$prefix)) return [];
                $paths[]=$part->duong_dan_file;
            }
            if (count(array_unique($paths))!==count($files) || array_sum(array_column($files,'kich_thuoc')) !== (int)$version->kich_thuoc || $version->kich_thuoc>10485760) return [];
            return $files;
        } catch (Throwable) { return []; }
    }
}
