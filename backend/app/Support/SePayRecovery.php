<?php
namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** CLI recovery only. No provider mutations, no fabricated webhook HTTP requests. */
final class SePayRecovery
{
    public const API = 'https://userapi.sepay.vn/v2/';
    public static function directory(): string { return storage_path('app/private/sepay-recovery'); }
    public static function uuid(string $s): bool { return preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/Di',$s) === 1; }
    private static function check(bool $ok, string $code): void { if (!$ok) throw new RuntimeException($code); }

    public static function save(string $path, array $data): void
    {
        $tmp = $path.'.'.bin2hex(random_bytes(5)).'.tmp';
        $raw = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        self::check(file_put_contents($tmp,$raw,LOCK_EX) === strlen($raw),'STATE_WRITE_FAILED');
        if (!rename($tmp,$path)) { @unlink($tmp); throw new RuntimeException('STATE_REPLACE_FAILED'); }
    }

    /** Fixed GET allowlist; neither caller nor pagination links can change the host. */
    public static function page(string $resource, string $token, array $query): array
    {
        self::check(in_array($resource,['transactions','bank-accounts'],true),'API_RESOURCE_REJECTED');
        self::check(strlen($token)>=16 && strlen($token)<=4096 && !preg_match('/[\x00-\x20\x7f]/',$token),'API_TOKEN_INVALID');
        $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)
            ->withOptions(['allow_redirects'=>false,'verify'=>true])->get(self::API.$resource,$query);
        self::check($response->status()===200,'API_HTTP_'.$response->status());
        $data = json_decode($response->body(),true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
        self::check(($data['status']??null)==='success' && is_array($data['data']??null) && array_is_list($data['data']),'API_RESPONSE_INVALID');
        return $data;
    }

    public static function bank(string $token): string
    {
        $matches=[];
        for($page=1;$page<=100;$page++) {
            $r=self::page('bank-accounts',$token,['per_page'=>100,'page'=>$page]);
            foreach($r['data'] as $bank) {
                if(($bank['account_number']??null)!==config('payments.account_number')) continue;
                self::check(in_array($bank['bank_short_name']??$bank['bank_code']??'', ['MB','MBBank'],true),'BANK_BRAND_MISMATCH');
                self::check(in_array($bank['active']??null,[1,'1',true],true)&&self::uuid($bank['id']??''),'BANK_NOT_ACTIVE');
                $matches[]=$bank['id'];
            }
            $p=$r['meta']['pagination']??[];
            self::check(($p['current_page']??null)===$page && is_bool($p['has_more']??null),'BANK_PAGINATION_INVALID');
            if(!$p['has_more']) { self::check(count($matches)===1,'BANK_ACCOUNT_NOT_UNIQUE'); return $matches[0]; }
            usleep(400000);
        }
        throw new RuntimeException('BANK_PAGE_LIMIT');
    }

    /** v2 UUID is namespaced and fits the existing varchar(40); no ID coercion. */
    public static function normalize(array $row, string $bankId): array
    {
        self::check(self::uuid($row['id']??'')&&($row['bank_account_id']??null)===$bankId,'API_TRANSACTION_IDENTITY');
        self::check(($row['account_number']??null)===config('payments.account_number') &&
            in_array($row['bank_brand_name']??'', ['MB','MBBank'],true),'API_TRANSACTION_ACCOUNT');
        self::check(in_array($row['transfer_type']??null,['in','out'],true),'API_DIRECTION');
        foreach(['amount_in','amount_out'] as $key) {
            self::check((is_int($row[$key]??null)||is_string($row[$key]??null)) &&
                preg_match('/^(0|[1-9][0-9]{0,17})$/D',(string)$row[$key])===1,'API_AMOUNT');
        }
        self::check(($row['transfer_type']==='in'?(string)$row['amount_out']:(string)$row['amount_in'])==='0','API_AMOUNT_DIRECTION');
        foreach(['transaction_content'=>4000,'reference_number'=>120] as $key=>$max) {
            self::check(is_string($row[$key]??null)&&strlen($row[$key])<=$max,'API_TEXT');
        }
        self::check(trim($row['reference_number'])!=='' && trim($row['reference_number'])===$row['reference_number'],'API_REFERENCE_MISSING');
        self::check(is_string($row['transaction_date']??null)&&
            CarbonImmutable::createFromFormat('!Y-m-d H:i:s',$row['transaction_date'],'Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s')===$row['transaction_date'],'API_DATE');
        self::check(($row['va']??null)===null||is_string($row['va']),'API_VA');
        self::check(($row['code']??null)===null||is_string($row['code'])&&strlen($row['code'])<=100,'API_CODE');
        return ['id'=>'api:'.strtolower($row['id']),'gateway'=>'MBBank','accountNumber'=>$row['account_number'],
            'subAccount'=>$row['va']??null,'code'=>$row['code']??null,'content'=>$row['transaction_content'],
            'transferType'=>$row['transfer_type'],'transferAmount'=>(string)($row['transfer_type']==='in'?$row['amount_in']:$row['amount_out']),
            'transactionDate'=>$row['transaction_date'],'referenceCode'=>$row['reference_number'],'status_present'=>false];
    }

    /** Only the cross-source case is unified. Existing webhook conflict rules stay intact. */
    public static function sameBankTransfer(object $old, array $data, string $utcDate, string $amount): bool
    {
        if(!str_starts_with((string)$old->provider_id,'api:') && !str_starts_with((string)$data['id'],'api:')) return false;
        $previous=json_decode(Crypt::decryptString($old->payload_ma_hoa),true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
        $oldCode=strtoupper($previous['code']??'');$newCode=strtoupper($data['code']??'');
        return $old->gateway===$data['gateway'] && $old->tai_khoan===$data['accountNumber']
            && $old->chieu===$data['transferType'] && \Brick\Math\BigDecimal::of($old->vnd)->isEqualTo($amount)
            && $old->giao_dich_luc===$utcDate && $old->bank_reference===trim($data['referenceCode']??'')
            && ($previous['content']??null)===$data['content']
            && ($previous['subAccount']??'')===($data['subAccount']??'')
            && ($oldCode===''||$newCode===''||$oldCode===$newCode)
            && ($previous['status_present']??false)===($data['status_present']??false);
    }

    public static function run(array $policy, string $dir): array
    {
        // Disabled means NO API calls and NO database access, even if a Windows task starts.
        self::check(($policy['enabled']??false)===true,'RECOVERY_DISABLED');
        self::check((config('payments.mode')==='live'&&config('payments.live_approved')===true&&app()->environment('production')) ||
            (app()->environment('testing')&&config('database.default')==='sqlite'&&config('database.connections.sqlite.database')===':memory:'&&config('payments.mode')==='simulation'),'LIVE_CLOSED');
        self::check(is_dir($dir)&&!is_link($dir)&&self::uuid($policy['policy_id']??'')&&self::uuid($policy['bank_account_id']??''),'RECOVERY_POLICY');
        $from=CarbonImmutable::parse(OfflineReconciliation::utc($policy['from_utc']??''),'UTC');
        $to=CarbonImmutable::now('UTC')->subSeconds(30);
        self::check($from->lt($to),'RECOVERY_WINDOW');
        $lock=fopen($dir.'/run.lock','c+b');self::check((bool)$lock,'RECOVERY_LOCK');
        if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new RuntimeException('RECOVERY_ALREADY_RUNNING');}
        $state=['policy_id'=>$policy['policy_id'],'status'=>'running','from_utc'=>$from->format('Y-m-d\TH:i:s\Z'),
            'to_utc'=>$to->format('Y-m-d\TH:i:s\Z'),'checked_at'=>time(),'monotonic_ns'=>hrtime(true)];
        try {
            self::save($dir.'/state.json',$state);
            // Re-read the bounded activation window each cycle: catches late-arriving old bank dates.
            // Refuse changing/incomplete pagination instead of advancing a misleading cursor.
            $rows=[];$seen=[];$total=null;$lastPage=null;
            for($page=1;$page<=200;$page++) {
                $r=self::page('transactions',$policy['api_token'],[
                    'bank_account_id'=>$policy['bank_account_id'],'transaction_date_from'=>$from->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),
                    'transaction_date_to'=>$to->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),
                    'transaction_date_sort'=>'asc','per_page'=>100,'page'=>$page]);
                $p=$r['meta']['pagination']??[];
                self::check(($p['current_page']??null)===$page && ($p['per_page']??null)===100 && is_int($p['total']??null) &&
                    $p['total']>=0 && is_int($p['last_page']??null)&&($p['last_page']>=1||($p['last_page']===0&&$p['total']===0&&$p['has_more']===false))&&is_bool($p['has_more']??null),'API_PAGINATION');
                $total??=$p['total'];$lastPage??=$p['last_page'];
                self::check($total===$p['total']&&$lastPage===$p['last_page']&&$lastPage<=200,'API_WINDOW_CHANGED_OR_TOO_LARGE');
                foreach($r['data'] as $row) {
                    $normalized=self::normalize($row,$policy['bank_account_id']);
                    self::check(!isset($seen[$normalized['id']]),'API_DUPLICATE_PAGE');
                    $seen[$normalized['id']]=true;
                    $at=CarbonImmutable::parse($normalized['transactionDate'],'Asia/Ho_Chi_Minh')->utc();
                    self::check($at->gte($from)&&$at->lte($to),'API_WINDOW_MISMATCH');
                    $rows[]=$normalized;
                }
                self::check($p['has_more']===($page<$lastPage),'API_PAGINATION_END');
                if(!$p['has_more'])break;
                usleep(400000);
            }
            self::check(count($rows)===$total,'API_INCOMPLETE_WINDOW');
            $relevant=0;
            foreach($rows as $data) {
                $pattern=MaThanhToanHp::pattern(config('payments.mode'));
                if($data['transferType']!=='in' || !preg_match('/(?<![A-Z0-9])'.$pattern.'(?![A-Z0-9])/i',$data['content']) &&
                    !preg_match('/^'.$pattern.'$/Di',$data['code']??''))continue;
                // Same transactional service as the webhook, including amount, account and milestone rules.
                // On a concurrent unique race the whole cycle fails closed; next cycle converges.
                XuLySePay::receive($data,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
                $relevant++;
            }
            $pending=DoiSoatThanhToan::unresolved()->where('moi_truong',config('payments.mode'))
                ->where('tai_khoan',config('payments.account_number'))->where('gateway','MBBank')
                ->where('trang_thai','CAN_DOI_SOAT')->count();
            $state=array_replace($state,['status'=>$pending?'review_required':'ready','checked_at'=>time(),
                'monotonic_ns'=>hrtime(true),'api_rows'=>count($rows),'relevant_rows'=>$relevant,
                'pending_review'=>$pending,'completed_through'=>$to->format('Y-m-d\TH:i:s\Z')]);
            self::save($dir.'/state.json',$state);
            return $state;
        } catch(\Throwable $e) {
            self::save($dir.'/state.json',array_replace($state,['status'=>'blocked','checked_at'=>time(),'error'=>'RECOVERY_FAILED']));
            throw $e;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }

    /** Fresh success on this boot; clock jumps, restart, task failure all close QR issuance. */
    public static function healthy(string $path,string $policyId,?int $now=null,?int $mono=null): bool
    {
        if(!is_file($path)||is_link($path)||filesize($path)>8192)return false;
        $s=json_decode(file_get_contents($path),true);$now??=time();$mono??=hrtime(true);
        if(!is_array($s)||($s['policy_id']??null)!==$policyId||($s['status']??null)!=='ready'||
            !is_int($s['checked_at']??null)||!is_int($s['monotonic_ns']??null))return false;
        $wall=$now-$s['checked_at'];$elapsed=($mono-$s['monotonic_ns'])/1e9;
        return $wall>=0&&$wall<=180&&$elapsed>=0&&$elapsed<=180&&abs($wall-$elapsed)<=3;
    }
}
