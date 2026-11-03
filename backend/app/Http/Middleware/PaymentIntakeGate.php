<?php
namespace App\Http\Middleware;
use App\Support\PaymentIntake;
use Closure;
use Illuminate\Http\Request;
class PaymentIntakeGate
{
    public function handle(Request $request, Closure $next)
    {
        return PaymentIntake::inspect(PaymentIntake::path(),(string)config('payments.mode'),function($state) use($request,$next) {
            if (!$state['open']) return response()->json(['message'=>PaymentIntake::MESSAGE,'code'=>'PAYMENT_INTAKE_PAUSED'],503);
            // Keep the shared lock through notice creation / checkout. Pause waits for in-flight issuance.
            $response=$next($request);
            $response->headers->set('Cache-Control','no-store');
            return $response;
        });
    }
}
