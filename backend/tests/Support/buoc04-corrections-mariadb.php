<?php
// Uses only the disposable server identity checks and synthetic fixtures in the
// existing runner. Never loads .env credentials or connects to the main server.
// APP_ENV=testing php tests/Support/buoc04-corrections-mariadb.php <manifest>
require __DIR__.'/buoc02-mariadb.php';

use App\Models\DangKyTruong;
use App\Models\LichSuDangKyTruong;
use App\Support\DinhChinhDangKyTruong;
use Illuminate\Support\Facades\DB;

function b04Assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function b04Snapshot(): array
{
    $snapshot = [];
    foreach (\Illuminate\Support\Facades\Schema::getTableListing() as $table) {
        $snapshot[$table] = DB::table($table)->get()->toJson();
    }
    return $snapshot;
}
function b04Update(string $state, array $dates): void
{
    global $app, $admin, $ids;
    $registration = DangKyTruong::findOrFail($ids[0]);
    $request = \Illuminate\Http\Request::create('/', 'PATCH', [
        'chi_trang_thai' => true, 'trang_thai' => $state,
        'trang_thai_hien_tai' => $registration->trang_thai,
        'phien_ban_cap_nhat' => (int) $registration->lichSu()->max('id'), ...$dates,
    ]);
    $app->instance('request', $request);
    $request->setUserResolver(fn () => $admin);
    app(\App\Http\Controllers\GhiNhanDangKyTruongController::class)->update($request, '1', (string) $registration->id);
}
function b04Reject(callable $action, int $status): void
{
    try { $action(); }
    catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
        b04Assert($e->getResponse()->getStatusCode() === $status, 'Unexpected HTTP status'); return;
    }
    catch (\Illuminate\Validation\ValidationException $e) {
        b04Assert($status === 422, 'Unexpected validation error'); return;
    }
    throw new RuntimeException('Invalid update was accepted');
}

$b04Migration = require dirname(__DIR__, 2).'/database/migrations/2026_10_28_000001_allow_school_registration_corrections.php';
$b04Migration->down();
b04Assert(!DinhChinhDangKyTruong::ready(), 'Old schema not restored');
$b04Before = b04Snapshot();
$b04SchemaBefore = DB::selectOne('SHOW CREATE TABLE lich_su_dang_ky_truong')->{'Create Table'};
$b04Start = now()->startOfSecond();
\Illuminate\Support\Carbon::setTestNow($b04Start->copy()->addDays(4));
$b04Submission = $b04Start->copy()->addHour()->toIso8601String();
$b04Result = $b04Start->copy()->addDay()->toIso8601String();
b04Reject(fn () => b04Update('DA_NOP', ['ngay_nop' => $b04Submission]), 503);
b04Assert($b04Before === b04Snapshot(), 'Pre-migration rejection changed data');
$b04Migration->up();
b04Assert(DinhChinhDangKyTruong::ready(), 'New CHECK not detected');
b04Assert($b04Before === b04Snapshot(), 'Migration changed existing data');
$b04SchemaAfter = DB::selectOne('SHOW CREATE TABLE lich_su_dang_ky_truong')->{'Create Table'};
$b04StripCheck = fn ($sql) => preg_replace('/^  CONSTRAINT `chk_lich_su_dang_ky_truong_(?:manual|correction)` CHECK .*\R?/m', '', $sql);
b04Assert($b04StripCheck($b04SchemaBefore) === $b04StripCheck($b04SchemaAfter), 'Migration changed more than the history CHECK');
echo "PASS: old CHECK blocks correction safely; actual migration preserves every row and all other history-table constraints/columns/indexes.\n";

$b04OldHistory = DB::table('lich_su_dang_ky_truong')->orderBy('id')->get();
$b04Other = DangKyTruong::findOrFail($ids[1])->getAttributes();
b04Update('DA_NOP', ['ngay_nop' => $b04Submission]);
b04Update('DAU', ['ngay_ket_qua' => $b04Result]);
b04Update('DAU', ['ngay_ket_qua' => $b04Start->copy()->addHours(25)->toIso8601String()]);
b04Update('TRUOT', ['ngay_ket_qua' => $b04Start->copy()->addHours(26)->toIso8601String()]);
b04Update('DAU', ['ngay_nop' => $b04Start->copy()->addHours(2)->toIso8601String(), 'ngay_ket_qua' => $b04Result]);
$b04Saved = DangKyTruong::findOrFail($ids[0]);
b04Assert($b04Saved->ngay_nop->equalTo($b04Start->copy()->addHours(2)) && $b04Saved->ngay_ket_qua->equalTo($b04Result) && $b04Saved->trang_thai === 'DAU', 'Dates or result not persisted');
b04Assert($b04Other === DangKyTruong::findOrFail($ids[1])->getAttributes(), 'Other school changed');
b04Assert($b04OldHistory->toJson() === DB::table('lich_su_dang_ky_truong')->whereIn('id', $b04OldHistory->pluck('id'))->orderBy('id')->get()->toJson(), 'Old history changed');
$b04Stable = b04Snapshot();
b04Reject(fn () => b04Update('DAU', ['ngay_ket_qua' => $b04Result]), 409);
b04Reject(fn () => b04Update('TRUOT', ['ngay_ket_qua' => $b04Start->toIso8601String()]), 422);
b04Assert($b04Stable === b04Snapshot(), 'Rejected updates changed data');

// Force the second new history insert to fail: both the row update and first
// inserted event must roll back in the real InnoDB transaction.
LichSuDangKyTruong::creating(function ($event) {
    if ($event->su_kien === 'CAP_NHAT_KET_QUA') throw new RuntimeException('B04 simulated history failure');
});
try {
    b04Update('TRUOT', ['ngay_nop' => $b04Start->copy()->addHours(3)->toIso8601String(), 'ngay_ket_qua' => $b04Result]);
    throw new RuntimeException('Expected history failure');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'B04 simulated history failure') throw $e;
} finally { LichSuDangKyTruong::flushEventListeners(); }
b04Assert($b04Stable === b04Snapshot(), 'History failure did not roll back');
echo "PASS: real MariaDB create/correct/read dates and results, no duplicates, date ordering, atomic rollback, other schools and old history preserved.\n";

$b04Event = DB::table('lich_su_dang_ky_truong')->where('su_kien', 'CAP_NHAT_KET_QUA')->orderByDesc('id')->first();
$b04Invalid = (array) $b04Event;
unset($b04Invalid['id']);
foreach (['ly_do' => null, 'trang_thai_truoc' => null, 'ngay_ket_qua' => null, 'noi_dung_ket_qua' => '', 'trang_thai_sau' => 'DA_NOP', 'ngay_nop_thuc_te' => $b04Start->toDateTimeString()] as $field => $value) {
    try {
        DB::table('lich_su_dang_ky_truong')->insert([$field => $value] + $b04Invalid);
        throw new RuntimeException('Correction CHECK accepted invalid '.$field);
    } catch (\Illuminate\Database\QueryException $e) {
        b04Assert(($e->errorInfo[1] ?? null) === 4025, 'Unexpected CHECK failure');
    }
}
try { $b04Migration->down(); throw new RuntimeException('Rollback erased correction support'); }
catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(), 'Không rollback')) throw $e;
}
b04Assert(DinhChinhDangKyTruong::ready() && $b04Stable === b04Snapshot(), 'Failed rollback changed schema/data');
\Illuminate\Support\Carbon::setTestNow();
echo "PASS: correction CHECK rejects incomplete evidence; down refuses after corrections without deleting data/history.\n";
