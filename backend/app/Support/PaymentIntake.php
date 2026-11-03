<?php
namespace App\Support;

/** Local issuance gate only. Webhook receipt and reconciliation never acquire this gate. */
final class PaymentIntake
{
    public const MESSAGE = 'HP đang tạm ngừng cấp QR mới. Giao dịch đã chuyển vẫn được tiếp nhận và đối soát; vui lòng không chuyển thêm tiền.';
    public static function path(): string { return storage_path('app/private/payment-intake.json'); }
    public static function inspect(string $path, string $mode, callable $callback): mixed
    {
        $closed = ['open'=>false,'until'=>null];
        if (!file_exists($path)) return $callback(in_array($mode,['simulation','sandbox'],true) ? ['open'=>true,'until'=>null] : $closed);
        $f = @fopen($path,'rb');
        if (!$f) return $callback($closed);
        try {
            if (!flock($f,LOCK_SH | LOCK_NB)) return $callback($closed);
            $raw = stream_get_contents($f,4097);
            $s = json_decode($raw,true);
            if (is_array($s) && ($s['version']??null)===2) {
                $policy=$s['recovery_policy_id']??'';
                $healthy=($s['open']??false)===true && is_string($policy) && SePayRecovery::uuid($policy)
                    && SePayRecovery::healthy(dirname($path).'/sepay-recovery/state.json',$policy);
                return $callback($healthy ? ['open'=>true,'until'=>null] : $closed);
            }
            $now = time();
            $valid = strlen($raw)<=4096 && is_array($s) && ($s['version']??null)===1
                && ($s['open']??null)===true && is_int($s['opened_at']??null) && is_int($s['until']??null)
                && $s['opened_at']<=$now && $s['until']>$now && $s['until']-$s['opened_at']<=43200;
            return $callback($valid ? ['open'=>true,'until'=>gmdate('Y-m-d\TH:i:s\Z',$s['until'])] : $closed);
        } finally { flock($f,LOCK_UN); fclose($f); }
    }
    public static function status(): array
    {
        return self::inspect(self::path(),(string)config('payments.mode'),fn($s)=>$s);
    }
    public static function openContinuous(string $path, string $policyId, string $operator, string $reason): void
    {
        if (!SePayRecovery::uuid($policyId) || trim($operator)==='' || trim($reason)==='' || strlen($operator)>100 || strlen($reason)>300
            || !is_dir(dirname($path)) || is_link($path)
            || !SePayRecovery::healthy(dirname($path).'/sepay-recovery/state.json',$policyId)) {
            throw new \RuntimeException('Recovery must be healthy on this boot before continuous QR approval.');
        }
        $f=fopen($path,'c+b');
        if(!$f) throw new \RuntimeException('Cannot open intake gate.');
        try {
            $deadline=microtime(true)+10;
            while(!flock($f,LOCK_EX|LOCK_NB)) {
                if(microtime(true)>$deadline)throw new \RuntimeException('Issuance still running; continuous approval not saved.');
                usleep(50000);
            }
            if(!SePayRecovery::healthy(dirname($path).'/sepay-recovery/state.json',$policyId))throw new \RuntimeException('Recovery changed; QR remains closed.');
            $raw=json_encode(['version'=>2,'open'=>true,'recovery_policy_id'=>$policyId,'operator'=>$operator,'reason'=>$reason,'changed_at'=>gmdate('c')],JSON_THROW_ON_ERROR);
            rewind($f);
            if(!ftruncate($f,0)||fwrite($f,$raw)!==strlen($raw)||!fflush($f))throw new \RuntimeException('Gate write failed; verify status.');
        } finally {flock($f,LOCK_UN);fclose($f);}
    }
    public static function change(string $path, bool $open, ?int $until, string $operator, string $reason): void
    {
        $now=time();
        if (trim($operator)==='' || trim($reason)==='' || strlen($operator)>100 || strlen($reason)>300
            || ($open && (!$until || $until <= $now || $until > $now+43200))) throw new \InvalidArgumentException('Operator/reason required; opening must expire within 12 hours.');
        if (!is_dir(dirname($path)) || is_link($path)) throw new \RuntimeException('Prepare a private directory without links first.');
        $f=@fopen($path,'c+b');
        if(!$f) throw new \RuntimeException('Cannot open gate file.');
        try {
            $deadline=microtime(true)+10;
            while(!flock($f,LOCK_EX|LOCK_NB)) {
                if(microtime(true)>$deadline) throw new \RuntimeException('Issuance still running; pause not confirmed. Retry and verify status.');
                usleep(50000);
            }
            $s=['version'=>1,'open'=>$open,'opened_at'=>$now,'until'=>$open?$until:null,
                'operator'=>$operator,'reason'=>$reason,'changed_at'=>gmdate('c',$now)];
            $raw=json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            rewind($f);
            if(!ftruncate($f,0) || fwrite($f,$raw)!==strlen($raw) || !fflush($f)) throw new \RuntimeException('Gate write failed; verify status before proceeding.');
        } finally { flock($f,LOCK_UN); fclose($f); }
    }
}
