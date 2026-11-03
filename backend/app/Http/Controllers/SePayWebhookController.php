<?php

namespace App\Http\Controllers;

use App\Support\ThanhToanHp;
use App\Support\XacThucSePay;
use App\Support\XuLySePay;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class SePayWebhookController extends Controller
{
    public function __invoke(Request $request)
    {

        if (config('payments.mode') === 'live') {
            abort_unless($request->isSecure(), 403);
        }
        abort_unless($request->isJson() && strlen($request->getContent()) <= 65536, 415);
        XacThucSePay::verify($request);
        if (config('payments.mode') === 'disabled') {
            // Record only the authentication outcome; never payload, signature or secret.
            if (config('payments.webhook_auth') === 'hmac') {
                \Illuminate\Support\Facades\Log::warning('sepay.webhook.hmac_verified_live_disabled', [
                    'http_status' => 503,
                    'transaction_processing_started' => false,
                ]);
            }
            abort(503, 'Thanh toán chưa được mở trên môi trường này.');
        }
        // Authenticate before the Live gate so readiness can be verified without recording payments.
        ThanhToanHp::requireEnabled();
        try {
            $payload = json_decode($request->getContent(), true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            abort(422);
        }
        abort_unless(is_array($payload) && ! array_is_list($payload), 422);
        $data = validator($payload, ['id' => ['required', 'regex:/^[0-9]{1,30}$/D'], 'gateway' => 'required|string|max:50',
            'accountNumber' => 'required|string|max:50', 'subAccount' => 'nullable|string|max:100', 'code' => 'nullable|string|max:100',
            'content' => 'required|string|max:4000', 'transferType' => 'required|string|max:20',
            'transferAmount' => ['required', 'regex:/^[0-9]{1,20}$/D'], 'transactionDate' => 'required|date_format:Y-m-d H:i:s',
            'referenceCode' => 'nullable|string|max:120'])->validate();
        // JSON decimal/floating numbers must never enter financial arithmetic.
        abort_if(is_float($payload['transferAmount']) || is_float($payload['id']), 422);
        $data['status_present'] = array_key_exists('status', $payload) || array_key_exists('transactionStatus', $payload);
        try {
            XuLySePay::receive($data, $request->getContent());
        } catch (QueryException $e) {
            // Includes concurrent unique-key races. No acknowledgement until the transaction commits.
            report($e);

            return response()->json(['success' => false], 503);
        }

        return response()->json(['success' => true]);
    }
}
